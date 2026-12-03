<?php

declare(strict_types=1);

/*
 * Builds the portal's database wherever the configuration points (T26): the
 * class project's hosted copy on Aiven, from this machine, since a free
 * Render service has no shell.
 *
 *   php database/install.php           the tables and the reference data (schema.sql, seed.sql)
 *   php database/install.php --demo    the same, then the demo school (database/demo/), and
 *                                      four demo logins with temporary passwords, shown once
 *   php database/install.php --fresh   first deletes every table of that database (you type its name)
 *
 * Where it connects: DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS and DB_SSL_CA
 * in the environment, otherwise config/config.local.php (docs/DEPLOYMENT.md,
 * "Render and Aiven"). It says where it is connected and refuses a database
 * that already has tables, unless --fresh. The demo it loads has no published
 * password: every account gets one nobody knows, except the four below.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Config;
use App\Core\Database;
use App\Models\AcademicYear;
use App\Models\User;
use App\Services\Credentials;

$options = getopt('', ['demo', 'fresh']);

/**
 * The statements of an SQL file: split on ";" outside quotes and comments
 * ("--", "#", and block comments), as the mysql client does.
 *
 * @return list<string>
 */
function sql_statements(string $sql): array
{
    $statements = [];
    $current = '';
    $length = strlen($sql);
    $quote = null;

    for ($i = 0; $i < $length; $i++) {
        $char = $sql[$i];
        $next = $sql[$i + 1] ?? '';

        if ($quote !== null) {
            $current .= $char;
            if ($char === '\\' && $quote !== '`') {
                $current .= $next;
                $i++;
            } elseif ($char === $quote) {
                if ($next === $quote) {   // a doubled quote stays inside the string
                    $current .= $next;
                    $i++;
                } else {
                    $quote = null;
                }
            }
            continue;
        }

        if ($char === "'" || $char === '"' || $char === '`') {
            $quote = $char;
            $current .= $char;
        } elseif (($char === '-' && $next === '-' && in_array($sql[$i + 2] ?? "\n", [' ', "\t", "\n", "\r"], true)) || $char === '#') {
            $end = strpos($sql, "\n", $i);
            $i = $end === false ? $length : $end;
            $current .= "\n";
        } elseif ($char === '/' && $next === '*') {
            $end = strpos($sql, '*/', $i + 2);
            $i = $end === false ? $length : $end + 1;
        } elseif ($char === ';') {
            if (trim($current) !== '') {
                $statements[] = trim($current);
            }
            $current = '';
        } else {
            $current .= $char;
        }
    }

    if (trim($current) !== '') {
        $statements[] = trim($current);
    }

    return $statements;
}

// ------------------------------------------------------------------ where
try {
    $pdo = Database::connection();
} catch (Throwable $e) {
    fwrite(STDERR, 'Lidhja me databazën dështoi: ' . $e->getMessage() . PHP_EOL);
    fwrite(STDERR, 'Kontrolloni DB_HOST, DB_PORT, DB_NAME, DB_USER, DB_PASS dhe DB_SSL_CA (docs/DEPLOYMENT.md).' . PHP_EOL);
    exit(1);
}

$database = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
$version = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
$cipher = (string) ($pdo->query("SHOW SESSION STATUS LIKE 'Ssl_cipher'")->fetch(PDO::FETCH_NUM)[1] ?? '');
echo PHP_EOL . 'Databaza "' . $database . '" në ' . Config::get('db.host') . ':' . Config::get('db.port') . ' (' . $version . '), '
    . ($cipher !== '' ? 'e lidhur me TLS.' : 'pa TLS.') . PHP_EOL;

$tables = $pdo->query('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchAll(PDO::FETCH_COLUMN);
if ($tables !== []) {
    if (!isset($options['fresh'])) {
        fwrite(STDERR, 'Kjo databazë ka tashmë ' . count($tables) . ' tabela. Për ta ndërtuar nga e para, shtoni --fresh (fshin gjithçka në të).' . PHP_EOL);
        exit(1);
    }
    echo 'Kujdes: --fresh fshin ' . count($tables) . ' tabelat e databazës "' . $database . '" dhe gjithçka në to.' . PHP_EOL
        . 'Shkruani emrin e databazës për të vazhduar: ';
    if (trim((string) fgets(STDIN)) !== $database) {
        fwrite(STDERR, 'Nuk u fshi asgjë.' . PHP_EOL);
        exit(1);
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($tables as $table) {
        $pdo->exec('DROP TABLE `' . str_replace('`', '``', (string) $table) . '`');
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    echo '  U fshinë ' . count($tables) . ' tabela.' . PHP_EOL;
}

// ------------------------------------------------------------------ the tables and the reference data
try {
    // The tables name their own character set; this sets the database's default to match
    $pdo->exec('ALTER DATABASE `' . str_replace('`', '``', $database) . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
} catch (Throwable) {
    // not allowed for this user: the tables still carry utf8mb4_unicode_ci themselves
}

foreach (['schema.sql', 'seed.sql'] as $file) {
    $statements = sql_statements((string) file_get_contents(__DIR__ . '/' . $file));
    foreach ($statements as $index => $statement) {
        try {
            $pdo->exec($statement);
        } catch (Throwable $e) {
            fwrite(STDERR, PHP_EOL . "{$file}, urdhri " . ($index + 1) . ': ' . $e->getMessage() . PHP_EOL . mb_substr($statement, 0, 300) . PHP_EOL);
            exit(1);
        }
    }
    echo "  {$file}: " . count($statements) . ' urdhra.' . PHP_EOL;
}

if (!isset($options['demo'])) {
    echo PHP_EOL . 'Gati. Krijoni administratorin e parë: php database/create-admin.php' . PHP_EOL . PHP_EOL;
    exit(0);
}

// ------------------------------------------------------------------ the demo school
// The demo scripts run as they do in development, but with KUVENDI_DEMO=hosted:
// no account gets a published password (database/demo/mode.php)
putenv('KUVENDI_DEMO=hosted');
foreach (['test-accounts', 'school', 'coursework', 'announcements', 'posts'] as $script) {
    echo PHP_EOL . "== database/demo/{$script}.php ==" . PHP_EOL;
    passthru(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . "/demo/{$script}.php"), $code);
    if ($code !== 0) {
        fwrite(STDERR, "database/demo/{$script}.php dështoi; databaza mbeti gjysmë e mbushur. Ndreqeni dhe provoni me --fresh." . PHP_EOL);
        exit(1);
    }
}

// Four logins to show the portal with: a temporary password each (a login slip,
// Services/Credentials), shown once here; at first sign-in each chooses their own
$yearId = (int) (AcademicYear::current()['id'] ?? 0);
$admin = User::findForLogin('prove.admin');
$people = [];
foreach (['prove.admin', 'prove.mesimdhenes', 'ariana.gashi', 'erion.shala'] as $username) {
    $found = User::findForLogin($username);
    if ($found !== null && ($row = User::details((int) $found['id'], $yearId)) !== null) {
        $people[] = $row;
    }
}
$slips = $admin !== null ? Credentials::issue($people, (int) $admin['id']) : [];

echo PHP_EOL . 'Llogaritë për prezantim. Ruajini tani: fjalëkalimet e përkohshme nuk shfaqen më.' . PHP_EOL . PHP_EOL;
foreach ($slips as $slip) {
    printf("  %-20s %-24s %s\n", $slip['username'], $slip['password'], $slip['name'] . ' · ' . $slip['detail']);
}
echo PHP_EOL . 'Në hyrjen e parë secili zgjedh fjalëkalimin e vet. Për llogari të tjera, administratori lëshon fletë hyrjeje te portali.' . PHP_EOL . PHP_EOL;
