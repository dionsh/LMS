<?php

declare(strict_types=1);

/*
 * The backup routine (T23): the database and the uploaded files, in two
 * dated archives, the older ones removed.
 *
 *   php database/backup.php                 into the folder of config backup.to
 *   php database/backup.php --to=D:/kopje   into another folder
 *   php database/backup.php --keep=30       keeping the newest 30
 *
 * - kuvendi-db-YYYY-MM-DD-HHMMSS.sql.gz: the whole database (mysqldump, one
 *   consistent snapshot, UTF-8), read with the backup user of the config —
 *   whose password goes to mysqldump in a file only this run can read, never
 *   on the command line;
 * - kuvendi-files-YYYY-MM-DD-HHMMSS.tar.gz: storage/uploads (homework and the
 *   work handed in) and public/uploads (news photos).
 * The newest `backup.keep` of each are kept (14 by default). Run it every
 * night (cron or Task Scheduler) and copy the folder off the server: a backup
 * on the same disk does not survive the disk. docs/DEPLOYMENT.md says how to
 * restore one.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require dirname(__DIR__) . '/app/bootstrap.php';

use App\Core\Config;

$options = getopt('', ['to:', 'keep:']);
$folder = rtrim(str_replace('\\', '/', (string) ($options['to'] ?? Config::get('backup.to', ROOT_PATH . '/storage/backups'))), '/');
$keep = max(1, (int) ($options['keep'] ?? Config::get('backup.keep', 14)));
$mysqldump = (string) Config::get('backup.mysqldump', 'mysqldump');
$db = Config::get('db');
$user = (string) Config::get('backup.user', $db['user']);
$pass = (string) Config::get('backup.pass', $db['pass']);

$fail = static function (string $message): never {
    fwrite(STDERR, "Kopja dështoi: {$message}\n");
    exit(1);
};

if (!is_dir($folder) && !mkdir($folder, 0700, true)) {
    $fail("dosja {$folder} nuk mund të krijohet.");
}
$stamp = date('Y-m-d-His');
$dumpFile = "{$folder}/kuvendi-db-{$stamp}.sql.gz";
$filesFile = "{$folder}/kuvendi-files-{$stamp}.tar.gz";

// ------------------------------------------------------------------ 1. the database
// The password goes in an options file only this process reads, removed right after
$credentials = tempnam(sys_get_temp_dir(), 'kai');
file_put_contents($credentials, "[client]\nuser=\"" . addcslashes($user, "\"\\") . "\"\npassword=\"" . addcslashes($pass, "\"\\") . "\"\n");
chmod($credentials, 0600);

$command = [
    $mysqldump, '--defaults-extra-file=' . $credentials,
    '--host=' . $db['host'], '--port=' . (string) $db['port'],
    '--single-transaction', '--quick', '--no-tablespaces', '--hex-blob', '--skip-comments',
    '--default-character-set=utf8mb4', $db['name'],
];
$process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
if (!is_resource($process)) {
    unlink($credentials);
    $fail("mysqldump nuk u nis ({$mysqldump}).");
}
$gz = gzopen($dumpFile, 'wb6');
while (!feof($pipes[1])) {
    $chunk = fread($pipes[1], 1 << 16);
    if ($chunk !== false && $chunk !== '') {
        gzwrite($gz, $chunk);
    }
}
gzclose($gz);
$errors = stream_get_contents($pipes[2]);
fclose($pipes[1]);
fclose($pipes[2]);
$status = proc_close($process);
unlink($credentials);
if ($status !== 0) {
    @unlink($dumpFile);
    $fail('mysqldump: ' . trim((string) $errors));
}
// A dump that does not end as mysqldump ends it was cut short
$tail = '';
$read = gzopen($dumpFile, 'rb');
while (!gzeof($read)) {
    $tail = substr($tail . gzread($read, 1 << 16), -4096);
}
gzclose($read);
if (!str_contains($tail, 'SET character_set_client = @saved_cs_client') && !str_contains($tail, '/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */')) {
    @unlink($dumpFile);
    $fail('kopja e databazës nuk përfundoi.');
}

// ------------------------------------------------------------------ 2. the uploaded files
$tar = "{$folder}/kuvendi-files-{$stamp}.tar";
@unlink($tar);
@unlink($filesFile);   // a run cut short in this same second left them
try {
    $archive = new PharData($tar);
    foreach (['storage/uploads', 'public/uploads'] as $relative) {
        $base = ROOT_PATH . '/' . $relative;
        if (!is_dir($base)) {
            continue;
        }
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            // .htaccess and .gitkeep come with the code, not with the school's files
            if ($file->isFile() && !str_starts_with($file->getFilename(), '.')) {
                $archive->addFile($file->getPathname(), $relative . '/' . str_replace('\\', '/', substr($file->getPathname(), strlen($base) + 1)));
            }
        }
    }
    $archive->compress(Phar::GZ);
    unset($archive);
    PharData::unlinkArchive($tar);
} catch (Throwable $e) {
    @unlink($tar);
    $fail('skedarët: ' . $e->getMessage());
}

// ------------------------------------------------------------------ 3. only the newest $keep of each
$removed = 0;
foreach (['kuvendi-db-*.sql.gz', 'kuvendi-files-*.tar.gz'] as $pattern) {
    $all = glob("{$folder}/{$pattern}") ?: [];
    sort($all);
    foreach (array_slice($all, 0, max(0, count($all) - $keep)) as $old) {
        unlink($old);
        $removed++;
    }
}

printf(
    "Kopja u bë: %s (%s KB) dhe %s (%s KB)%s.\n",
    basename($dumpFile), number_format(filesize($dumpFile) / 1024, 0, ',', ' '),
    basename($filesFile), number_format((is_file($filesFile) ? filesize($filesFile) : 0) / 1024, 0, ',', ' '),
    $removed > 0 ? "; u hoqën {$removed} kopje të vjetra" : ''
);
