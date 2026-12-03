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
    // The assistant (T25, T27): a Groq key (gsk_…, from console.groq.com) or an Anthropic one;
    // GROQ_API_KEY or ANTHROPIC_API_KEY in the environment work too. Without one there is no
    // assistant. For tests/assistant_test.sh, point it at the stand-in instead (see that file).
    // 'ai' => [
    //     'key'   => 'gsk_…',
    //     'model' => 'openai/gpt-oss-120b',   // Groq's default; with Anthropic: 'claude-opus-5-5'
    // ],
    // database/backup.php and restore.php, when mysqldump and mysql are not on the PATH (XAMPP):
    // 'backup' => [
    //     'mysqldump' => 'C:/xampp/mysql/bin/mysqldump.exe',
    //     'mysql'     => 'C:/xampp/mysql/bin/mysql.exe',
    // ],
];

// The live server's version of this file: config.production.example.php.
