# Testing

How the portal and the public site are tested, and the checklist per role (T20). Every item below was **executed on 3 December 2026** on the development setup, and passed.

## 1. Running the tests

On the local development setup only (XAMPP running, the database built from `database/schema.sql` and `database/seed.sql`, the demo data loaded as `database/demo/README.md` describes). From the project folder, in Git Bash:

```
php tests/copy_test.php
php tests/router_test.php
bash tests/database_test.sh
bash tests/auth_test.sh
bash tests/users_test.sh
bash tests/school_data_test.sh
bash tests/structure_test.sh
bash tests/timetable_test.sh
bash tests/schedule_views_test.sh
bash tests/duty_test.sh
bash tests/sheet_test.sh
bash tests/assignments_test.sh
bash tests/submissions_test.sh
bash tests/reviews_test.sh
bash tests/grades_test.sh
bash tests/announcements_test.sh
bash tests/dashboards_test.sh
bash tests/news_test.sh
bash tests/site_test.sh
bash tests/admin_test.sh
bash tests/workflows_test.sh
bash tests/security_test.sh
bash tests/rollover_test.sh
bash tests/backup_test.sh
bash tests/assistant_test.sh
bash tests/hosting_test.sh
node tests/ui_test.mjs
```

Each exits with 0 only when all its checks pass. The assistant's suite starts its own stand-in for Anthropic's API, which `config.local.php` must point the assistant at (see the top of `tests/assistant_test.sh`). What each one proves is in `tests/README.md`. The last one opens every page in Chrome (headless) at four widths and checks the layout, the tap targets, the screen-reader names, the headings and the keyboard; it needs Node 22+ and Chrome or Edge.

- Every suite puts the database back as it found it: what it adds is removed, what it changes is restored, and the activity log keeps only what was there before the run (even when a run fails half-way).
- They talk to the running site over HTTP, signed in as the test accounts, so they test the real pages, the router, the CSRF checks and the policies together.

**Last full run, 5 Dec 2026 (T30):** the copy follows the style (280 files); 13 router checks; 29 of 29 bad rows refused by the database; 3 043 checks in 23 suites (the security review's 324, the end of the year's 61, the backups' 25, the assistant's 251, the timetable in numbers' 99 and the hosting's 106 included); 90 in the browser. No failures. In that run the timetable in numbers failed 8 checks, which still expected the sheet of 21.09.2026, and the hosting 1, whose old sheet clashed with the new one; both were corrected and run again, with the copy: 99, 106, 280 files.

## 2. The workflows, end to end

`tests/workflows_test.sh` runs the whole school story once, on a class that did not exist before, across the three roles. The other suites test each step in depth.

| Workflow | What happens in the story | In depth |
|---|---|---|
| **W1** Setting up | The administrator adds a class (XI, the next section, the morning) and it receives the curriculum's subjects. The administrator then gives Matematikë to a teacher and puts a lesson in the timetable on a morning when the teacher is free. | `structure_test`, `timetable_test`, `sheet_test`, `duty_test` |
| **W2** Onboarding | Two students are added with login slips. They sign in with the slip, choose their own password (the slip's password stops working), and land on *Paneli*. On the lesson's day it shows the lesson, their class, their subjects and the teacher. | `users_test`, `auth_test`, `schedule_views_test` |
| **W3** Homework | The teacher drafts the homework and publishes it, and both students are notified. One student hands it in; the teacher's table shows who has and who has not. The teacher returns it with a comment, the student hands it in again and gets a 5, filed as homework. The student sees the mark and the comment. | `assignments_test`, `submissions_test`, `reviews_test` |
| **W4** A test | The teacher records yesterday's test. The results go in one grid: 18 of 20 points suggest a 5, the other student gets a 3. Both are notified and see their mark on *Vlerësimet*. | `grades_test` |
| **W5** Closing a term | The grade book lists the class. The teacher sets the term grades and the student sees them on *Notat*. | `grades_test` |
| **W7** Announcements | The administrator and the teacher each write to the new class. Its students and its teacher read them; a student of another class reads neither. | `announcements_test` |
| **W6** News | The administrator publishes a post; it is on *Ballina* and has its own page. | `news_test`, `site_test` |
| — The administrator's view | *Detyrat* filtered to the class shows the homework. *Statistikat* shows the class's two students, both signed in. *Aktiviteti* has each step. | `admin_test` |

**W8, the end of the year**, has its own suite, `tests/rollover_test.sh`, since it switches the current year. It runs these steps:
1. The next year is added through its form.
2. The plan shows the moves, and nothing changes until the button.
3. The classes move one grade up with their students, and the graduates' accounts are closed.
4. Moving twice is refused.
5. With the new year current, the old one is read-only: last year's homework gives the teacher a 404, and the administrator can no longer open last year's class or correct its marks. With the old year current again, everything opens as before.

## 3. The checklist per role

### 3.1 A visitor (the public site)

- ✅ *Ballina*:
  - the statement and a lead made of facts (or the school's own);
  - "Në fokus", the latest news, the school in numbers (equal to the database), the programmes with their real shifts;
  - the principal's word, but only once it is written (`site_test`).
- ✅ *Lajme*: the newest first, 12 a page, the sections; an article with its photo, its canonical address and its sharing tags; drafts and unknown addresses give 404 (`site_test`, `news_test`).
- ✅ *Rreth nesh*, *Programet* and *Pyetje të shpeshta* show the school's own data and texts, escaped. "Shkolla në numra" shows a figure the administrator set ("900+") as it is (`site_test`, `admin_test`).
- ✅ No staff names for a visitor (T24): *Stafi* is not in the menu and sends them to *Hyr*, and the principal's word is signed without the name. Signed in, *Stafi* lists the teachers, with no e-mail addresses (`site_test`, `security_test`).
- ✅ *Kontakti*: refuses bad input; a sent message is stored and the visitor thanked. The honeypot works, and the sixth message in ten minutes from one network is refused (`site_test`).
- ✅ The footer: the school's contact details, social pages and useful links (`http(s)` only), all set from the admin pages (`admin_test`).
- ✅ The portal's pages send a visitor to *Hyr* (every suite).

### 3.2 Nxënësi (student)

- ✅ Sign-in:
  - first time with the slip, then their own password;
  - a wrong password gets one general message;
  - too many tries are slowed down;
  - a deactivated account cannot sign in (`auth_test`, `users_test`, `workflows_test`).
- ✅ *Paneli*: the lesson now and next, today's lessons, homework still to do, tests ahead, the latest marks with the average, announcements and a line of school news. Each module agrees with its full page, and each has its empty state (`dashboards_test`).
- ✅ *Orari*: the week and the day, with "now" at chosen moments, including the big break, after school and the weekend; changes to the timetable are pointed out (`schedule_views_test`).
- ✅ *Lëndët*: the class's subjects and their teachers. A subject's page shows its assignments, tests and marks (`schedule_views_test`, `workflows_test`).
- ✅ *Detyrat*:
  - the list and each assignment;
  - handing in text and files, and changing them until the deadline;
  - late work, accepted and marked as late, or refused;
  - work returned for revision and handed in again;
  - the mark and the comment;
  - files they may download and files they may not (`assignments_test`, `submissions_test`, `reviews_test`).
- ✅ *Vlerësimet* and *Notat*: the tests ahead and held, the marks, the subjects' weighted averages, the term grades and the overall average (`grades_test`, `workflows_test`).
- ✅ *Njoftimet* and *Lajmërimet*:
  - students read only what is meant for them;
  - pinned announcements come first;
  - an announcement shows until its last day;
  - opening a notification marks it as read (a POST), and so does "all as read" (`announcements_test`).
- ✅ *Profili*: their details, and changing the e-mail and the password (`auth_test`).
- ✅ Every page of another class or another student, and every page of the teachers and administrators: 404 or 403 (every suite).
- ✅ With no class yet, every page says what is missing and who sets it up (checked by hand, T19).

### 3.3 Mësimdhënësi (teacher)

- ✅ *Paneli*: the day across both shifts, the duty, what waits for marking (the longest first), tests ahead, the latest assignments with how many handed in, drafts (`dashboards_test`).
- ✅ *Orari* and *Klasat*: their week; each class with its students and subjects (`schedule_views_test`).
- ✅ *Detyrat*:
  - drafts with materials and what the form refuses (scripts disguised as PDFs, oversized or too many files);
  - publishing, with each student notified once;
  - the class's table, reviewing (points suggest a mark), returning work, changing a mark;
  - deleting only while nothing was handed in or marked (`assignments_test`, `submissions_test`, `reviews_test`).
- ✅ *Vlerësimet*:
  - scheduling a test and entering its results in one grid;
  - moving a test, with its marks following it;
  - deleting one only while it has no results (`grades_test`).
- ✅ *Ditari i notave*: weighted averages, the marks they suggest, term grades saved, changed and taken back. Marks entered by hand (`grades_test`).
- ✅ *Njoftimet*: they write only to classes they teach and change or delete only their own (`announcements_test`).
- ✅ Another teacher's class, assignment, submission or mark: 404 (`assignments_test`, `submissions_test`, `grades_test`, `schedule_views_test`).

### 3.4 Administratori (administrator)

- ✅ *Paneli*: the four numbers with their lists, the activity log, shortcuts, the setup checklist, the latest news, new messages (`dashboards_test`, `admin_test`).
- ✅ People:
  - students, teachers and accounts: added, found, changed, activated and deactivated;
  - login slips one at a time, per class or for all teachers; the slip's password is never logged;
  - the last active administrator cannot be removed (`users_test`).
- ✅ Structure: school years and terms, the curriculum, subjects, electives, rooms, classes, who teaches what (`structure_test`, `school_data_test`).
- ✅ *Orari*:
  - the timetable builder, which refuses teacher and room clashes, also across shifts;
  - the timetable in numbers and the bell schedule;
  - the daily duty;
  - the whole-school sheet (`timetable_test`, `sheet_test`, `duty_test`).
- ✅ *Notat*: every mark and term grade of the year; corrections need a reason, are logged and the student is notified (`grades_test`).
- ✅ *Detyrat*: every assignment of the year, read-only (`admin_test`).
- ✅ *Njoftimet* and *Lajmet*: for anyone, changed or deleted, logged. News drafts, cover photos and sections (`announcements_test`, `news_test`).
- ✅ *Faqja e shkollës*, *Cilësimet*, *Mesazhet*, *Statistikat* and *Aktiviteti* (`admin_test`).

### 3.5 The assistant (T25, T27, T28)

- ✅ On every page of the site and the portal, not on *Hyr*: a visitor learns the school's details, the bell times, the classes' timetables and how the portal works, but no names. A signed-in reader also gets the teachers and the principal; a student their class, homework and tests; a teacher their week (`assistant_test`).
- ✅ Answered by the portal itself, without the model: greetings, a question far from school, a class's lessons on a day or now, the bells, a student's homework, tests, marks and homeroom teacher, the terms, the contacts, where a page is (`assistant_test`, at a fixed Friday moment).
- ✅ The model gets the knowledge its question touches: the school, the education system of Kosovo (the Matura, the terms, marks) and the reader's part of the portal guide; its tagged answer gives follow-ups and a link to the reader's own pages; a time or number it was not given is asked again; Groq's second model answers when the first cannot (`assistant_test`).
- ✅ The conversation, the limits, the errors and what is stored (only counts) (`assistant_test`); the panel on a phone and with the keyboard, its chips, links only to this site, and no other reader's conversation kept in the tab (`ui_test`).

### 3.6 Every role

- ✅ Every POST needs the form's token: a POST without it changes nothing and gets the expired-session page. Nothing changes on a GET; a GET on a POST-only address gives 405 (`router_test` and every suite).
- ✅ Every ID taken from an address is checked: someone else's record gives 404, another role's page 403 (every suite).
- ✅ Everything a person typed is escaped wherever it is shown, and markup in it stays text (`news_test`, `site_test`, `admin_test`, `announcements_test`).
- ✅ The copy follows ARCHITECTURE §12 (`copy_test`).
- ✅ The database refuses impossible rows: marks outside 1–5, a student in two classes in one year, timetable clashes and the like (`database_test`).

## 4. Checked by hand

These are things the HTTP tests cannot see. They were checked in a browser at 375 px (a phone) and 1440 px, on 3 Dec 2026.

- ✅ The phone menu (*Më shumë*): it opens over the page with focus inside it, and Escape closes it and returns focus to the button.
- ✅ *Shfaq fjalëkalimin* on *Hyr*: it shows and hides the password, and its state (`aria-pressed`) and label follow.
- ✅ The confirm dialog before a deletion:
  - it is modal and names what will be deleted;
  - focus starts on *Anulo*, and *Anulo* deletes nothing;
  - confirming deletes the item and logs it;
  - the success message can be closed.
- ✅ The public site's blocks fade in as they scroll into view, but not with reduced motion and not without JavaScript (T19).
- ✅ No student or public page scrolls sideways on a phone; long tabs share one row (T19).
- ✅ The new admin pages of T18 read and lay out as designed at both widths.

Left for launch day (T23), on the school's own machines: printing the login slips and the timetable on the school's printer.

## 5. What T20 found

- **Fixed:** the older suites left their own actions in the activity log, about 70 entries a run, so the development log filled with test entries. Every suite now notes where the log ends when it starts and removes everything after that point on exit, whatever the outcome.
- **Fixed in T19:** the permission matrix in ARCHITECTURE still said the administrator edits assignments. As built, the administrator only views them.
- The end-to-end story found no faults in the product. Its first run failed two of its own checks, and both were mistakes in the test, not the product:
  - it looked for the teacher's comment on the subject page, but the comment is shown on the assignment's page;
  - it expected the wrong address after a teacher posts an announcement: a teacher returns to *their own* announcements.
