<?php

// The live server's settings (T23). On the server, copy this file to
// config/config.local.php and fill in every value marked with «…».
// config.local.php is ignored by git: never commit it, never copy it back.
// docs/DEPLOYMENT.md explains each step; `php database/check-launch.php`
// tells you what is still missing.

return [
    'app' => [
        'env'       => 'production',               // no error details, no development tools
        'url'       => 'https://«adresa e portalit»', // the school's https address, printed on login slips
        'base_path' => '',                         // the domain's document root is public/
    ],

    'db' => [
        'host' => '127.0.0.1',
        'port' => 3306,
        'name' => 'kuvendi_lms',
        'user' => 'kuvendi_app',                   // only SELECT, INSERT, UPDATE, DELETE (database/production-user.sql)
        'pass' => '«fjalëkalimi i kuvendi_app»',
    ],

    'backup' => [
        'to'        => '«dosja e kopjeve, jashtë dosjes së portalit»',
        'keep'      => 14,                         // the newest 14 of each kind are kept
        'mysqldump' => 'mysqldump',                // full path when it is not on the PATH, e.g. C:/xampp/mysql/bin/mysqldump.exe
        'mysql'     => 'mysql',                    // for database/restore.php
        'user'      => 'kuvendi_backup',           // reads the database for the copies (database/production-user.sql)
        'pass'      => '«fjalëkalimi i kuvendi_backup»',
        // A restore writes the whole database: it needs a user that may create tables
        'restore_user' => '«përdoruesi i administratorit të databazës»',
        'restore_pass' => '«fjalëkalimi i tij»',
    ],

    // The assistant (T25, T27). Leave the key empty for no assistant; GROQ_API_KEY or
    // ANTHROPIC_API_KEY in the server's environment work too. A Groq key (gsk_…) means Groq.
    'ai' => [
        'key'         => '«çelësi API i Groq ose i Anthropic»',
        'model'       => null,                // openai/gpt-oss-120b on Groq, claude-opus-5-5 on Anthropic
        'daily_limit' => 300,                 // questions a day for the whole site
    ],
];
