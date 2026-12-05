# Test accounts — development only

`php database/demo/test-accounts.php` creates, or resets, these accounts on a **local development** database. The script refuses to run unless `app.env` is `development`.

**These accounts must never exist on the live server.** The live database is built from `schema.sql` and `seed.sql` only (`docs/DEPLOYMENT.md`), and `php database/check-launch.php` refuses one that holds them.

| Username | Password | Role | Purpose |
|---|---|---|---|
| `prove.admin` | `Prove-Admin-2026` | Administrator | admin area |
| `prove.mesimdhenes` | `Prove-Mesimdhenes-2026` | Mësimdhënës | teacher area |
| `prove.nxenes` | `Prove-Nxenes-2026` | Nxënës | student area |
| `prove.fillestar` | `mali-libri-deti-47` | Nxënës | temporary password: must choose a new one at first sign-in |
| `prove.joaktiv` | `Prove-Joaktiv-2026` | Nxënës (inactive) | a deactivated account cannot sign in |

Running the script again restores these passwords and clears their failed sign-in attempts.

## School structure (`php database/demo/school.php`)

Loads the 2026/2027 structure from `school-data.php`. It is safe to run again; nothing is duplicated, and changes made in the admin panel are kept.

**Real data** (from the school; the source photos stay on the developer's machine, not in the repository):
- **45 classes**, each with the subjects and weekly hours of its grade's curriculum (`database/seed.sql`):
  - morning: **XI-1 … XI-7 and XII-1 … XII-15**, with their real homeroom teachers from the official timetable *Orari i mësimit, Paradite, 2026/2027* (29.09.2026; the same as on the sheet of 21.09.2026);
  - afternoon: **X-1 … X-15 and XI-8 … XI-15**.
- **The school's 72 teachers** with their timetable numbers (`staff.php`, from the staff list 2026–2027).
  - They are records **without sign-in credentials** until the admin issues login slips (T05), and are shown on the public website.
  - Which subjects they teach is filled into `staff.php` as the school sends it. So far only 26 (Enver Bajrami) is known: Matematikë and Orientim në karrierë. Subjects go to a teacher who has none in the database yet, so subjects ticked in the admin panel are kept.
- **Electives** (`school-data.php`): XII-1, XII-2, XII-5, XII-8, XII-9 and XII-10 take *Orientim në karrierë* in place of *Mësim zgjedhor* (taught by 26).
- **The official morning timetable** (`timetable-morning.php`): the printed sheet, a teacher's number in every cell. It is loaded into the timetable in numbers (`/admin/orari/numrat`) while the morning has none, so changes made there are kept.
  - It becomes a class's timetable as soon as the subjects of all the class's teachers are known. It replaces only a demo timetable; a class whose timetable has real teachers is left alone.
  - Until then the morning classes keep the demo timetable below.
  - **A newly printed sheet:** copy its numbers into the file, then run `php database/demo/timetable-update.php`. It puts the file into a database that already has a sheet (this one, or the hosted copy: docs/DEPLOYMENT.md, F). It lists each lesson that changes ("XII-1, e enjte, ora 1: 60 → 36"), saves only after you type `po` (`--yes` skips the question), logs the change, and names the problems the sheet has, as `/admin/orari/numrat` does. A class whose week was the old sheet gets the new one, as does a ready class that still has the demo week; a week changed by hand in the class editor is kept, and named for the admin to apply. On 5 Dec 2026 the sheet of 29.09.2026 changed 18 Thursday lessons in XII-1, -2, -3, -7, -8, -9 and -10; as printed, teacher 50 is in XI-2 and XII-7 at once on Thursday, period 3.
- **The morning's daily duty** (*kujdestaria e ditës*, `duty-morning.php`): who keeps watch in the hall and on each floor, per day, by timetable number, from the bottom of the official morning timetable. It is loaded only while the morning has no roster, so changes made in the admin panel are kept.

**Demo data** (development only, until the school's data arrives):
- **Demo teachers** ("Demo Matematikë 1", "Demo Matematikë 2" …) teach every subject whose real teacher is not known.
  - Each has at most 20 lessons a week (the norm), is hidden from the public website and has no timetable number.
  - They are also the afternoon classes' homeroom teachers.
- The test account `prove.mesimdhenes` teaches Matematikë in XII-1, XI-5 and X-13, so the teacher's pages have something to show in both shifts.
- **A demo timetable** for every class that has none: each subject as many times a week as planned, at most twice a day, no teacher in two classes at once. It is generated with a fixed seed, so it is the same on every run.
- **10 student accounts**, all with the password **`Nxenes-Demo-2026`**:

| Username | Name | Class |
|---|---|---|
| `ariana.gashi` | Ariana Gashi | XII-1 |
| `blend.hoxha` | Blend Hoxha | XII-1 |
| `diellza.morina` | Diellza Morina | XII-1 |
| `lorik.berisha` | Lorik Berisha | XII-1 |
| `erion.shala` | Erion Shala | XI-5 |
| `era.kelmendi` | Era Kelmendi | XI-5 |
| `rron.bytyqi` | Rron Bytyqi | XI-5 |
| `dea.hasani` | Dea Hasani | X-13 |
| `leart.krasniqi` | Leart Krasniqi | X-13 |
| `albiona.rexhepi` | Albiona Rexhepi | X-13 |

## Sample homework, tests and marks (`php database/demo/coursework.php`)

Run after `school.php`. It gives XII-1, XI-5 and X-13 (the classes with demo students) a few assignments in several subjects, each set by that subject's teacher in the class: `prove.mesimdhenes` has Matematikë in all three.
- Deadlines are counted from the day the script runs: one has already passed, the others are ahead, and one is still a draft (*Skicë*).
- *Ekuacionet kuadratike* (XII-1) has a short text file as material.
- The class's students are notified about the assignments that are still open.
- Some demo students have handed work in: Blend Hoxha and Diellza Morina (XII-1), Lorik Berisha, Erion Shala (XI-5) and Dea Hasani (X-13). Diellza's biology answers came in late. Ariana Gashi has handed in nothing, so every step can be tried with her account.
- The teachers have answered some of it: Blend's *Ekuacionet kuadratike* got 17 of 20 points and a 4, both biology answers are marked (5 and 3), and Diellza's *Ekuacionet kuadratike* was sent back for revision with a comment.
- Tests (T13): *Testi i kapitullit 2: funksionet* in XII-1 was held 8 days before the script ran, and its results are in (Ariana 15, Blend 18, Diellza 13 and Lorik 11 points of 20, each with the mark the points suggest). The half-year exam in XII-1 (in 9 days) and a test in XI-5 (in 2 days) are ahead. *Testi: bashkësitë* in X-13 was held 3 days before and waits for its results, so the results grid can be tried there.
- Marks entered by hand in the grade book: oral answers of Ariana and Lorik and Diellza's work in class (XII-1), and Era's oral answer (XI-5). The students are notified about their marks. No term grades are set, so closing a term can be tried from the start.

It is safe to run again (an assignment, test or hand-entered mark with the same title in the same class and subject is left alone). The tests never depend on it.

## Sample announcements (`php database/demo/announcements.php`)

Run after `test-accounts.php` and `school.php`. Times are counted from the day the script runs.
- From the administration (`prove.admin`, shown to readers as *Administrata e shkollës*): a pinned welcome for everyone, *Mbledhja me prindër* for the students (shown for 9 more days), *Mbledhja e këshillit të mësimdhënësve* for the teachers, and *Regjistrimi për garat e matematikës* for the students, whose last day has passed: only the administrator's list shows it (*Të skaduara*).
- From `prove.mesimdhenes`: one for XII-1 and one for XI-5 that shows for 4 more days. So the demo students of XII-1 and XI-5 each see their class's, X-13's students see none for their class, and the teacher can try changing their own.

It is safe to run again (an announcement its author already has, with the same title, is left alone). The tests never depend on it.

## Sample news (`php database/demo/posts.php`)

Run after `test-accounts.php`. Dates are counted from the day the script runs.
- Six published posts across the four sections (*Lajme*, *Arritje*, *Aktivitete*, *Shpallje*), published over the last three weeks, so Ballina, *Lajme*, an article and "Në fokus" have something to show. The newest of *Lajme* is in "Në fokus", with the school's photo as its cover (copied into `public/uploads/posts/`).
- One draft, which only the administrator sees.
- The texts are samples. They must never reach the live server: nothing from `database/demo/` is run there, and `php database/check-launch.php` refuses a database that holds them.

It is safe to run again (a post with the same title is left alone). The tests never depend on it.

Rebuild everything from scratch (development only):

```
C:\xampp_ick\mysql\bin\mysql.exe -u root -e "DROP DATABASE IF EXISTS kuvendi_lms; CREATE DATABASE kuvendi_lms CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
C:\xampp_ick\mysql\bin\mysql.exe -u root --default-character-set=utf8mb4 kuvendi_lms -e "source C:/xampp_ick/htdocs/lms-system/database/schema.sql; source C:/xampp_ick/htdocs/lms-system/database/seed.sql;"
C:\xampp_ick\php\php.exe database/demo/test-accounts.php
C:\xampp_ick\php\php.exe database/demo/school.php
C:\xampp_ick\php\php.exe database/demo/coursework.php
C:\xampp_ick\php\php.exe database/demo/announcements.php
C:\xampp_ick\php\php.exe database/demo/posts.php
```

The school's real first administrator is created with `php database/create-admin.php` instead. That script generates a username and a one-time temporary password.

## The hosted copy (T26)

For the class project's hosted copy, these scripts are run by `php database/install.php --demo` (docs/DEPLOYMENT.md, "Render and Aiven"), with `KUVENDI_DEMO=hosted` (`mode.php`):
- the same demo school, but no password from this page: every account gets one nobody knows;
- of the test accounts only `prove.admin` and `prove.mesimdhenes` are made;
- the news photo is the one the container carries (`posts/demo-shkolla.jpg`), and the sample homework has no attachments: the files would land on the computer running the installer, not on the server;
- at the end the installer issues four logins a temporary password, shown once: `prove.admin`, `prove.mesimdhenes`, `ariana.gashi` and `erion.shala`.
