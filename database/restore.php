<?php

declare(strict_types=1);

/*
 * Restores a backup made by database/backup.php (T23).
 *
 *   php database/restore.php --db=kuvendi-db-2027-06-30-020000.sql.gz --yes
 *   php database/restore.php --files=kuvendi-files-2027-06-30-020000.tar.gz --yes
 *   php database/restore.php --db=… --database=kuvendi_prova     into another (empty) database
 *
 * The database archive is read into the database of the config (or the one
 * given), with the `mysql` client of `backup.mysql`. A database that already
 * has tables is overwritten only with --yes. The files archive puts
 * storage/uploads and public/uploads back where they were (existing files of
 * the same name are replaced). Stop the portal first (or restore at night):
 * a restore puts everything back as it was at the moment of the backup.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Config;

$options = getopt('', ['db:', 'files:', 'database:', 'yes']);
$fail = static function (string $message): never {
    fwrite(STDERR, "Rikthimi dështoi: {$message}\n");
    exit(1);
};
if (!isset($options['db']) && !isset($options['files'])) {
    $fail('jepni --db=kopja.sql.gz dhe/ose --files=skedaret.tar.gz.');
}

$db = Config::get('db');
$database = (string) ($options['database'] ?? $db['name']);
if (preg_match('/^[A-Za-z0-9_]+$/', $database) !== 1) {
    $fail('emri i databazës nuk vlen.');
}
$user = (string) Config::get('backup.restore_user', $db['user']);
$pass = (string) Config::get('backup.restore_pass', $db['pass']);
$mysql = (string) Config::get('backup.mysql', 'mysql');

// ------------------------------------------------------------------ the database
if (isset($options['db'])) {
    $dump = (string) $options['db'];
    if (!is_file($dump) || !str_ends_with($dump, '.sql.gz')) {
        $fail("{$dump} nuk është një kopje e databazës (.sql.gz).");
    }

    $pdo = new PDO("mysql:host={$db['host']};port={$db['port']};charset=utf8mb4", $user, $pass, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$database}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $tables = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = " . $pdo->quote($database))->fetchColumn();
    if ($tables > 0 && !isset($options['yes'])) {
        $fail("databaza {$database} ka {$tables} tabela. Për ta mbishkruar, shtoni --yes.");
    }

    $credentials = tempnam(sys_get_temp_dir(), 'kai');
    file_put_contents($credentials, "[client]\nuser=\"" . addcslashes($user, "\"\\") . "\"\npassword=\"" . addcslashes($pass, "\"\\") . "\"\n");
    chmod($credentials, 0600);
    $process = proc_open(
        [$mysql, '--defaults-extra-file=' . $credentials, '--host=' . $db['host'], '--port=' . (string) $db['port'],
         '--default-character-set=utf8mb4', $database],
        [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes
    );
    if (!is_resource($process)) {
        unlink($credentials);
        $fail("mysql nuk u nis ({$mysql}).");
    }
    $gz = gzopen($dump, 'rb');
    while (!gzeof($gz)) {
        fwrite($pipes[0], (string) gzread($gz, 1 << 16));
    }
    gzclose($gz);
    fclose($pipes[0]);
    $errors = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $status = proc_close($process);
    unlink($credentials);
    if ($status !== 0) {
        $fail('mysql: ' . trim((string) $errors));
    }
    $count = (int) $pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = " . $pdo->quote($database))->fetchColumn();
    echo "Databaza {$database} u rikthye nga " . basename($dump) . " ({$count} tabela).\n";
}

// ------------------------------------------------------------------ the files
if (isset($options['files'])) {
    $archive = (string) $options['files'];
    if (!is_file($archive) || !str_ends_with($archive, '.tar.gz')) {
        $fail("{$archive} nuk është një kopje e skedarëve (.tar.gz).");
    }
    if (!isset($options['yes'])) {
        $fail('skedarët rikthehen mbi ata që janë sot. Për ta bërë, shtoni --yes.');
    }
    $tar = new PharData($archive);
    $names = [];
    foreach (new RecursiveIteratorIterator($tar) as $entry) {
        $relative = substr(str_replace('\\', '/', $entry->getPathname()), strlen('phar://' . str_replace('\\', '/', realpath($archive))) + 1);
        // Only the two upload folders, never a path that climbs out of them
        if (preg_match('#^(storage|public)/uploads/[^.][^/]*(/[^./][^/]*)*$#', $relative) !== 1 || str_contains($relative, '..')) {
            $fail("{$relative} nuk i përket kopjes.");
        }
        $names[] = $relative;
    }
    $tar->extractTo(ROOT_PATH, $names, true);
    echo 'Skedarët u rikthyen nga ' . basename($archive) . ' (' . count($names) . " skedarë).\n";
}
