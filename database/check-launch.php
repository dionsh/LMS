<?php

declare(strict_types=1);

/*
 * Before the portal goes live (T23): is this installation ready? Run it on
 * the live server; it changes nothing.
 *
 *   php database/check-launch.php
 *
 * It checks the configuration (production, the school's https address, no
 * error details), PHP (version, extensions, no exposed version), the
 * database (not root, only the rights the portal needs, the schema, a
 * current school year), the people (an active administrator, none of the
 * development accounts or demo data), the school's details on the public
 * site, and the folders the portal writes to. Every line says what to do.
 * It exits with 0 only when everything is ready.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Config;
use App\Core\Database;

$ok = 0;
$todo = 0;
$line = static function (bool $pass, string $what, string $fix = '') use (&$ok, &$todo): void {
    $pass ? $ok++ : $todo++;
    echo ($pass ? '  ok    ' : '  MUNGON ') . $what . ($pass || $fix === '' ? '' : "\n          → {$fix}") . "\n";
};

echo "Konfigurimi\n";
$line(Config::get('app.env') === 'production', 'app.env = production', 'Në config/config.local.php vendosni \'env\' => \'production\'.');
$url = (string) Config::get('app.url', '');
$line(str_starts_with($url, 'https://'), 'app.url është adresa https e shkollës' . ($url !== '' ? " ({$url})" : ''), 'Vendosni \'url\' => \'https://…\' (adresa që shtypet në fletët e hyrjes).');
$line(!filter_var(ini_get('display_errors'), FILTER_VALIDATE_BOOLEAN), 'display_errors është i fikur', 'Në php.ini: display_errors = Off.');
$line(!filter_var(ini_get('expose_php'), FILTER_VALIDATE_BOOLEAN), 'expose_php është i fikur', 'Në php.ini: expose_php = Off.');
$line(filter_var(ini_get('log_errors'), FILTER_VALIDATE_BOOLEAN), 'log_errors është i ndezur', 'Në php.ini: log_errors = On.');

echo "\nPHP\n";
$line(PHP_VERSION_ID >= 80200, 'PHP 8.2 ose më i ri (' . PHP_VERSION . ')', 'Përditësoni PHP-në.');
foreach (['pdo_mysql', 'mbstring', 'fileinfo', 'openssl', 'zlib', 'Phar'] as $extension) {
    $line(extension_loaded($extension), "zgjerimi {$extension}", "Aktivizoni {$extension} në php.ini.");
}

echo "\nDatabaza\n";
try {
    $pdo = Database::connection();
    $user = (string) $pdo->query('SELECT CURRENT_USER()')->fetchColumn();
    $line(!str_starts_with($user, 'root@'), "portali nuk hyn si root ({$user})", 'Krijoni përdoruesin e portalit (database/production-user.sql) dhe vendoseni te db.user.');
    $grants = implode("\n", $pdo->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN));
    $line(!preg_match('/GRANT ALL|ON \*\.\* TO|SUPER|FILE|DROP|ALTER|GRANT OPTION/i', str_replace('USAGE ON *.*', '', $grants)),
        'ka vetëm të drejtat që i duhen (SELECT, INSERT, UPDATE, DELETE)', 'Hiqni të drejtat e tjera; shih database/production-user.sql.');
    preg_match_all('/^CREATE TABLE (\w+)/m', (string) file_get_contents(ROOT_PATH . '/database/schema.sql'), $expected);
    $present = $pdo->query('SELECT table_name FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchAll(PDO::FETCH_COLUMN);
    $missing = array_diff($expected[1], $present);
    $line($missing === [], 'skema është e plotë (' . count($expected[1]) . ' tabela)' . ($missing !== [] ? ': mungojnë ' . implode(', ', $missing) : ''), 'Importoni database/schema.sql dhe database/seed.sql.');
    $year = $pdo->query('SELECT name FROM academic_years WHERE is_current = 1')->fetchColumn();
    $line($year !== false, 'ka një vit shkollor aktual' . ($year !== false ? " ({$year})" : ''), 'Shtoni vitin te “Vitet shkollore” dhe bëjeni aktual.');

    echo "\nNjerëzit\n";
    $admins = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND status = 'active'")->fetchColumn();
    $line($admins > 0, "ka të paktën një administrator aktiv ({$admins})", 'php database/create-admin.php');
    $test = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE username LIKE 'prove.%' OR username LIKE 'test.%'")->fetchColumn();
    $line($test === 0, 'asnjë llogari prove nga zhvillimi (prove.*, test.*)', 'Mos e kopjoni databazën e zhvillimit: ndërtojeni nga schema.sql dhe seed.sql.');
    $demoTeachers = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'teacher' AND first_name = 'Demo'")->fetchColumn();
    $line($demoTeachers === 0, 'asnjë mësimdhënës demo', 'Mos përdorni database/demo/ në serverin e shkollës.');
    $demoStudents = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE username IN ('ariana.gashi', 'blend.hoxha', 'diellza.morina', 'lorik.berisha', 'erion.shala', 'era.kelmendi', 'rron.bytyqi', 'dea.hasani', 'leart.krasniqi', 'albiona.rexhepi')")->fetchColumn();
    $line($demoStudents === 0, 'asnjë nga nxënësit demo', 'Mos përdorni database/demo/ në serverin e shkollës.');
    // The sample news of database/demo/posts.php, by their addresses
    $demoPosts = (int) $pdo->query("SELECT COUNT(*) FROM posts WHERE slug IN ('portali-mesimor-i-shkolles-hapet-per-nxenesit-dhe-mesimdhenesit',
        'orari-i-mesimit-per-vitin-shkollor-2026-2027', 'java-e-shkences-eksperimente-ne-laboratorin-e-kimise',
        'nxenesit-e-shkolles-ne-garen-rajonale-te-matematikes', 'takimi-me-prinderit-e-klasave-te-dhjeta',
        'ekipi-i-debatit-ne-finalen-e-turneut-te-shkollave', 'festa-e-fundvitit-skice')")->fetchColumn();
    $line($demoPosts === 0, 'asnjë nga lajmet shembull', 'Fshini lajmet shembull te “Lajmet”.');

    echo "\nFaqja e shkollës\n";
    $settings = $pdo->query('SELECT setting_key, setting_value FROM settings')->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach (['school_name' => 'emri i shkollës', 'school_address' => 'adresa e shkollës', 'school_phone' => 'telefoni i shkollës', 'school_email' => 'email-i i shkollës'] as $key => $label) {
        $line(trim((string) ($settings[$key] ?? '')) !== '', $label, 'Plotësojeni te “Faqja e shkollës”.');
    }
} catch (Throwable $e) {
    $line(false, 'lidhja me databazën', $e->getMessage());
}

echo "\nDosjet\n";
foreach (['storage/logs', 'storage/uploads/assignments', 'storage/uploads/submissions', 'public/uploads/posts'] as $folder) {
    $path = ROOT_PATH . '/' . $folder;
    $line(is_dir($path) && is_writable($path), "{$folder} shkruhet nga serveri", "Krijojeni dhe jepini të drejtë shkrimi përdoruesit të serverit.");
}

printf("\n%s: %d gati, %d për t'u bërë.\n", $todo === 0 ? 'Gati për nisje' : 'Ende jo gati', $ok, $todo);
exit($todo === 0 ? 0 : 1);
