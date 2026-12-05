# Deployment

Two ways to run the portal:
- **Render and Aiven (T26):** the class project's hosted copy, free, with demo data. This is how it runs now. See the first part below.
- **The school's own server (T23):** a real launch, with the school's data and backups. See the second part, from §1 on.

## Render and Aiven (the class project)

- **Render** runs the web service. It builds the repository's `Dockerfile` (PHP 8.2 and Apache, Composer inside) as `render.yaml` describes.
- **Aiven for MySQL** (free plan) holds the database.
- **Groq** answers the assistant with an open model (`openai/gpt-oss-120b`). Its free plan is enough for a class. Anthropic's Claude works too, with a key that has credit.

What the free plans mean:
- The service sleeps after 15 minutes without visitors. The next visit then waits about a minute while it wakes.
- Its disk is wiped at every sleep, restart and deploy. Files uploaded on the live site (homework, news photos) last until then; everything else is in the database and stays. The demo news photo is part of the image, so it always shows.
- Render gives 750 free hours a month to the whole workspace, shared by all its free services; only the time a service is awake counts (*Billing → Free Instance Hours*). A few sleeping class projects use a small part of it.
- Aiven powers off a free database it finds idle, and e-mails before it does. See D.

The configuration comes from the environment, which `config/config.php` reads and which wins over `config.local.php`. The variables are `APP_ENV`, `APP_URL`, `TRUST_PROXY`, `DEMO_NOTICE`, `LOG_CHANNEL`, `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_SSL_CA`, `GROQ_API_KEY` (or `ANTHROPIC_API_KEY`), `AI_PROVIDER`, `AI_MODEL`, `AI_MODEL_FALLBACK`, `AI_DAILY_LIMIT` and `CRON_SECRET` (E).

### A. The database on Aiven

1. Sign up at aiven.io and create a service: **MySQL**, the **Free** plan, a region in Europe.
2. When it runs, its *Overview* page shows the **Host**, **Port**, **User** (`avnadmin`) and **Password**. Download the **CA certificate** there too (`ca.pem`).
3. Build the database from this computer. In PowerShell, in the project folder, fill in the four values and the path:

   ```powershell
   $env:DB_HOST = "<Host>"; $env:DB_PORT = "<Port>"; $env:DB_NAME = "defaultdb"; $env:DB_USER = "avnadmin"
   $env:DB_PASS = "<Password>"; $env:DB_SSL_CA = "C:\Users\<you>\Downloads\ca.pem"
   C:\xampp_ick\php\php.exe database\install.php --demo
   ```

   The installer:
   - says where it connected ("e lidhur me TLS");
   - creates the tables and loads the demo school: the 45 classes, the teachers, the timetable, sample homework, marks, announcements and news;
   - prints **four demo logins with temporary passwords**, once: `prove.admin` (administrator), `prove.mesimdhenes` (teacher), `ariana.gashi` and `erion.shala` (students). Save them. At first sign-in each one chooses their own.

   No other account gets a password anyone knows; the administrator issues login slips for more. Close the PowerShell window afterwards, so this computer's scripts go back to the local database.

### B. The web service on Render

1. Sign up at render.com with GitHub, and let Render see this repository.
2. **New → Blueprint**, and choose the repository. Render reads `render.yaml` and asks for the secret values:
   - `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASS`: the same as above;
   - `ANTHROPIC_API_KEY`: the assistant's key; see C.
3. In the new service, open **Environment → Secret Files**. Add one named `ca.pem` with the text of Aiven's `ca.pem` (open it in Notepad and copy everything). `DB_SSL_CA` already points at `/etc/secrets/ca.pem`.
4. Deploy (*Manual Deploy → Deploy latest commit* if it has not started). The first build takes a few minutes. The address is shown at the top, e.g. `https://kuvendi-lms.onrender.com`.
5. Check it:
   - *Ballina* opens and shows "900+" students;
   - *Stafi* asks you to sign in;
   - signing in as `prove.admin` asks for a new password;
   - the assistant answers.

From then on, every push to `main` deploys again by itself.

### C. The assistant's key

**Groq (the hosted copy's):**
1. At console.groq.com: **API Keys → Create API Key**.
2. Put it in Render. Use `GROQ_API_KEY`, or the Blueprint's `ANTHROPIC_API_KEY`: a key that starts with `gsk_` is recognised as Groq's either way. Without a key the site works and the assistant's button is not shown.
3. The model is `openai/gpt-oss-120b`, with low reasoning effort, and its reasoning never reaches the answer. When it is at its limit or no longer offered, `openai/gpt-oss-20b` answers instead; `AI_MODEL_FALLBACK` (comma-separated) changes that chain.
4. Groq's free plan allows each model about 8,000 tokens a minute and 1,000 requests a day. Questions about the portal's own data (a class's lessons, the bells, homework, tests, marks, the terms, the contacts) never reach Groq: the portal answers them itself, at once. A question for the model takes about 2,500–4,000 tokens, since only the knowledge it touches is sent, so the two models together take about four open questions a minute. When both are at their limit, the assistant waits up to 10 seconds for the first one free and then answers; for a longer wait it says how many seconds. `AI_DAILY_LIMIT` = 100 counts only the questions the model answers. For a whole class asking at once, Groq's paid Developer plan (pay per token) raises them a long way (250,000 tokens a minute for gpt-oss-120b, as Groq's model page listed it in December 2026).
5. To check a key on this computer, type it in PowerShell, then run the check. It asks each model one short question, says which answer, and never prints the key:

   ```powershell
   $env:GROQ_API_KEY = "gsk_…"
   C:\xampp_ick\php\php.exe database\check-ai.php
   ```

   On the live site, the same is seen by asking the assistant something only the model answers ("Çka është matura shtetërore?").

**Anthropic (Claude), instead:** a key from console.anthropic.com in `ANTHROPIC_API_KEY`, with credit and a monthly limit. It uses `claude-opus-5-5`, about 2–3 US cents a question; `AI_MODEL=claude-haiku-5-5` is far cheaper. To choose explicitly, set `AI_PROVIDER` to `groq` or `anthropic`.

### D. When the site does not open

The usual cause is the database. On 5 December 2026 the site seemed not to open at all: Aiven had powered off the free MySQL service, whose address then no longer exists, and Render's log showed `getaddrinfo for lms3shk-….aivencloud.com failed` on every request.

1. **Power the database on.** At console.aiven.io open the service (`lms3shk`) and choose **Actions → Power on service**. When it says *Running* (a few minutes), the site works again by itself: no deploy, no change on Render. The data stays (Aiven deletes a free service only after 180 days powered off).
2. **Meanwhile** visitors see "Platforma është përkohësisht jashtë funksionit" (503). Render's health check is `/gjendja`, which PHP answers without the database. Before, the check was *Ballina*: it failed while the database was away, and Render then held every visit until the browser gave up.
3. **Before a presentation**, open the site a few minutes early: Render wakes in about a minute, and the database must be running.

Other causes, in Render's dashboard: a failed deploy (*Events*), or the month's free hours used up (*Billing*), which suspends every free service until the 1st.

### E. The cron job (cron-job.org)

An outside scheduler that calls the site now and then keeps the free database in use, so Aiven does not power it off, and it e-mails you when the database is off after all. The call is `GET /cron` with the header `X-Cron-Secret`, as in EnergyFlow.

1. On Render, open the service's **Environment** tab. `CRON_SECRET` is there, made up by Render (`render.yaml`, `generateValue`): copy its value. If it is missing, add it yourself, as any random text of 16 characters or more.
2. At cron-job.org, create a job:
   - **URL:** `https://kuvendi-lms.onrender.com/cron`
   - **Request method:** GET
   - **Headers** (under *Advanced*): `X-Cron-Secret`, with the value of `CRON_SECRET`
   - **Schedule:** see below
   - turn on the e-mail notification for failed runs.
3. **Test run:** expect HTTP 200 and `{"ok":true,"database":"ok",…}`. A **403** means the header is missing or the secret does not match. A **503** with `"database":"unreachable"` means Aiven has powered the database off: power it on (D).

How often: each call wakes the service, which then stays awake 15 minutes, and Render's 750 free hours a month are shared by every free service of the workspace.
- **Every 6 hours** (4 calls a day): about an hour a day, some 30 hours a month. Enough to keep the database in use.
- **Every 10 minutes**: the service never sleeps, so nobody waits a minute for it to wake. But that is the whole month (744 hours), which would use up the workspace's free hours and suspend every free service until the 1st. Use it for a day at most, e.g. the day of the presentation, then go back to every 6 hours.

The first call after a sleep can take up to a minute while Render wakes the service. If cron-job.org gives up sooner, that run shows as failed and the next one succeeds.

### F. A newly printed timetable

The morning's printed timetable is kept as numbers in `database/demo/timetable-morning.php`. The photos of the sheets stay in `images/`, which is not in the repository because they carry the staff's names. The installer loads that file only into a database whose morning has no sheet yet, so a new sheet needs one more step on Aiven:

1. Copy the changed numbers into `timetable-morning.php`, and push.
2. Put it into the hosted database from this computer. In PowerShell, in the project folder, give Aiven's details as in A:

   ```powershell
   $env:DB_HOST = "<Host>"; $env:DB_PORT = "<Port>"; $env:DB_NAME = "defaultdb"; $env:DB_USER = "avnadmin"
   $env:DB_PASS = "<Password>"; $env:DB_SSL_CA = "C:\Users\<you>\Downloads\ca.pem"
   C:\xampp_ick\php\php.exe database\demo\timetable-update.php
   ```

   - It says which database it reached, lists each lesson that changes (e.g. `XII-1, e enjte, ora 1: 60 → 36`), and saves only after you type `po`.
   - Then it names any problems the sheet has, as *Orari me numra* does: for example, a teacher in two classes at once.
   - Run again, it says there is nothing to change. Close the window afterwards, as in A.
3. **Or by hand:** sign in as `prove.admin` and open **Orari → Orari me numra**, then type in the changed cells.

The timetable in numbers is what *Orari me numra* shows. A class's lessons, which students, teachers and the assistant see, follow it only once every teacher of the class has a subject. Until then a class keeps its demo timetable. A class whose lessons already came from the old sheet gets the new one from the script too; a week changed by hand is kept, and the script names it.

### Notes

- **A demo, not the school's site.** `DEMO_NOTICE=1` adds a line on every public page and on *Hyr* saying it is a class project, not the school's official site, and asks search engines not to index it.
- **Behind Render's proxy.** `TRUST_PROXY=1` reads HTTPS from `X-Forwarded-Proto`, which turns on secure cookies and HSTS, and reads the visitor's address from the proxy's headers for the limits on sign-in, the contact form and the assistant. Never set it where there is no proxy in front: the headers could then be faked.
- **Changing the schema later:** the hosted database already exists, so changes go into numbered files in `database/migrations/`, run against Aiven the same way as the installer.

---

# The school's own server

How to put the portal on the school's server, keep it backed up, update it, and close a school year (T23). The steps work on a Linux server (Apache) and on a Windows server with XAMPP, the setup the portal was built on. Where they differ, both are given.

## 1. What the server needs

- **PHP 8.2** or newer, with `pdo_mysql`, `mbstring`, `fileinfo`, `openssl`, `zlib` and `Phar`. Neither `gd` nor `intl` is used.
- **MariaDB 10.6+** or **MySQL 8**, with the `mysql` and `mysqldump` clients for the backups.
- **Apache** with `mod_rewrite`, and `AllowOverride All` for the portal's folder, so the `.htaccess` files apply.
- **HTTPS** with a valid certificate (e.g. Let's Encrypt) for the school's address. The portal turns on HSTS and secure cookies by itself once it is served over HTTPS.

- **Composer**, for the one package: Anthropic's PHP SDK, behind the assistant (T25). There are no npm dependencies.

## 2. Installing

1. **Copy the code** to the server, e.g. `/var/www/kuvendi` or `C:\xampp\htdocs\kuvendi`:
   - from git: `git clone https://github.com/dionsh/LMS.git kuvendi`;
   - or as a copy of the folder.

   `tests/` and `docs/` are harmless on the server, because only `public/` is ever served.
2. **Install the package** the assistant needs: `composer install --no-dev --optimize-autoloader` (it fills `vendor/`, which git does not hold). Without it the portal works and the assistant is off.
3. **Serve `public/` only.** Point the domain's document root at the `public/` folder (`DocumentRoot /var/www/kuvendi/public`, with `<Directory /var/www/kuvendi/public> AllowOverride All </Directory>`). If the hosting cannot do that, the root `.htaccess` hands every request to `public/` and refuses the other folders.
4. **Let the web server write** to `storage/logs`, `storage/uploads/assignments`, `storage/uploads/submissions` and `public/uploads/posts`, and to nothing else:
   - Linux: `chown -R www-data storage public/uploads`, then `chmod -R u+rwX,go-rwx storage`;
   - Windows: the XAMPP service account needs Modify rights on these folders.

## 3. The database

1. Create the database and import the schema and the reference data. Use the `source` command, not a pipe, so the UTF-8 arrives intact:

   ```
   mysql -u root -p -e "CREATE DATABASE kuvendi_lms CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
   mysql -u root -p --default-character-set=utf8mb4 kuvendi_lms -e "source database/schema.sql; source database/seed.sql;"
   ```

2. Create the portal's two users from `database/production-user.sql`. First replace its two passwords with long random ones.
   - `kuvendi_app` is the portal. It can only read and write rows, never create or drop tables.
   - `kuvendi_backup` only reads, for the nightly copies.

   ```
   mysql -u root -p < database/production-user.sql
   ```

**Never copy the development database to the server, and never run anything from `database/demo/` there.** Those scripts create test accounts with published passwords, demo teachers, demo students and sample news. The live database starts from `schema.sql` and `seed.sql` only.

## 4. Configuration

Copy `config/config.production.example.php` to `config/config.local.php` and fill in every `«…»`:

- `app.env` is `production`: error pages show no details, and the development tools (`/_sistemi`, `/_stilet`) do not exist.
- `app.url` is the school's `https://` address. Login slips print it, and shared links are built from it rather than from the request.
- `db.user` and `db.pass` are `kuvendi_app` and its password.
- `backup.*` covers where the copies go (outside the portal's folder), how many are kept, the paths to `mysqldump` and `mysql`, and the backup user.
- `ai.key` is the assistant's key: Groq's (`gsk_…`, or `GROQ_API_KEY` in the server's environment) or Anthropic's (`ANTHROPIC_API_KEY`). Without it there is no assistant. The portal also stops at `ai.daily_limit` questions a day.

`config.local.php` is ignored by git; keep it only on the server.

**Apache:**

```
ServerTokens Prod
ServerSignature Off
TraceEnable Off
```

**PHP (`php.ini`):**

```
expose_php = Off
display_errors = Off
log_errors = On
upload_max_filesize = 20M
post_max_size = 60M
```

Students hand in up to 5 files. The largest file the portal accepts is set in *Cilësimet*, and can never be more than PHP allows.

Restart Apache after changing these.

## 5. The first administrator and the school's data

1. Create the school's first administrator:

   ```
   php database/create-admin.php
   ```

   It shows a username and a temporary password **once**. At the first sign-in the administrator chooses their own password. Every other account is created from the portal.
2. In the portal, as the administrator, set up the school:
   - **Faqja e shkollës:** the name, the address, the phone, the e-mail, the texts of *Rreth nesh*.
   - **Vitet shkollore:** the year and its two terms; make it the current year.
   - **Orari → Orët e mësimit:** the bell times of both shifts.
   - **Plani mësimor** and **Lëndët:** the subjects of every grade and their weekly hours (the reference data already holds the school's curriculum).
   - **Mësimdhënësit, Sallat, Klasat:** the people, the rooms and the classes, and who teaches what.
   - **Orari:** the timetable, either class by class or in numbers, as on the printed sheet.
   - **Nxënësit:** the students, then their login slips, class by class.

   This is workflow W1 of `docs/ARCHITECTURE.md`.

   Still to come from the school: the afternoon timetable and the subjects of the teachers not yet known. They are entered here when they arrive.
3. **Check that everything is ready:**

   ```
   php database/check-launch.php
   ```

   It checks:
   - the configuration and PHP;
   - that the portal does not connect as `root` and has no rights beyond rows;
   - the schema and the current year;
   - an active administrator;
   - that there is no development account, demo teacher, demo student or sample news;
   - the school's details and the folders.

   It exits with 0, and says "Gati për nisje", only when everything is in place. Every missing item says what to do.

## 6. Backups

**Every night**, run:

```
php database/backup.php
```

- Linux (cron): `30 2 * * * www-data php /var/www/kuvendi/database/backup.php`
- Windows (Task Scheduler): run `C:\xampp\php\php.exe` with the argument `C:\xampp\htdocs\kuvendi\database\backup.php`, daily at 02:30.

Each run writes two dated files to `backup.to` and keeps the newest 14 of each:
- `kuvendi-db-….sql.gz`: the whole database, one consistent snapshot;
- `kuvendi-files-….tar.gz`: the homework materials, the work handed in and the news photos.

The backup user's password never appears on a command line. **Copy the backups off the server every day**: to another machine, a USB disk kept elsewhere, or the school's cloud storage. A backup on the same disk does not survive the disk.

**To restore**, stop the portal first (Apache) or restore at night:

```
php database/restore.php --db=kuvendi-db-2027-06-30-023000.sql.gz --yes
php database/restore.php --files=kuvendi-files-2027-06-30-023000.tar.gz --yes
```

- The database is overwritten only with `--yes`, and the restore needs the database administrator's account (`backup.restore_user`).
- `--database=kuvendi_prova` restores into another, empty database instead, to look at an old copy without touching the live one.
- The files archive only ever writes inside `storage/uploads` and `public/uploads`.

**Try a restore into `kuvendi_prova` once a term**: a backup nobody has restored is only a hope.

## 7. Updates

1. Take a backup (§6).
2. Put the new code in place: `git pull`, or copy the files over. `config/config.local.php` and the uploaded files are not touched.
3. After launch, schema changes come as numbered files in `database/migrations/`. Run the new ones in order as the database administrator.
4. Restart Apache (or PHP-FPM), so PHP drops its cached code.
5. Run `php database/check-launch.php` again.

## 8. The end of the school year (W8)

1. In **Vitet shkollore**, add the new year with its terms. The form suggests the dates a year on.
2. Open the new year's **Kalo klasat** and read the plan:
   - every class moves one grade up (X-3 → XI-3) with its active students, its stream and its homeroom teacher;
   - it gets the next grade's subjects, and each subject the class keeps keeps its teacher;
   - the twelfth grades finish school, and their accounts can be closed at the same time.

   Press *Kalo klasat* once. It is logged, and it cannot be done twice.
3. Prepare the new year:
   - add the new tenth grades and their students;
   - set the rooms, the timetable and the electives;
   - move a student who repeats a grade from their account.
4. **Make the new year current** in *Vitet shkollore*. From then on the old year stays as it was: teachers can no longer change its homework, tests or marks, and the administrator can no longer correct them or edit its classes.

## 9. When something goes wrong

- **Errors** are written to `storage/logs/` (one file a day). The visitor sees only a short message in Albanian.
- **"Platforma është përkohësisht jashtë funksionit"** means the database cannot be reached. Check MariaDB or MySQL and the password in `config.local.php`.
- **Who did what, and when** is under *Aktiviteti*, as the administrator.
- **Security** is described in `docs/SECURITY.md`, and **how it is tested** in `docs/TESTING.md`. Run the tests on a development copy, never on the live server: they sign in with test accounts and change data.
