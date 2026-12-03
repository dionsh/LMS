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
    // database/backup.php and restore.php, when mysqldump and mysql are not on the PATH (XAMPP):
    // 'backup' => [
    //     'mysqldump' => 'C:/xampp/mysql/bin/mysqldump.exe',
    //     'mysql'     => 'C:/xampp/mysql/bin/mysql.exe',
    // ],
];

// The live server's version of this file: config.production.example.php.
