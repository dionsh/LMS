# Roadmap — task by task

The LMS is built **one task at a time**. Each task ends with something that runs and has been tested, and then pauses for review before the next one starts. Tick a box only when its **Done when** check has actually been performed.

The order differs slightly from a plain feature list, for two reasons:
- the **design system comes early**, so every page is built on it rather than restyled later;
- the **admin's school structure comes before teacher/student features**, because teachers and students can only see classes, subjects and timetables once they exist.

Legend: ✅ done · 🟡 partly done · 🔜 next · ⬜ planned

---

## Phase 0 — Plan

- ✅ **T00 · Analysis & architecture**
  - Deliverable: [ARCHITECTURE.md](ARCHITECTURE.md), covering roles, permissions, auth, workflows, URL map, design system from the logo, glossary and security.
- ✅ **T01 · Database design**
  - Deliverables: `database/schema.sql` (30 tables, 44 FKs) and `database/seed.sql` (reference data), imported into `kuvendi_lms`.
  - Done when: import is clean, UTF-8 is verified, and 13 negative constraint tests are rejected. **Passed 26 Sep 2026.**

## Phase 1 — Foundation

- ✅ **T02 · Core skeleton** — **done 26 Sep 2026**: 13/13 router tests, 22/22 environment checks on `/_sistemi`, private folders refused, CSRF rejects missing/forged/foreign tokens, production 500 page leaks nothing, fallback page works with the DB down.
  - Deliverables:
    - root and `public/` `.htaccess`, front controller, `bootstrap.php`, `config/` (+ `config.local.php`)
    - PDO `Database`, `Router` with route groups and middleware, `View` with layouts, `helpers.php` (`e`, `url`, `asset`, Albanian dates and numbers)
    - error pages 403 / 404 / 419 / 500, security headers, logger
  - Done when:
    - `http://localhost/lms-system/` renders through the router;
    - an unknown URL shows the Albanian 404;
    - `/lms-system/app/…`, `/config/…` and `/storage/…` are refused;
    - the DB connection and time zone are verified.
- ✅ **T03 · Design system & layouts** — **done 26 Sep 2026**. Style guide at `/_stilet`, portal demo at `/_stilet/portali` (development only).
  - Verified:
    - 20/20 colour pairs pass WCAG AA, computed live from `tokens.css`;
    - fonts load from our own server, with tabular figures;
    - no horizontal scroll at 375 px; every touch target ≥ 44 px;
    - drawer and menu handle focus and Esc correctly;
    - no CSP violations.
  - Fixed during review: the focus ring and active-state underlines moved to the stronger teal (the logo teal is 2.99:1 on paper).
  - Deliverables:
    - tokens (§11.2–11.3), base styles and components (§11.5)
    - logo mark as crisp SVG and the line motif
    - self-hosted Newsreader + Manrope — will ask before downloading the font files
    - three layout shells: public site, auth, portal (sidebar + phone tab bar)
    - a dev-only style-guide page
  - Done when: every component renders at 375 px and 1440 px, and the contrast pairs pass AA.
- ✅ **T04 · Authentication & roles** — **done 27 Sep 2026**: `tests/auth_test.sh` passes 71/71 over real HTTP.
  - Verified:
    - every role is shut out of the other areas (403) and guests are sent to *Hyr*;
    - the session id changes at sign-in; portal pages are `no-store`; POSTs without a token are refused;
    - wrong password and unknown account give the same answer;
    - the 6th attempt is locked, while other accounts on the same network keep working;
    - a deactivated user is out on their next click;
    - temporary passwords must be replaced;
    - profile e-mail/phone are validated and unique.
  - `database/create-admin.php` tested end to end.
  - Deliverables:
    - *Hyr* (username or e-mail) and *Dil*; no sign-up page
    - hardened sessions, login throttling, role guards, ownership-policy base
    - forced password change on first login, *Profili* (details + password)
    - `php database/create-admin.php` to create the first admin
  - Done when:
    - a student opening `/admin` or `/mesimdhenesi` gets 403, and a teacher opening `/admin` gets 403;
    - a POST without a token gets 419;
    - the 6th wrong password is throttled;
    - a deactivated user is logged out on their next request.

## Phase 2 — Admin: the school's structure

- ✅ **T05 · User management** — **done 27 Sep 2026**: `tests/users_test.sh` passes 61/61.
  - Verified:
    - a student added through the form signs in with the password printed on the slip and must choose a new one;
    - all 80 teachers get slips in one step (one log line, no passwords logged);
    - class slips go only to students who have not signed in;
    - slips are visible only in the issuing admin's session and disappear on "Mbaro";
    - A4 print layout measured at 8 slips of 93 × 68 mm, content fitting;
    - self-deactivation is blocked;
    - malformed (non-UTF-8) input gives a normal 422, never a 500.
  - Deliverables:
    - list, filter, search and paginate users; add students, teachers and admins (generated username)
    - **one-time printable login slips**: for one person, for a whole class (students not yet signed in), or for all teachers without credentials
    - edit, activate/deactivate (never yourself, never the last admin), issue a new temporary password
    - teacher profile fields for the public staff page
    - (spreadsheet import dropped at the school's request)
  - Done when:
    - slips print cleanly on A4;
    - a student added through the form can sign in with their slip and is forced to change the password;
    - all 80 teachers can be given slips in one step.
- ✅ **T06 · Academic structure** — **done 27 Sep 2026**: `tests/structure_test.sh` passes 103/103, and `tests/database_test.sh` rejects 21/21.
  - Verified:
    - a class added through the form gets its grade's subjects;
    - every subject can be given a teacher, and the subject's own teachers are offered first;
    - a subject added to a grade's curriculum reaches all its classes; one taken out leaves them unless it is in use;
    - the rules hold: one section number per grade and year, one homeroom class per teacher, one class per room and shift;
    - subjects and rooms that are in use cannot be deleted, only deactivated;
    - a new school year can be made current and back;
    - every change is in the activity log.
  - Deliverables:
    - grades as data (`grade_levels`) and the curriculum per grade (*Plani mësimor*: subjects and weekly hours)
    - the school's 16 subjects (seed); years & terms (set current); rooms
    - classes (grade, section, stream, shift, homeroom teacher, own room), labelled **XII-1** as on the official timetable
    - students are enrolled and moved from their account page; subject → teacher per class, with weekly hours
    - teachers' subjects and their number on the printed timetable
  - Done when:
    - a class added through the form has its subjects and can be given a teacher for each;
    - a curriculum change reaches every class of the grade.
- ✅ **T06b · The school's real data** — **done 27 Sep 2026**: `tests/school_data_test.sh` passes 49/49, `tests/structure_test.sh` 108/108 and `tests/database_test.sh` 22/22.
  - Verified:
    - every grade's curriculum adds up to 30 lessons a week (X 14 subjects, XI 13, XII 12), with the hours the school gave;
    - the 45 classes are in the right shift (morning XI-1…7 and XII-1…15; afternoon X-1…15 and XI-8…15);
    - the 72 teachers carry their number from the staff list (26 = Enver Bajrami, 53 = Besarta Ajeti);
    - no teacher is above the 20-lesson norm;
    - a half norm is saved and a teacher above it is flagged.
  - Deliverables:
    - curriculum with the school's weekly hours; Filozofi and Psikologji as two XI subjects; Teknologji shown as TIK
    - 45 classes in two shifts; the school's 72 teachers from the staff list with their timetable numbers
    - teaching norm per teacher (20 lessons, less for part-time), with load against norm on the teacher list, the teacher's page and in the subject-assignment lists
    - the photos of the timetable and the staff list are no longer kept in the repository; their content is in `database/demo/`
- ✅ **T06c · Electives (lëndë zgjedhore)** — **done 27 Sep 2026**: `tests/structure_test.sh` passes 128/128, `tests/school_data_test.sh` 60/60, `tests/sheet_test.sh` 97/97 and `tests/database_test.sh` 29/29.
  - Verified:
    - *Orientim në karrierë* takes the place of *Mësim zgjedhor* in XII-1, XII-2, XII-5, XII-8, XII-9 and XII-10, with its 2 lessons a week. Every class still plans 30 lessons, and XII-1's students see the subject by its own name.
    - An elective is added under Lëndët (*Lëndë zgjedhore në vend të …*). It cannot have grades of its own, a subject that has electives cannot be one, and one in use cannot be deleted.
    - A class chooses its elective on its page: the same row keeps its teacher and lessons, and saving the curriculum does not bring *Mësim zgjedhor* back.
    - 26 (Enver Bajrami) teaches Matematikë and *Orientim në karrierë*. In the timetable in numbers, 26's career-orientation lessons fall on Thursday in XII-1 (2nd and 4th lessons) and XII-2 (1st and 6th), as the school said, and a correction made in the class editor stays.
  - Deliverables:
    - electives (`subjects.fills_subject_id`), set on the subject form and chosen per class on the class page
    - *Orientim në karrierë* in the seed and in its six classes (`database/demo/school-data.php`)
    - in the timetable in numbers: which of a teacher's lessons are which subject, when the teacher has two in one class
- 🟡 **T07 · Demo school data** — **part done 27 Sep 2026** (brought forward at the school's request):
  - `database/demo/school.php` loads the school's real structure (T06b), and, only where the school's data is not known yet:
    - demo teachers ("Demo Matematikë 1" …, at most 20 lessons a week) for subjects whose real teacher is not known;
    - demo homeroom teachers for the afternoon classes;
    - a generated timetable for classes without one;
    - 10 student accounts in X-13, XI-5 and XII-1.
  - Timetable (T08): a clash-free demo week for every class.
  - Sample homework (T10) and submissions (T11): `database/demo/coursework.php`, a few assignments in XII-1, XI-5 and X-13 and some of the work handed in.
  - Still to come: sample reviews, tests and marks with T12–T13.
  - Deliverable: `database/demo/` with a realistic test school (a few classes, ~8 teachers, ~60 students, timetable, sample work) so every later task can be tested properly. Test logins are recorded there, not in chat.
- ✅ **T08 · Timetable & bell schedule** — **done 27 Sep 2026**: `tests/timetable_test.sh` passes 78/78.
  - Verified:
    - the demo timetable has 30 lessons for each of the 37 classes (6 a day), every subject exactly its weekly hours, no teacher or room clash;
    - a teacher already in XI-5 cannot be put into XII-1 at the same time (422, named in the message, nothing saved);
    - a room cannot hold two classes at once, while a morning and an afternoon class can use the same room;
    - clashes are judged by clock time: moving the afternoon's first period onto the morning's makes exactly the expected 29 clashes appear;
    - changing the bell times moves every class's lessons without touching the timetable;
    - a period still in use cannot be removed; a 7th period can be added and appears in the editor and the sheet;
    - saving a changed week notifies the class's students once (no pile-up), an unchanged week notifies no one;
    - planned vs scheduled hours show on the editor, the class list and the sheet.
  - Deliverables:
    - **the whole-school sheet** (*Orari i mësimit*), per shift, laid out like the printed timetable:
      - classes down the side, days × periods across, grade bands, homeroom teachers on the right;
      - cells show the subject or, like the paper, the teacher's number (initials until numbers are entered), with a legend;
      - prints on one A4 landscape page per shift;
      - clash and completeness report
    - grid timetable builder per class (admin only): subject per slot, optional room for lessons outside the class's room; busy teachers and rooms are marked in the lists
    - clash detection by real clock time (teacher, room; one lesson per class and slot in the database)
    - bell schedule editor for both shifts (24-hour times, add/remove periods)
    - planned-vs-scheduled hours
    - students notified when their class's timetable changes (the bell list itself comes in T14)
    - demo timetable for all 37 classes (seeded, the same on every run)
- ✅ **T08b · Daily duty (Kujdestaria e ditës)** — **done 27 Sep 2026**: `tests/duty_test.sh` passes 43/43, `tests/database_test.sh` 26/26.
  - Verified:
    - the morning roster from the official timetable is loaded: the hall and three floors, 31 places filled, Monday 27 · 36, 70 · 63, 42 · 29, 47;
    - every teacher on the morning roster teaches that morning;
    - the same teacher twice on one day, or a student, is refused (422, nothing saved); saving an unchanged roster changes nothing;
    - the afternoon roster is kept apart from the morning's;
    - posts can be added (1–6 places), renamed and shrunk (teachers in removed places are taken off); a post in use cannot be removed;
    - the admin area only, CSRF on every change, and every change is in the activity log.
  - Deliverables:
    - **duty posts** (*vendet*): Salla, Kati i parë, Kati i dytë, Kati i tretë, each with a number of places, editable
    - **the roster per shift** (`/admin/kujdestaria`): day × post × place, a teacher in each; teachers who have lessons that day in that shift are listed first
    - the roster under the whole-school sheet, as on the printed timetable (it prints with it)
    - the teacher sees their duty days on *Orari*, and "Sot keni kujdestarinë e ditës" on the dashboard that day
    - the database refuses two teachers in one place and one teacher twice a day in a shift
- ✅ **T08c · The timetable in numbers (Orari me numra)** — **done 27 Sep 2026**: `tests/sheet_test.sh` passes 82/82, `tests/database_test.sh` 28/28.
  - Verified:
    - the official morning timetable is in the system as printed:
      - 660 numbers in the 22 morning classes (XI-1 on Monday: 29 68 35 44 44 29) and 57 teachers;
      - every number is on the staff list, every homeroom teacher teaches their own class, and nobody is above 20 lessons.
    - Problems are shown, with the cells marked: a number that is nobody's, or a teacher in two classes at once.
    - A letter, 0 or 1000 in a cell is refused (422, nothing saved), and so is a form that did not arrive whole.
    - With made-up subjects for the 12 teachers of XI-1, XI-1 and XI-3 (which have the same teachers) become ready. Applying them:
      - gives each subject its teacher from the sheet and replaces their week (Monday, 1st lesson: Matematikë with 29), with no clash anywhere;
      - flags a teacher with two subjects in one class (1 + 2 lessons);
      - changes nothing the second time.
    - A subject the admin gave a teacher in the class comes first, and classes still waiting keep their week.
    - The loader keeps a sheet that already exists and never undoes an applied class.
  - Deliverables:
    - **the timetable in numbers** (`/admin/orari/numrat`, per shift): a grid laid out like the printed sheet with a number in every cell, typed like a spreadsheet (arrow keys, Enter)
    - what the numbers say:
      - problems: unknown numbers, a teacher in two classes at once, clashes with the other shift;
      - things to check: hours that differ from the plan, two subjects in one class, a homeroom teacher without lessons in their class, lessons above the norm;
      - each teacher's lessons, classes and subjects, and the state of every class.
    - **applying** it: every class whose numbers can all be read as its subjects gets the sheet as its timetable, its subjects get the sheet's teachers, and its students are notified
    - the official morning timetable in `database/demo/timetable-morning.php`, which the loader applies to each class once its teachers' subjects are known
    - fixed: the timetable sheets and tables no longer make the page wider than a phone screen
  - Waiting for the school: which subject each teacher teaches. Once that is in `database/demo/staff.php` (or ticked on each teacher's page), the morning classes become ready. The school will send it, with the afternoon timetable, later in the project (probably near the end).

## Phase 3 — LMS core

- ✅ **T09 · Portal shells & timetable views** — **done 27 Sep 2026**: `tests/schedule_views_test.sh` passes 69/69.
  - Verified (with `?tani=` to set the moment, development only):
    - at 09:10 on a Monday a student sees the lesson in progress, its teacher, the minutes left and what comes next;
    - in the big break the student sees the next lesson; after school, "Mësimi për sot mbaroi"; at the weekend, "Mësimi rifillon të hënën", with Monday's tab open;
    - a teacher at 14:20 sees their afternoon class as next, across shifts;
    - a timetable change shows a note until the student presses "E pashë"; opening the page changes nothing;
    - a teacher opening another teacher's class gets 404; roles cannot open each other's pages.
  - Deliverables:
    - student *Orari*:
      - the class's week with subject and teacher for every lesson;
      - day tabs on phones (today first), week grid from 768 px;
      - now/next, the "timetable changed" note, printable
    - student *Lëndët*: subjects, teachers, weekly hours and days
    - teacher *Orari* (read-only), across both shifts, with now/next; teacher *Klasat* and a page per class-subject (its lessons in the week and its students)
    - dashboards: the now/next card and today's lessons (the rest of the dashboards stays in T15)
    - admin: any teacher's week (`/admin/orari/mesimdhenesi/{id}`), linked from the teacher's page
    - moved to T10: the page for one subject (`/nxenesi/lendet/{id}`), because it holds homework and marks
- ✅ **T10 · Assignments** — **done 1 Dec 2026**: `tests/assignments_test.sh` passes 160/160.
  - Verified (with `?tani=` to set the moment, development only):
    - a teacher saves homework as a draft (*Skicë*) with materials, edits it (a file taken off is deleted from disk), and publishes it; every student of the class is notified once, and it is in the activity log;
    - the form refuses a deadline that has passed or falls after the school year, another teacher's class, a bad time or number of points; a `.php` file, a script named `.pdf`, a web page named `.txt`, an empty file, one over 10 MB and a sixth file are refused by name, and nothing is stored;
    - Enter in a field saves a draft, never publishes; a published assignment stays with its class;
    - the class's students see it on *Detyrat* (*Në pritje*, *Të dorëzuara*, *Afati ka kaluar*), on its page and on the subject's page; the deadline reads "Nesër, deri në 23:59", "Sot, …", "Edhe 40 minuta", and once passed "pranohet me vonesë";
    - a student of another class, another teacher and an unknown file all get 404; a teacher who takes a class over gets its assignments; the administrator may download materials;
    - files are sent as downloads (`attachment`, `nosniff`, `no-store`), byte for byte, with an Albanian name kept in UTF-8;
    - work handed in keeps an assignment from going back to a draft or being deleted; taking it back or deleting it removes the students' notifications.
  - Deliverables:
    - the student's page for one subject (teacher, lessons in the week, homework), `/nxenesi/lendet/{id}`, linked from *Lëndët*
    - teacher *Detyrat*: list with filters (*Aktive · Skicat · Të kaluara*, per class), create / edit / save as draft / publish / take back / delete, with up to five materials; a *Detyrat* card and "Detyrë e re" on each class page
    - student *Detyrat* (grouped by where each stands) and the assignment's page
    - secure file streaming, `/skedari/detyre/{id}` (`Services/FileStorage`: allow-list, content check, random names outside the web root)
    - sample homework for the demo classes: `php database/demo/coursework.php`
- ✅ **T11 · Submissions** — **done 1 Dec 2026**: `tests/submissions_test.sh` passes 102/102.
  - Verified (with `?tani=` to set the moment, development only):
    - a student hands in text and files, and may change them (take a file off, add one, rewrite the text) until the deadline; nothing at all, a `.php` file, six files or an answer over 20 000 characters is refused and nothing is stored;
    - after the deadline a submission can no longer be changed; a classmate may still hand in when late work is accepted, warned first and marked *Me vonesë* at the moment it came in; when it is not accepted, the page says so and handing in is refused;
    - work returned for revision shows the teacher's comment and can be handed in again even after the deadline (marked late); reviewed work can no longer change;
    - the teacher's table lists every student of the class: *E dorëzuar*, *Me vonesë*, *Pa dorëzuar*, and after the deadline *Mungon*, with "2 nga 4 nxënës e kanë dorëzuar · 1 me vonesë · 2 mungojnë";
    - what a student handed in can be opened by them, by the teacher and by the administrator; a classmate, a student of another class and another teacher get 404; a teacher cannot hand in (403), a draft or another class's assignment is a 404;
    - work handed in keeps the assignment; opening the pages changes nothing; nothing is left on disk after the test.
  - Deliverables:
    - "Dorëzimi juaj" on the assignment's page: hand in, change until the deadline (*Ndrysho dorëzimin*), hand in late or again after it is returned, with the state, the time and the files
    - the teacher's table of the class on each assignment (`Submission::roster`), and what one student handed in (`/mesimdhenesi/dorezimet/{id}`, with the previous and next student)
    - `/skedari/dorezim/{id}` (`SubmissionPolicy`), files in `storage/uploads/submissions/`
    - sample submissions in `database/demo/coursework.php` (one late; Ariana Gashi's left for trying)
- 🔜 **T12 · Reviewing & feedback**
  - Deliverables:
    - teacher feedback + mark (points → suggested mark) or return for revision
    - student sees mark and feedback
    - notifications
  - Done when: **the full W3 loop works end to end** (ARCHITECTURE §8).
- ⬜ **T13 · Assessments & grade book**
  - Deliverables:
    - tests/exams/projects/oral; results-entry grid; manual marks
    - *Ditari i notave* with weighted averages and term grades
    - student *Notat* page
    - admin corrections, logged
- ⬜ **T14 · Announcements & notifications**
  - Deliverables:
    - announcement CRUD (admin: any audience; teacher: own classes), pinning, expiry
    - bell with unread count, mark as read
- ⬜ **T15 · Dashboards**
  - Deliverable: student, teacher and admin dashboards as specified in §11.7, fed by real data, with designed empty states.

## Phase 4 — Public website

- ⬜ **T16 · News management**
  - Deliverable: posts CRUD, cover upload, categories, featured, drafts/publish, safe formatter, Albanian slugs.
- ⬜ **T17 · Public pages**
  - Deliverables:
    - Ballina, Lajme (list / category / article), Rreth nesh, Programet, Stafi, Pyetje të shpeshta
    - Kontakti (form → admin inbox, honeypot, rate limit)
    - footer driven by settings
- ⬜ **T18 · Admin: school content & insight**
  - Deliverables:
    - school-information and platform-settings editor (incl. grade weights)
    - FAQ and useful links
    - contact inbox, activity log, statistics

## Phase 5 — Quality & launch

- ⬜ **T19 · UI refinement**
  - Deliverable: editorial polish, motion, empty states, and a full review of the Albanian copy against the glossary.
- ⬜ **T20 · End-to-end testing**
  - Deliverables:
    - `docs/TESTING.md` checklist per role, covering both workflows from the brief plus W4–W7
    - every item executed and the bugs fixed
- ⬜ **T21 · Security review**
  - Deliverable: an authorization sweep of every route, upload abuse tests, a header/CSP audit, an OWASP checklist, and fixes.
- ⬜ **T22 · Responsive & accessibility pass**
  - Deliverable: checks on phones and tablets, keyboard-only use, screen-reader labels, and reduced motion.
- ⬜ **T23 · Launch preparation**
  - Deliverables:
    - production config and a dedicated DB user
    - backup routine and `docs/DEPLOYMENT.md`
    - end-of-year rollover tool (W8)

---

## Later (not in v1)

Attendance (*mungesat*) · parent accounts · e-mail notifications & password reset by e-mail · class materials library · PDF report cards · messaging.
