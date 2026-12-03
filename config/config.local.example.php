<?php

// Copy this file to config.local.php and adjust it for this machine.
// config.local.php is ignored by git — never commit credentials.

return [
    'app' => [
        'env' => 'development',     // use 'production' on the live server
    ],
    'db' => [
        'user' => 'root',
        'pass' => '',
    ],
    // The assistant (T25). Your own key from console.anthropic.com (or ANTHROPIC_API_KEY in the
    // environment); without one there is no assistant. For tests/assistant_test.sh, point it at
    // the stand-in instead: 'key' => 'dev-mock-key', 'base_url' => 'http://127.0.0.1:8766'.
    // 'ai' => [
    //     'key'   => 'sk-ant-…',
    //     'model' => 'claude-opus-5-5',   // or 'claude-haiku-5-5', far cheaper
    // ],
    // database/backup.php and restore.php, when mysqldump and mysql are not on the PATH (XAMPP):
    // 'backup' => [
    //     'mysqldump' => 'C:/xampp/mysql/bin/mysqldump.exe',
    //     'mysql'     => 'C:/xampp/mysql/bin/mysql.exe',
    // ],
];

// The live server's version of this file: config.production.example.php.
