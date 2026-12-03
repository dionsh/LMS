<?php

declare(strict_types=1);

/*
 * Where the demo may be loaded (T26), shared by the scripts of database/demo/.
 *
 * - On a development machine (app.env = development) it loads everything,
 *   with the test passwords that database/demo/README.md publishes.
 * - For the class project's hosted copy, database/install.php --demo runs the
 *   same scripts with KUVENDI_DEMO=hosted: the same demo school, but no
 *   account gets a published password. Each gets one nobody knows, and
 *   install.php then issues the few demo logins a temporary password, shown once.
 * - Anywhere else (a production configuration without that flag) they refuse.
 */

function demo_hosted(): bool
{
    return getenv('KUVENDI_DEMO') === 'hosted';
}

/** Stops the script unless this is a development machine or the hosted demo's installer. */
function demo_allowed(): void
{
    if (config('app.env') !== 'development' && !demo_hosted()) {
        fwrite(STDERR, "Refuzohet: ky skript punon vetëm në mjedisin e zhvillimit (app.env = development) "
            . "ose përmes database/install.php --demo.\n");
        exit(1);
    }
}

/** A demo account's password: the published one in development, one nobody knows on the hosted copy. */
function demo_password(string $published): string
{
    return demo_hosted() ? bin2hex(random_bytes(24)) : $published;
}
