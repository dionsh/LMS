# Gjimnazi “Kuvendi i Arbërit” — Website & LMS

The school's public website and learning platform (students, teachers, administration).
Plain PHP 8.2 + MySQL/MariaDB via PDO, with no framework. The Composer packages (Anthropic's PHP SDK and Guzzle) serve the assistant, which answers through Groq or Anthropic.

- Architecture, permissions, database design, design system: [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md)
- Build plan and progress: [docs/ROADMAP.md](docs/ROADMAP.md)
- Hosting (Render and Aiven) and the school's own server: [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md)

## Local setup (XAMPP on Windows)

1. Put the project in `htdocs/lms-system` and start Apache and MySQL in the XAMPP control panel.
2. Create the database and load the schema and reference data. Use `source` rather than piping the file in, so Albanian characters stay intact:
   ```
   C:\xampp_ick\mysql\bin\mysql.exe -u root -e "CREATE DATABASE kuvendi_lms CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   C:\xampp_ick\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 kuvendi_lms -e "source C:/xampp_ick/htdocs/lms-system/database/schema.sql; source C:/xampp_ick/htdocs/lms-system/database/seed.sql;"
   ```
3. Copy `config/config.local.example.php` to `config/config.local.php` and adjust the database credentials if needed.
4. Install the assistant's package (`vendor/`, not committed): `composer install`. Without it the portal runs and the assistant is off. The assistant also needs a key in `config.local.php` (`ai.key`): Groq's (`gsk_…`) or Anthropic's. `tests/assistant_test.sh` uses a stand-in instead.
5. Create the school's first administrator. The script prints a username and a one-time temporary password, which must be changed at first sign-in:
   ```
   C:\xampp_ick\php\php.exe database/create-admin.php
   ```
   For local testing, `php database/demo/test-accounts.php` creates one test login per role (see `database/demo/README.md`). Never run it on the live server.
6. Open <http://localhost/lms-system/>. In development there are also two reference pages:
   - <http://localhost/lms-system/_sistemi>: a checklist of the environment (PHP, database, time zone, folders, CSRF).
   - <http://localhost/lms-system/_stilet>: the design system (colours with live contrast checks, type, every component, the portal and sign-in shells).

Fonts: Newsreader and Manrope are self-hosted under the SIL Open Font License (see `public/assets/fonts/OFL-*.txt`).

## Folder overview

| Folder | Contents |
|---|---|
| `public/` | the only web-reachable folder: `index.php`, CSS/JS/images, public uploads |
| `app/` | application code: `Core/` (router, DB, session…), `Controllers/`, `Models/` (all SQL), `Views/`, `Middleware/`, `Support/` |
| `config/` | configuration (`config.local.php` holds this machine's credentials and is not committed) |
| `database/` | `schema.sql`, `seed.sql` |
| `storage/` | private files: uploaded homework, logs (never web-reachable) |
| `tests/` | automated tests (see `tests/README.md`) |
| `docs/` | architecture and roadmap |
| `images/` | original brand files supplied by the school (source only; web versions live in `public/assets/img/`) |
