# Gjimnazi “Kuvendi i Arbërit” — LMS Architecture

> Status: **v1 plan** · written 26 Sep 2026 · companion to [ROADMAP.md](ROADMAP.md)
> Database: [`database/schema.sql`](../database/schema.sql) (verified on MariaDB 10.4) · reference data: [`database/seed.sql`](../database/seed.sql)

---

## 1. What we are building

One codebase, one database, one design language — two faces:

1. **Public school website.** Editorial in feel: Ballina, Rreth nesh, Lajme, Programet, Stafi, Pyetje të shpeshta and Kontakti. It naturally leads into the portal. Since T24 the staff and the principal's name are shown only to signed-in readers.
2. **LMS portal.** Three role-specific workspaces (Nxënës, Mësimdhënës, Administrator) that share components but show each role only what it needs.

**Guiding principles**

- **Functional before decorative.** Every screen we build performs its action against MySQL end to end. No mock pages.
- **School data lives in the database.** Nothing school-specific is hard-coded in PHP: names, contact details, subjects, bell times and texts are all in the DB.
- **Security is centralised.** Access checks, CSRF protection and escaping happen in one place by default, so no page has to remember to add them.
- **Plain, readable PHP.** No framework: a small core of ~10 classes that any PHP developer can read in an afternoon. The Composer dependencies are Anthropic's official PHP SDK and Guzzle, for the assistant (T25, T27); without `vendor/` the portal still runs and the assistant is off.
- **One language.** All UI copy is in Albanian and follows a single glossary (§12).

---

## 2. Environment & stack

| Layer | Choice | Notes |
|---|---|---|
| Server | Apache 2.4 (XAMPP at `C:\xampp_ick`) | `mod_rewrite` + `mod_headers` loaded, `AllowOverride All` → clean URLs via `.htaccess` |
| Language | PHP 8.2.12 | `pdo_mysql`, `mbstring`, `fileinfo`, `openssl` available; `gd`/`intl` **off**, so we don't depend on them (Albanian date formatting is our own helper) |
| Database | MariaDB 10.4.32 (MySQL-8 compatible schema) | DB `kuvendi_lms`, utf8mb4 / `utf8mb4_unicode_ci`, InnoDB |
| DB access | PDO only | `ERRMODE_EXCEPTION`, `EMULATE_PREPARES=false`, `FETCH_ASSOC`, prepared statements everywhere |
| Front end | Server-rendered PHP views + hand-written CSS + small vanilla JS modules | No CSS framework: the design system is ours (§11) |
| Time zone | `Europe/Belgrade` (Kosovo) | PHP sets it; the PDO connection sets MySQL `time_zone` to the same offset so `NOW()` and PHP agree |
| URL | `http://localhost/lms-system/` in dev | Base path comes from config, so the app also works at a domain root in production |
| AI | `openai/gpt-oss-120b` through Groq's OpenAI-compatible API (Guzzle), or Claude (`claude-opus-5-5`) through `anthropic-ai/sdk` | the assistant only (§9.7); the key in the environment (`GROQ_API_KEY` / `ANTHROPIC_API_KEY`) or `config.local.php` |
| Hosting (T26) | Render (Docker: PHP 8.2 + Apache) and Aiven for MySQL, both free | `Dockerfile`, `render.yaml`; the configuration from the environment, which wins over `config.local.php`; TLS to the database (`db.ssl_ca`); HTTPS and the visitor's address from the proxy's headers (`app.trusted_proxy`); logs to the container's output. See DEPLOYMENT.md |

**Why no framework?** You asked for PHP + MySQL + PDO, and a maintainer should be able to follow a request from URL to SQL without learning Laravel first. The tiny core (router, request, view, DB, session, CSRF, auth, validator, upload) is ordinary code in `app/Core/`.

---

## 3. Project structure

```
lms-system/
├── .htaccess                  # sends every request into public/; denies app/, config/, database/, storage/, docs/
├── public/                    # ← the ONLY web-reachable directory
│   ├── index.php              # front controller (every page goes through here)
│   ├── .htaccess              # real files are served; everything else → index.php
│   ├── assets/
│   │   ├── css/               # tokens.css, base.css, components/*.css, public.css, portal.css
│   │   ├── js/                # app.js + small modules (nav, tabs, confirm, file-input, reveal)
│   │   ├── img/               # logo mark (SVG), school photography
│   │   └── fonts/             # self-hosted web fonts (no third-party requests)
│   └── uploads/               # PUBLIC uploads only: post covers, staff photos, avatars
├── app/
│   ├── bootstrap.php          # autoloader, config, error handling, session, headers
│   ├── routes.php             # every route in one file, grouped by role
│   ├── Core/                  # Router, Request, Response, View, Database, Session, Csrf,
│   │                          # Auth, Validator, Upload, Flash, Logger
│   ├── Middleware/            # Authenticate, RequireRole, VerifyCsrf, GuestOnly
│   ├── Controllers/
│   │   ├── Site/              # public website pages
│   │   ├── Auth/              # login, logout, password change (no sign-up)
│   │   ├── Student/
│   │   ├── Teacher/
│   │   └── Admin/
│   ├── Models/                # ALL SQL lives here (one class per aggregate: User, SchoolClass, Assignment …)
│   ├── Services/              # logic spanning models: GradeCalculator, ScheduleService,
│   │                          # NotificationService, FileStorage, PostFormatter, Slugger
│   ├── Policies/              # ownership checks: can this teacher open this class-subject? …
│   ├── Support/               # helpers.php (e(), url(), asset(), sq_date() …), Labels.php (Albanian enums)
│   └── Views/
│       ├── layouts/           # site.php, auth.php, portal.php
│       ├── partials/          # header, footer, sidebar, flash, pagination, empty-state, icons
│       ├── site/  auth/  student/  teacher/  admin/  errors/
├── config/
│   ├── config.php             # defaults, reads config.local.php
│   └── config.local.example.php   # copy → config.local.php (DB credentials, base URL, env) — never committed
├── database/
│   ├── schema.sql             # tables (this plan)
│   ├── seed.sql               # reference data
│   ├── demo/                  # the school's real data (staff, timetable, duty) and demo data for testing
│   └── migrations/            # numbered changes after launch
├── storage/                   # PRIVATE, never web-reachable
│   ├── uploads/assignments/   # teacher materials
│   ├── uploads/submissions/   # student work
│   └── logs/
├── tests/                     # router, database-constraint and HTTP end-to-end tests (see tests/README.md)
└── docs/                      # ARCHITECTURE.md, ROADMAP.md, later TESTING.md, DEPLOYMENT.md
```

**Rules that keep it maintainable**

- One route maps to one controller method. Controllers stay thin: validate the input, call models/services, render a view.
- **SQL only in `Models/`.** Views never query and never echo raw data: everything goes through `e()`.
- CSS is split by responsibility (tokens → base → components → page-level). No inline styles, which also keeps the Content-Security-Policy strict.
- Albanian enum labels (statuses, days, grade words) come from `Support/Labels.php`, so "E dorëzuar" is spelled the same everywhere.

---

## 4. Request lifecycle

```
Browser ─► /.htaccess ─► public/index.php ─► app/bootstrap.php
                                               │ config, autoload, error handler,
                                               │ secure session, security headers
                                               ▼
                                            Router  (method + path → route)
                                               │
                           middleware chain per route group
          [VerifyCsrf on POST] → [Authenticate] → [RequireRole:teacher] → …
                                               │
                                               ▼
                         Controller ─► Policy (owns this ID?) ─► Model / Service ─► PDO
                                               │
                                               ▼
                         View (layout + partials, escaped output) ─► Response
```

Errors never leak stack traces in production: they are logged to `storage/logs/` and shown as friendly Albanian pages (403, 404, 419 "session expired", 500).

---

## 5. Roles & permissions

### 5.1 Role model

Every account has exactly one role: `student`, `teacher` or `admin` (`users.role`).

- **Every account is created by the school.** There is **no public sign-up**: the website only offers *Hyr*. See §6.1.
- **Account status:** `active` · `inactive` (deactivated: can't log in, but all history is kept).

### 5.2 Two layers of authorization (why changing the URL doesn't work)

1. **Route guard (role).** Every route under `/nxenesi/*` requires `student`, `/mesimdhenesi/*` requires `teacher` and `/admin/*` requires `admin`. The guard is attached to the route *group* in `routes.php`, so a new page cannot forget it. A student who types `/admin/...` gets **403**.
2. **Ownership (object level).** Each ID in a URL is checked against the logged-in user by a policy:
   - a **teacher** may open a class-subject only if `class_subjects.teacher_id = me`. The same applies to its assignments, assessments, submissions and grades.
   - a **student** may open an assignment only if it belongs to a class-subject of **their** class this year. They can see only **their own** submission, grades and files.
   - Failure returns **404**, not 403, so the system doesn't reveal that the object exists.
3. **Files** are never linked directly. `/skedari/{lloji}/{id}` streams a file only after the same ownership check.

The user is re-loaded from the database on every request. Deactivating an account or changing its role therefore takes effect immediately, not at the next login.

### 5.3 Permission matrix

| Capability | Nxënës | Mësimdhënës | Admin |
|---|:-:|:-:|:-:|
| View own dashboard, profile; change own password | ✅ | ✅ | ✅ |
| View own class timetable | ✅ | — | — |
| View own teaching timetable | — | ✅ (read-only) | — |
| Edit timetable & bell schedule | — | — | ✅ all |
| View class subjects & teachers | own class | classes they teach | all |
| See student lists | — | classes they teach | all |
| Create / edit / publish assignments | — | own class-subjects | sees all, read-only (oversight) |
| Submit / resubmit homework | own, while allowed | — | — |
| View submissions | own | for own assignments | all |
| Review: feedback, grade, return for revision | — | own assignments | corrects the mark |
| Create assessments (tests, exams…) & enter results | — | own class-subjects | corrects the marks |
| Enter manual marks, set term grades | — | own class-subjects | corrects any, with a reason (logged) |
| View grades & averages | own | own class-subjects | all |
| Announcements | read (for their audience) | read (for their audience); write to classes they teach or lead, change or delete their own | write for anyone; change or delete any (logged) |
| Public posts / news | read (public site) | read | ✅ create / edit / delete |
| Manage users, roles, status, passwords | — | — | ✅ |
| Manage years, terms, subjects, rooms, classes, enrollments | — | — | ✅ |
| School information, FAQ, links, settings | — | — | ✅ |
| Contact inbox, activity log, statistics | — | — | ✅ |

---

## 6. Authentication & sessions

### 6.1 Account creation (no self sign-up)

The school issues every account; the public site has **Hyr** only.

- **Students** are created by the admin one at a time and enrolled in their class for the current year. There is no spreadsheet import: the school decided against it.
- **Teachers and admins** are created one at a time by an admin.
- **Credentials.** For every new account the system generates:
  - a **username** from the name, lowercase and without diacritics (*Arta Gashi* → `arta.gashi`, then `arta.gashi2` on a clash). Students don't need an e-mail address to use the platform.
  - a readable **temporary password** (e.g. `lule-7-mali-42`), with `must_change_password = 1`.
- **Handing credentials over.** The admin issues **login slips** (*fletë hyrjeje*) in three ways:
  - for one person, e.g. right after creating them;
  - for a whole class, covering only the students who have not signed in yet;
  - for every teacher who has no credentials yet.

  The result is a **printable A4 page** (8 slips per page, with cut lines). Passwords are stored only as hashes. The plain temporary passwords are kept in the admin's own session for at most 30 minutes so the page can be printed, then they are gone. Reprinting means issuing new slips, which also makes the old ones invalid.
- **First login.** The student must choose their own password before they can continue.
- **Delivery by e-mail** is possible later, once the school provides an SMTP account.
- **People without credentials.** A person can be recorded before they get a login: `users.password_hash` is `NULL`, and such a row can never sign in. The school's 80 teachers start this way. Issuing a login slip (T05) sets a temporary password.

### 6.2 Login & passwords

- **Login.** The user signs in with their **username or e-mail** and password. On failure they always see the same message, *"Emri i përdoruesit ose fjalëkalimi është i pasaktë."*, so the form doesn't reveal which accounts exist.
- **Hashing.** Passwords are stored with `password_hash()` (`PASSWORD_DEFAULT`) and checked with `password_verify()`. `password_needs_rehash()` upgrades old hashes transparently.
- **Password rules.** At least 8 characters, not equal to the username or e-mail, different from the temporary password, and the confirmation must match.
- **Brute-force protection** (`login_attempts`, `Services/Authenticator`):
  - 5 failures for one account within 15 minutes lock that account until the window passes. The lock message says when to try again, and a successful sign-in resets the count.
  - The per-IP limit is deliberately high, **100 failures in 15 minutes**: a whole class signs in through the school's single Wi-Fi address, and a few typos from thirty students must never lock everyone out.
  - Unknown accounts are rejected as slowly as wrong passwords (a dummy hash is checked), so timing does not reveal which usernames exist.
- **Forgotten password.** The admin issues a new temporary password (a new slip). E-mail-based reset is a later option, once the school has SMTP.
- **Inactive accounts** cannot log in; they see an explanatory message.

### 6.3 Sessions

- Custom session name, `use_strict_mode=1`, `use_only_cookies=1`, and cookie flags `HttpOnly`, `SameSite=Lax`, and `Secure` when served over HTTPS.
- `session_regenerate_id(true)` runs on login, on logout and on any privilege change.
- Idle timeout is 60 minutes, which matters on shared school computers; the absolute session lifetime is 12 hours.
- Logout is a **POST** request with a CSRF token, and the session plus its cookie are destroyed.

### 6.4 CSRF

Each session has a token (`random_bytes(32)`). Every form carries it as a hidden `_token` field. The router rejects any POST whose token doesn't match (`hash_equals`), and shows a friendly "session expired" page: "Sesioni ka skaduar…". Internally this is status 419, but it is sent as **403**, because Apache turns non-standard codes into 500. A POST larger than `post_max_size` gets a clear 413 page instead of a misleading "session expired". Nothing changes state on GET.

---

## 7. Database design

36 tables, verified by importing into MariaDB and running 29 negative tests (§7.4, `tests/database_test.sh`).

### 7.1 Core relationships

```mermaid
erDiagram
    users ||--o| student_profiles : ""
    users ||--o| teacher_profiles : ""
    academic_years ||--|{ terms : "divided into"
    academic_years ||--|{ classes : "has"
    grade_levels ||--o{ classes : "grade of"
    grade_levels ||--o{ grade_subjects : "curriculum"
    subjects ||--o{ grade_subjects : "studied in"
    users ||--o{ teacher_subjects : "teaches"
    subjects ||--o{ teacher_subjects : "taught by"
    users ||--o{ enrollments : "student"
    classes ||--o{ enrollments : "contains"
    classes ||--o{ class_subjects : "studies"
    subjects ||--o{ class_subjects : "taught as"
    users |o--o{ class_subjects : "teaches"
    class_subjects ||--o{ schedule_entries : "timetable"
    classes ||--o{ schedule_sheet_cells : "timetable in numbers"
    rooms |o--o{ schedule_entries : "held in"
    class_subjects ||--o{ assignments : "homework"
    assignments ||--o{ assignment_files : "materials"
    assignments ||--o{ submissions : "receives"
    submissions ||--o{ submission_files : "files"
    class_subjects ||--o{ assessments : "tests"
    class_subjects ||--o{ grades : "marks"
    assignments |o--o{ grades : "source"
    assessments |o--o{ grades : "source"
    grade_types ||--o{ grades : "category"
    terms ||--o{ grades : "in"
    class_subjects ||--o{ term_grades : "term result"
```

### 7.2 Table catalogue

| Area | Tables |
|---|---|
| Configuration | `settings` |
| People | `users`, `student_profiles`, `teacher_profiles` |
| Calendar | `academic_years`, `terms` |
| Structure | `grade_levels`, `subjects`, `grade_subjects` (curriculum), `teacher_subjects`, `rooms`, `lesson_periods`, `classes`, `enrollments`, `class_subjects`, `schedule_entries`, `schedule_sheet_cells` (the timetable in numbers) |
| Daily duty | `duty_posts`, `duty_assignments` |
| Coursework | `grade_types`, `assignments`, `assignment_files`, `submissions`, `submission_files`, `assessments`, `grades`, `term_grades` |
| Communication | `post_categories`, `posts`, `announcements`, `notifications` |
| Public content | `contact_messages`, `faqs`, `useful_links` |
| Audit & security | `activity_log`, `login_attempts` |

### 7.3 Key design decisions

1. **`class_subjects` is the hub.** "Matematikë in X-13, taught by Prof. Krasniqi" is one row. Assignments, tests, marks and timetable slots all point at it. If the teacher changes mid-year, the new teacher inherits the full history of that class-subject.
2. **`enrollments` per academic year**, not a `class_id` on the student. This keeps last year's class and grades intact. The end-of-year promotion (X-13 → XI-13) becomes a simple insert for the new year.
3. **Homework ≠ tests.** `assignments` are handed in through the platform (with files); `assessments` are tests, exams and oral answers that happen in class and whose results the teacher types in. Both feed the **single `grades` table**, along with manual marks.
4. **Every mark is 1–5** (the Kosovo scale), enforced by a CHECK constraint. Optional raw `points` are stored when a test has a points scale. The admin-editable `grade_thresholds` (default 50/65/80/90 %) *suggest* a mark from the points, and the teacher can always override.
5. **Averages are computed, the term grade is decided.** The subject average per term is the weighted mean of marks (`Σ grade×weight / Σ weight`, weights from `grade_types`, all 1.00 by default). The teacher then records the **term grade** (`term_grades`) informed by that average, as Kosovo practice requires. Nothing is silently auto-finalised.
6. **Grading is separate from submitting.** A submission's `status` (submitted / returned / reviewed) tracks the conversation; the mark lives in `grades`. This lets a teacher grade a student who never submitted, or give feedback without a mark.
7. **Composite foreign keys keep denormalised columns honest.** For example, a timetable slot's `class_id` must match its class-subject's class, and a mark for assignment #7 must be filed under assignment #7's class-subject.
8. **The timetable uses `period_number` + the class's `shift`**, not a period ID, so the bell schedule can change without breaking the timetable. Teacher and room clashes are checked in `ScheduleService` using **real clock times**, because two classes in different shifts can share a period number at different times.
9. **Deletion policy.** Academic records use `RESTRICT`: a student with marks can't be deleted, only **deactivated**. Purely dependent data (files, profile, notifications) uses `CASCADE`. Removing a teacher sets their class-subjects to "unassigned" (`SET NULL`) and keeps the history.
10. **Files are outside the web root.** Assignment materials and submissions are stored in `storage/` under random names and streamed by PHP after a policy check. Only public images (post covers, staff photos) live in `public/uploads/`.
11. **School information is a key/value `settings` table**, so the admin can edit the name, contact details, about texts and platform switches without a developer.
12. **Grade → curriculum → class → subject + teacher.** How the school actually works: students stay in their class's room and teachers come to them.
    - Grades are rows in `grade_levels` (X, XI, XII; a grade the school adds needs no code change). The Roman numeral is computed.
    - `grade_subjects` is the curriculum (*plani mësimor*): the subjects each grade studies and how many lessons a week.
    - A new class automatically gets one `class_subjects` row per subject of its grade.
    - A subject added to a grade's curriculum is added to every class of that grade. A subject taken out leaves a class only if nothing depends on it yet (no teacher, timetable or marks).
13. **Weekly hours are inherited.** `class_subjects.weekly_hours` is NULL when the class follows the curriculum. A number there is a class-specific exception. Changing the curriculum therefore updates every class that follows it.
14. **Teachers' subjects, numbers and norm.** `teacher_subjects` records what each teacher teaches. Those teachers are offered first when a subject is assigned in a class, but the list does not restrict the choice. `teacher_profiles.timetable_number` is the teacher's number on the school's printed timetable, where cells show "25" instead of a name. It is unique, and optional. `teacher_profiles.weekly_norm` is the lessons a week a teacher is employed for: 20 for a full norm. The admin sees each teacher's load against it, and a teacher above it is flagged, not refused.
15. **One class per room and shift.** A class's own room (`classes.home_room_id`) can be shared by a morning and an afternoon class, never by two classes in the same shift (checked when saving a class).
16. **Daily duty is its own small model.** `duty_posts` are the places teachers keep watch (the hall, each floor) with how many teachers each needs. `duty_assignments` puts one teacher in one place per year, shift and day.
    - The database refuses two teachers in one place and a teacher twice on the same day in the same shift. The same teacher may keep watch in the other shift.
    - A post that still has teachers cannot be deleted. Making a post smaller takes the teachers in the removed places off.
17. **The timetable in numbers is kept apart from the timetable.** The school plans its timetable on paper, with a teacher's number in each cell and no subject. `schedule_sheet_cells` keeps that sheet exactly as typed (class, day, period, number).
    - So it can be entered and checked before the system knows who teaches what.
    - `ScheduleSheetService` reads a number in a class as the subject of that class the teacher teaches (the subject the class has given them, else one of their own subjects, never one another teacher of the class has). A class whose numbers can all be read that way can be applied.
    - Applying replaces the class's `schedule_entries` and sets its subjects' teachers. Students and teachers only ever see `schedule_entries`.
18. **Electives take the place of a curriculum subject.** *Mësim zgjedhor* is a slot in the curriculum (2 lessons a week). Each class fills it with an elective such as *Orientim në karrierë*, which students see by its own name.
    - `subjects.fills_subject_id` marks a subject as an elective and names the subject it stands in for. An elective has no curriculum rows of its own; a class that takes it gets the curriculum hours of that subject.
    - A class switches its row in place (`class_subjects.subject_id`), so the row's teacher, lessons and marks stay with it. The curriculum then no longer adds *Mësim zgjedhor* to that class.

### 7.4 Verified behaviour

Each of these statements is run against a throwaway copy of the schema by `tests/database_test.sh`. MariaDB rejects every one:

- a timetable slot whose class doesn't match its subject assignment
- two lessons for the same class in the same slot
- a mark of 6
- a mark with two sources at once
- a mark for an assignment filed under another class-subject
- a duplicate mark for the same student and assignment
- a student in two classes in the same year
- an enrollment with the wrong school year
- deleting a student who has marks
- deleting an assignment that has marks
- deleting a subject still taught in a class
- deleting a class that still has students
- a duplicate e-mail differing only in case
- a duplicate username, an account status that does not exist
- a class in a grade the school does not have; deleting a grade that still has classes
- curriculum or class hours outside 1–12; a curriculum row for a grade that does not exist
- two teachers with the same timetable number
- a class-subject with 13 lessons a week; a teaching norm of 0
- two teachers in the same duty place; a teacher on duty twice on the same day and shift; deleting a duty post still in use; a duty post with no places
- two numbers in the same slot of the timetable in numbers; the number 0 there
- an elective in place of a subject that does not exist

Removing a teacher correctly un-assigned them and kept all marks. A subject that is only in the curriculum can be deleted (its curriculum rows go with it).

---

## 8. Core workflows

**W1 — Admin sets up the school year**
1. Create the year and its terms (*Vitet shkollore*), rooms (*Sallat*) and teacher accounts. For each teacher, tick the subjects they teach and, optionally, their number on the printed timetable.
2. Check the curriculum (*Plani mësimor*): subjects per grade and weekly hours.
3. Create the classes (grade, section, shift, stream, homeroom teacher, own room). Each one gets its grade's subjects automatically.
4. Inside each class, pick the teacher for every subject (`class_subjects`). The subject's own teachers are listed first.
5. Build the timetable in the grid builder (conflict-checked).

**W2 — Student onboarding**
1. The admin adds the students of a class. Accounts are created active and enrolled in the class, each with a generated username.
2. The admin opens *Nxënësit* filtered by that class, issues the login slips for everyone who has not signed in yet, and prints them. The homeroom teacher hands them out.
3. The student opens *Hyr*, signs in with the slip, and is asked to choose their own password.
4. They land on *Paneli* and immediately see today's lessons, their subjects and teachers.

**W3 — Homework loop (the one you described)**
1. The teacher creates an assignment (draft) with a title, description, instructions, deadline and files, then publishes it. Every student in the class gets a notification.
2. The student opens it and submits text and/or files. Status becomes **E dorëzuar**, or **Me vonesë** if late and late submissions are allowed.
3. The teacher opens the assignment and sees **all students in one table**: submitted / late / missing.
4. The teacher opens a submission and either:
   - gives **feedback + a mark** (points → suggested mark), which sets the status to **E vlerësuar**, or
   - **returns it for revision**, which sets **Kthyer për përmirësim**; the student can then resubmit.
5. The student is notified and sees the mark and the feedback. The mark also appears in *Notat* and in the subject average.

**W4 — Test**
1. The teacher schedules an assessment (type, date, optional points). It appears among the coming ones on the students' *Vlerësimet* and on their dashboard.
2. From the day of the test, the teacher enters every result in one grid.
3. Students are notified, and see the mark on *Vlerësimet* and *Notat*.

**W5 — Closing a term.** The teacher opens the grade book (*Ditari i notave*) and sees the weighted average per student, then sets the term grades. Students see them on *Notat*, along with their overall average.

**W6 — News.**
1. The admin writes a post (category, cover, featured flag) and saves it as a draft.
2. On publishing, it appears on the home page and on *Lajme*; featured posts lead the "Në fokus" slot.

**W7 — Announcements.** Admins post to everyone, students, teachers or one class; teachers post to classes they teach. Announcements appear on the relevant dashboards until they expire. Pinned ones stay on top.

**W8 — End of year** (built in T23, `Services/YearRollover`).
1. The administrator adds the next year (*Vitet shkollore*) and opens its *Kalo klasat*: a plan of what will happen, before anything does.
2. Every class below the highest grade becomes the same section of the next grade in the new year (X-3 → XI-3): in that grade's shift, with its stream and its homeroom teacher, the next grade's subjects from the curriculum (a subject the class keeps keeps its teacher), and its active students. The highest grade finishes school; their accounts can be closed at the same time. It is done once, and logged.
3. The new tenth grades, the rooms, the timetable and the electives are set for the new year; a student who repeats a grade is moved from their account.
4. When the new year is made current, the old one stays as it was: teachers manage only the current year's records (the policies check the year), and the administrator neither corrects its marks nor edits its classes (404). The current and later years stay open, so the next year can be prepared before it starts.

---

## 9. Feature specifications

### 9.1 Timetable (Orari)

**Student view** (`/nxenesi/orari`, built in T09):
- Desktop: a week grid with days as columns and periods as rows, times shown. Every lesson has its subject and teacher.
- Phone: day tabs with today pre-selected (Monday at the weekend), e.g. *E premte* → Ora · Lënda · Mësimdhënësi.
- The class stays in its own room, so a room is shown only for lessons held elsewhere.
- The current lesson is highlighted, and there is a "Tani / Në vazhdim" (now / next) card. The same card and today's lessons are on the dashboard.
- When the timetable changes, a note says so until the student presses *E pashë*. Nothing changes on GET.
- *Lëndët* lists the subjects with their teacher, weekly hours and days.

**Teacher view** (`/mesimdhenesi/orari`): their week across all classes and both shifts, **read-only**. The timetable belongs to the administration. Lessons show the class ("XII-1") with the subject, and there is the same now/next card. *Klasat* lists what they teach, with one page per class-subject (its lessons and students), protected by `ClassSubjectPolicy` (someone else's → 404).

**Checking a moment in development.** On a development machine, `?tani=2026-09-28T09:10` makes the timetable pages and dashboards behave as if it were that moment (`Support/Clock`). Production ignores it.

**Admin view** (built in T08):
- **The whole-school sheet** (`/admin/orari`), one per shift. It is laid out like the timetable printed for the notice board:
  - classes down the side, grouped by grade;
  - the five days × lesson periods across, with a heavier line between days;
  - homeroom teachers on the right.

  Cells show the subject's short name, or, as on the paper, the teacher's timetable number (initials until numbers are entered), with a legend. It prints on one A4 landscape page per shift, and lists clashes and classes whose week is incomplete.
- A **grid builder per class**: a subject for every day × period of the class's shift.
  - A room is chosen only for lessons held outside the class's own room.
  - Teachers busy in another class at that time ("ka orë në XI-4") and rooms taken ("e zënë nga XII-1") are marked in the lists.
  - Saving is refused with the reason named in each cell.
- A bell-schedule editor for **both shifts** (24-hour times). A period still used by the timetable cannot be removed.
- **Clashes** are judged by clock time, not period number. A teacher or a room can be in one place at a time. One lesson per class and slot is enforced by the database.
- Planned-vs-scheduled weekly hours on the editor, the class list and the sheet.
- When a class's timetable changes, its students get a notification (once, until they have read it).

**Daily duty** (*Kujdestaria e ditës*, built in T08b). In each shift, teachers keep watch in the hall and on each floor, a different group each day, as printed at the bottom of the school's timetable.
- The admin fills the roster per shift (`/admin/kujdestaria`): day × post × place.
  - Teachers who have lessons that day in that shift are listed first.
  - A teacher can be in one place per day and shift; the reason is named in the cell when saving is refused.
- The posts and how many teachers each needs are edited on the same page.
- The roster appears under the whole-school sheet and prints with it.
- Teachers see their duty days on *Orari*, and "Sot keni kujdestarinë e ditës: Kati i parë." on the dashboard that day.

**The timetable in numbers** (*Orari me numra*, `/admin/orari/numrat`, built in T08c). The school's timetable is planned and printed with the teacher's number in every cell. The admin keeps it here exactly like that, per shift.
- A grid laid out like the paper: classes down the side, days × lessons across. It is typed like a spreadsheet: arrow keys, and Enter for the class below.
- What the numbers say:
  - **problems** that stop a class: a number that is nobody's, a teacher in two classes at once, a clash with the other shift;
  - **things to check**: hours that differ from the plan, a teacher with two subjects in one class, a homeroom teacher without lessons in their class, lessons above the norm;
  - every teacher of the sheet with their lessons, classes and subjects (or "Pa lëndë", with a link to tick them);
  - every class's state: *Gati*, *Në orar*, *Pret lëndët*, *Ka probleme*.
- **Applying.** A number becomes a subject once the system knows what the teacher teaches (*Lëndët që jep* on their page). The one exception is a subject the admin has given that teacher in the class, which comes first.
  - A class is ready when every number in it is a subject.
  - Applying makes the sheet the timetable of the ready classes: their subjects get the sheet's teachers and their students are notified.
  - A teacher with two subjects in a class gets both, and the note under *Për t’u kontrolluar* says which lessons went where:
    - each smaller subject takes the last day of the week on which the teacher has exactly that many lessons with the class, or else the teacher's last lessons of the week; the main subject takes the rest (26 in XII-1 and XII-2: Orientim në karrierë on Thursday, as the school said);
    - if the class's timetable already splits them another way (a correction made in the class editor), that is kept.

**Shifts.** Each class belongs to one shift, and lesson times come from that shift's bell schedule. If classes switch shifts during the year (e.g. per semester), the admin only changes the class's shift: the timetable keeps its periods and the times follow automatically.

### 9.2 Assignments & submissions

- **Fields:** title, description, optional instructions, subject + class (a class-subject), deadline, category (homework / project), optional points, accept-late flag, attachments (*Materialet*).
- **Who** (built in T10, `AssignmentPolicy`): the teacher who teaches the class-subject now manages its assignments, so a teacher who takes a class over inherits them. The class's students see an assignment once it is published. The admin may open any of them (oversight). Anyone else gets 404.
- **Drafts and publishing:**
  - A new assignment is saved as a *Skicë* (draft, invisible to students) or published at once. Enter in a text field saves a draft; it never publishes by accident.
  - Publishing notifies every student of the class once (`assignment.published`, linking to `/nxenesi/detyrat/{id}`) and is logged.
  - A published assignment stays with its class; everything else can still be edited.
  - While nothing has been handed in or marked, it can go back to a draft (*Kthe në skicë*) or be deleted; both also remove the students' notifications about it. Once there is work or a mark, it is kept.
  - The teacher's list shows *Skicë*, *E publikuar* or *Afati kaloi*, with filters per state and per class.
- **Deadline:** a date and a 24-hour time (23:59 unless changed). A new or changed deadline, and the deadline of a draft being published, must still be ahead and within the school year. Lists say how long is left: "Edhe 40 minuta", "Sot, deri në 23:59", "Nesër, deri në 23:59", "Edhe 3 ditë".
- **Text:** the description and instructions are plain text. `Support/PlainText` escapes everything and reads only paragraphs (a blank line), line breaks and http(s) links (opened in a new tab).
- **Uploads** (`Services/FileStorage`):
  - Allowed extensions: pdf, doc(x), ppt(x), xls(x), odt, txt, jpg/jpeg, png, zip.
  - The content is checked with `finfo` against the extension. Office files may also be reported as their ZIP or OLE container. A .txt file may be any plain text, but not HTML or a script.
  - Default limit is 10 MB per file (`upload_max_mb`), max 5 files per assignment (and per submission).
  - Each refused file is named in the message. When a form has errors nothing is stored, and the teacher is asked to choose the files again.
  - Files are stored in `storage/uploads/{assignments|submissions}/` under a random 32-character name without extension, so they never execute.
  - They are served only by `/skedari/{lloji}/{id}` after the page's own policy check, as a download (`Content-Disposition: attachment`, `nosniff`, `no-store`). The original name is kept in UTF-8, with a plain ASCII fallback (ë → e).
- **Handing in** (built in T11, `Services/Submissions`): on the assignment's page (*Dorëzimi juaj*), text and/or up to five files, under the same file rules.
  - The first time, while the deadline is ahead, or later when late work is accepted (the student is warned first, and it is marked *Me vonesë*).
  - Changing it (*Ndrysho dorëzimin*): until the deadline, while it is not reviewed. A file can be taken off, others added, the text rewritten; there is still one submission.
  - After it is returned: at any time, with the teacher's comment shown. After it is reviewed: never.
  - One statement creates or updates the row (`INSERT … ON DUPLICATE KEY UPDATE`), so a double click cannot make two. The moment comes from `Support/Clock`, like the deadline check.
- **Reviewing** (built in T12, `Services/Reviews`, on `/mesimdhenesi/dorezimet/{id}`): the teacher either marks the work or sends it back.
  - *Vlerëso*: a mark 1–5 and an optional comment (*Komenti i mësimdhënësit*, up to 5 000 characters). When the assignment has points, the points suggest the mark through `grade_thresholds` (50/65/80/90 % for a 2/3/4/5), live in the form and again on the server when no mark is picked; the mark the teacher picks always wins.
  - The mark goes into `grades`: one per student and assignment, as the assignment's category, under the term that contains its deadline (`Term::forDate`). Changing it later keeps the first date and records who changed it. The work becomes *E vlerësuar* and can no longer change.
  - *Kthe për përmirësim*: a comment is required; the work becomes *Kthyer për përmirësim* and can be handed in again at any time. Any mark already given stays until the teacher marks it again.
  - The student is notified either way (`submission.reviewed` with the mark, `submission.returned`). While a notification of the same kind is unread, it is brought up to date instead of repeated.
  - The student sees the mark large with its word, the points, and the comment; their lists show the mark beside the assignment, and the teacher's table shows each student's mark.
- **The teacher's table** (on the assignment's page): every student of the class, plus anyone who handed in and has since left it, by surname: *Pa dorëzuar* (deadline ahead), *E dorëzuar*, *Me vonesë*, *Kthyer për përmirësim*, *E vlerësuar*, and after the deadline *Mungon*. A summary ("2 nga 4 nxënës e kanë dorëzuar · 1 me vonesë · 2 mungojnë") and a link to each student's work (`/mesimdhenesi/dorezimet/{id}`, with the previous and next student).
- **Student-facing statuses:**
  - *E re* — not opened or not submitted yet
  - *E dorëzuar* — submitted
  - *Me vonesë* — submitted late
  - *Kthyer për përmirësim* — returned for revision
  - *E vlerësuar* — reviewed
  - *Afati ka kaluar* — deadline passed without a submission
- **Resubmission:** allowed until the deadline while the submission is not yet reviewed, and at any time after it is returned.

### 9.3 Grades (Notat)

- **Scale:** 5 *Shkëlqyeshëm* · 4 *Shumë mirë* · 3 *Mirë* · 2 *Mjaftueshëm* · 1 *Pamjaftueshëm*.
- **Where marks come from** (all in `grades`, each in the term its day falls in, `Term::forDate`):
  - homework, when the teacher reviews it (T12): the term of the deadline;
  - assessments (*Vlerësimet*: tests, exams, projects, oral answers …), scheduled with a day and an optional points scale. Results are entered from that day on, the whole class in one grid; points suggest the mark and a chosen mark wins. Moving an assessment moves its marks (day, category, term). With results it cannot move into the future, lose its points or go below a result's points, and it cannot be deleted;
  - marks the teacher enters by hand in the grade book (an oral answer, work in class …), on a day of the school year that has come. Only these are changed or deleted on their own page; the others are changed where they were given.
- **Student *Notat* page:** per term and subject, the marks as chips (hover or tap shows what each was for; a chip opens it on the subject's page), the weighted average (shown with a decimal comma, e.g. **4,25**), the term grade once set, and the overall average: the mean of the term grades decided so far, or, while there are none, of the subjects' averages. The subject's page lists its marks with points and the teacher's comment.
- **Teacher grade book (*Ditari i notave*):** per term, each student's marks as chips, the weighted average and the mark it points to (*Sipas mesatares: 4*), and the term grade the teacher decides; choosing "—" takes a decided one back. Each save that changes something writes one `term_grades.updated` line in the activity log. Below it, a mark entered by hand; each student's own page shows their marks in every term and their homework.
- **Admin corrections (`/admin/notat`):** marks and term grades of the year, found by class, subject, term and name. A correction needs a reason (up to 150 characters). It records the administrator in `updated_by` / `decided_by`, writes `grade.corrected` / `term_grade.corrected` to the activity log with the old and the new mark and the reason (shown as the mark's history), and notifies the student.

### 9.4 Public posts

Built in T16 (`/admin/lajmet`, `Services/Posts`); the public pages that show them come in T17.

- **Body format:** a small, safe markup covering paragraphs, `## headings` (`###` smaller), **bold**, *italic*, lists (`-` and `1.`), quotes (`>`) and links (`[text](https://…)`, or a bare `https://…`). It is rendered by our own `PostFormatter`, which escapes everything first, so **no raw HTML is ever stored or echoed**: the text is kept exactly as typed and anything else in it (`<script>` included) is shown as text. Links are only ever http(s) and open in a new tab. The form folds a short guide to the markup under the text (*Si shkruhet teksti*).
- **Cover image:** jpg / png / webp up to 5 MB and at least 400 × 200 pixels, validated with `getimagesize()` and `finfo` against the extension (SVG never), stored in `public/uploads/posts/` under a random name (`Services/CoverImages`). Replacing or removing it, or deleting the post, deletes the file. An optional caption is shown under it.
- **Slugs** are made from the title with Albanian transliteration (ë→e, ç→c), e.g. `/lajme/dy-nxenes-fitojne-hackathonin-kombetar` (`Services/Slugger`, `-2` when taken). A draft's address follows its title; from its first publishing it is fixed, so links keep working.
- **Drafts and publishing:** a post is saved as a *Skicë* or published at once (Enter in a field only saves). The preview shows it as it will read. Taken back to a draft, it leaves the site and keeps its address and its first date for when it is published again. Every change is logged; saving it unchanged logs nothing.
- **Categories** (*Kategoritë e lajmeve*, `/admin/kategorite`): *Lajme · Arritje · Aktivitete · Shpallje* to start with; added, renamed (the address follows), put in order, and deleted only while empty. The featured flag puts a post in "Në fokus".

### 9.5 Announcements & notifications

**Announcements** (*Njoftime*) are posts inside the portal, targeted by audience (everyone, students, teachers or a single class).

- **Who writes.** The administrator, for anyone: everyone, the students, the teachers or one class of the year (`/admin/njoftimet`), and changes or deletes any of them, the teachers’ too. A teacher writes to one class they teach or lead (from the class page too) and changes or deletes only their own; anyone else’s is a 404. A teacher’s announcement for a class they no longer teach keeps that class when it is changed.
- **Who reads.** A student: those for everyone, for the students and for their class this year. A teacher: those for everyone, for the teachers and for the classes they teach or lead (“Për ju”), and their own in every state (“Të shkruara nga ju”). The administrator’s list holds all of them, the expired ones too (*Të skaduara*).
- **When.** It is published the moment it is saved and keeps that moment when it is changed. *Shfaqet deri më* (optional) is its last day: it shows to the end of that day, then only in the administrator’s and the author’s lists, marked *Ka skaduar*; without a day it shows until it is deleted. A day that has passed is refused, except the one it already has. Pinned ones (*I fiksuar*) come first, then the newest.
- **Text.** Plain text, shown through `PlainText` (paragraphs, line breaks, links); markup is shown as text, never run.
- **Log.** Every new one, change and deletion is in the activity log with for whom it is; saving one unchanged logs nothing. Announcements do not ring the bell: they are on *Njoftimet* and on the dashboards (T15).

**Notifications** (*Lajmërime*, the bell) are personal. They are created for these events:

| Event | Who is notified |
|---|---|
| Assignment published (`assignment.published`, T10) | students of that class |
| Submission reviewed or returned (`submission.reviewed`, `submission.returned`, T12) | the student |
| New, changed or corrected mark: a test's result, a mark entered by hand, an administrator's correction (`grade.created`, T13). One unread notification per subject, kept up to date; it goes when its mark is taken back before it is read | the student |
| Timetable changed (by the admin) | students of that class |

Unread counts appear in the top bar (the bell, “9+” above nine). *Lajmërimet* (`/lajmerimet`) lists them newest first, 20 a page. Opening one is a POST: it is marked as read and leads to its page — only a path inside the application; another site, `//…` or none leads back to the list. All can be marked as read at once. Someone else’s notification is a 404. Contact-form messages show as a count on the admin dashboard rather than as notifications.

### 9.6 Public website pages

Built in T17. All content comes from the DB, and nothing is invented: a part the school has not written yet (its introduction, the principal's word, a map, social pages) is simply not shown, and sentences that stand in for it are made only of facts the system keeps (the city from the address, the grades, the number of classes and shifts). Numbers, shifts, the curriculum and the staff are read live (`Services/SchoolFacts`). Since T24 (the class project) the administrator can set any of the four figures of "Shkolla në numra" (*Faqja e shkollës*, e.g. "900+" students), which then replace the count; and the staff list and the principal's name are for signed-in readers only (a visitor is sent to *Hyr*, the principal's word is signed "Drejtori i shkollës"). Articles carry their canonical address and `og:` tags for sharing. Kontakti stores messages for the administrator's inbox with a honeypot and a limit per network (5 in 10 minutes, 20 a day: a whole school shares one address).

| Page | Content source |
|---|---|
| **Ballina** | hero (school photo + motif), "Në fokus" story, latest news, school in numbers (live counts, or the figures the administrator set), programmes, achievements, principal's message (the name only for signed-in readers), a path into the portal |
| **Rreth nesh** | settings texts |
| **Lajme** | list, category and article views |
| **Programet** | subjects and streams |
| **Stafi** | teachers with `show_on_website`; signed-in readers only (T24) |
| **Pyetje të shpeshta** | `faqs` |
| **Kontakti** | details + map link + form → `contact_messages` (honeypot + rate limit) |
| **Useful links** | shown in the footer |

### 9.7 The assistant (Asistenti)

Built in T25, on Groq since T27, and since T28 built the way the creator's EnergyFlow assistant is. A button in the corner of every page of the site and the portal (not on *Hyr*) opens a small panel where anyone can ask about the school, the education system of Kosovo, a timetable, their own work or how the portal works (`Services/Assistant`).

- **Three ways to an answer**, cheapest first (`Assistant::ask`):
  1. **A question far from school** (sport, celebrities, games…) gets a polite refusal at once, without a model call (`Intents`).
  2. **The portal's own data** is answered from the database by the code, without a model (`Intents` → `DataAnswers`): a greeting, thanks and "what can you do"; the lesson now and the next one; a day's timetable or one lesson of it ("Çfarë ka XII-2 orën e dytë të premten?"), for the class named or a student's own, a teacher's own week across both shifts; the bell times; a student's homework still to do, tests ahead and marks with their averages; the terms; who teaches a class and its homeroom teacher (signed-in readers only); the school's contacts; where a page is; and a request to do a student's own work ("ma zgjidh detyrën", "më shkruaj esenë", an equation), declined with the subject's teacher named, since a model asked to solve an exercise tends to solve it. Questions are read lowercase and without diacritics ("cka kemi neser"), and a short follow-up continues the last one ("Po të hënën?", "Po XII-3?"). The answer is the number on the page: no cost, no wait, never a wrong time or mark, and it works while the model is busy or its key is refused. Only what the reader's own pages show them: a visitor gets lessons and bells but never a name.
  3. **Everything else goes to the model**, with its instructions (`instructions.md`), the knowledge the question touches (`Knowledge`) and the reader's data (`Context`). "Why", "how", "what is" and advice always go to the model. When such a question also asks for data ("Si mund ta përmirësoj mesataren time?"), the data answer waits behind the model as its fallback: when the model fails or refuses, real data beats an apology.
- **The instructions** (`instructions.md`, EnergyFlow's shape): what it helps with — general expertise on school life and education from the model's own knowledge, the education system of Kosovo, this school, the reader's data, the portal — and what is out of scope (anything unrelated to school; doing a student's homework or essay for them). Facts about this school and this reader come only from SCHOOL and the portal's block; facts about Kosovo (dates, thresholds, laws) only from EDUCATION; a general answer may say what is typical, never as a rule. The school's dates win over the Ministry's calendar where they differ.
- **The knowledge** (`Knowledge`), in three parts after the instructions:
  - SCHOOL: the school's details and figures, the year with its terms and the classes of each shift, always; the bell times, the programmes, the matching FAQs and the school's own texts when the question touches them;
  - EDUCATION (`education-kosovo.md`): the glossary always; on its topic, the system's levels and schools, the school year with the Ministry's calendar for 2026/27, marks and re-sits (UA 06/2022), the State Matura (Law 10/L-029 of 2026 and the Ministry's 2026 guide: the 40% threshold, 100 items in 150 minutes, three compulsory subjects and one elective, the dates, appeals, 30/30/40 admission to university), the Achievement Test, studies after the Matura, the roles and documents of a school. Every figure has its source in the file's header; the dates are updated each year;
  - PORTAL (`portal-guide.md`): the reader's own part always, the others on their topic.
  Sending only what a question touches keeps a request inside Groq's free tokens per minute. Anthropic caches the prompt, so it gets everything every time (`Provider::wholeKnowledge`).
- **The context** (`Context`), with each question: the moment and who asks; the week of every class named ("XII-2", "xii/2", "12-2"; not "10.15"); for a signed-in reader the teachers' and the principal's names; a student's class with its homeroom teacher, homework and tests, and their marks when they ask about marks; a teacher's week. A visitor never gets a name, whatever they ask.
- **The answer** comes in tagged lines (`ModelOutput`): `SCOPE`, `SOURCES`, `PAGE`, `FOLLOW_UPS`, then `ANSWER`. Up to three follow-up questions become chips under the answer; `PAGE` becomes a link only when it names one of the reader's own pages (`Pages`: a student's `/nxenesi/orari`, a teacher's `/mesimdhenesi/orari`; never a page that would answer 403, never outside the portal). A reply without the tags is taken whole. Two checks, each with one retry:
  - a school question the model calls out of scope is asked again as in scope, unless it asks for a student's own work (a homework, a test, an essay): that is declined, and the reader is sent to the subject's teacher;
  - every time ("08:50"), percentage and number above 31 in an answer that used the facts must be in what the model was given (`Grounding`, as EnergyFlow does); otherwise it is asked to write the answer again with only those, and logged when it still does not.
- **The models:**
  - Groq: `openai/gpt-oss-120b`, then `openai/gpt-oss-20b` (`ai.fallback_models`, `AI_MODEL_FALLBACK`). Each model has its own limits on the free plan, so when one is at its limit, overloaded or no longer offered, the next answers; when all are at their limit and the soonest is free within 10 seconds, it is asked once more after that wait (the panel says the assistant is writing). A refused key stops the chain. Reasoning effort `low`, kept out of the answer (`include_reasoning: false`), 800 tokens: a short answer, and less of the free plan's tokens a minute. The knowledge is the system message; each question's context goes at the top of its user message inside `<portali>…</portali>`, and the marks are removed from what a person types.
  - Anthropic: `claude-opus-5-5`, effort `low`, 2048 tokens, the server-side fallback on a refusal (beta `server-side-fallback-2026-07-01`), the knowledge cached.
  - All of it is set in `config.php` → `ai`. `database/check-ai.php` asks each model one short question and says which answer, without printing the key.
- **The conversation** is kept in the session as turns, append-only and as text: the question, its context, the answer, what the context gave (`given`) and the intent. The model sees the last four turns (`Assistant::WINDOW`), so a long conversation stays small; what those turns were given is not sent again (a class's week, the reader's own data, their marks). The portal's own answers are turns too, so the model sees them. After 10 questions, or *Fillo bisedë të re*, a new one starts.
- **The panel** (`assistant.js`) shows every answer as text, the follow-ups as chips and the link as the site's "read more" link. It keeps what it shows for the tab (`sessionStorage`), with whose conversation it is (`data-scope`: the account, hashed, or a visitor): one kept before signing in or out, or for another account, is dropped, so on a shared computer the next person never sees a student's homework or marks.
- **Limits:** 500 characters a question; 20 questions in 10 minutes per account or network (hashed); 300 model questions a day for the whole site (`ai.daily_limit`; the portal's own answers do not count). Only counts and tokens are stored (`assistant_requests`, `outcome` answered · portal · refused · failed), never what was asked or answered.
- **Failures** never show a technical message. A refused key, a busy API or no answer in time each get a short Albanian sentence, with chips for the questions the portal still answers by itself; the first two are logged. Without a key or without `vendor/` there is no button at all.

---

## 10. URL map

URLs are Albanian (without diacritics); code identifiers are English.

**Public & shared**

| Method | Path | Page |
|---|---|---|
| GET | `/` | Ballina |
| GET | `/rreth-nesh` · `/programet` · `/pyetje-te-shpeshta` | static-ish pages from DB |
| GET | `/stafi` | the staff, for signed-in readers (`auth`) |
| GET | `/lajme` · `/lajme/kategoria/{slug}` · `/lajme/{slug}` | news |
| GET/POST | `/kontakti` | contact form |
| GET/POST | `/hyr` | login (guests only; there is no sign-up page) |
| POST | `/dil` | logout |
| GET/POST | `/ndrysho-fjalekalimin` | forced password change |
| GET | `/paneli` | redirects to the role's dashboard |
| GET/POST | `/profili` | profile, avatar, password |
| GET | `/lajmerimet` (`?faqja=`; + POST `/{id}`, `/lexuar`) | Lajmërimet (the bell): newest first; opening one marks it as read and leads to its page (internal paths only); all as read |
| GET | `/skedari/{lloji}/{id}` | authorised file download: `detyre` (an assignment's material), `dorezim` (a file a student handed in) |
| POST | `/asistenti` · `/asistenti/rifillo` | the assistant: one question (JSON) · a new conversation (§9.7) |
| GET | `/gjendja` | Render's health check: "ok" from PHP, without the database (T26) |
| GET | `/cron` | the scheduler's call (T29): only with the header `X-Cron-Secret` (`CRON_SECRET`), else 403; asks the database one question, 503 when it cannot (DEPLOYMENT E) |

**Student — `/nxenesi`**

| Path | Page |
|---|---|
| `/nxenesi` | Paneli |
| `/nxenesi/orari` (+ POST `/lexuar`) | Orari; dismiss the "timetable changed" note |
| `/nxenesi/lendet` · `/nxenesi/lendet/{id}` | Lëndët · one subject (teacher, lessons in the week, homework, marks) |
| `/nxenesi/detyrat` · `/nxenesi/detyrat/{id}` (`?ndrysho=1`; + POST `/dorezo`) | Detyrat · detail & hand in (change it until the deadline; again after it is returned) |
| `/nxenesi/vleresimet` | Vlerësimet: tests, exams … coming and held, with the student's mark |
| `/nxenesi/notat` (`?gjysmevjetori=1\|2`) | Notat: marks per subject, averages, term grades, the overall average |
| `/nxenesi/njoftimet` (`?faqja=`) | Njoftimet: for everyone, the students and the student’s class, while they show; pinned first |

**Teacher — `/mesimdhenesi`**

| Path | Page |
|---|---|
| `/mesimdhenesi` | Paneli |
| `/mesimdhenesi/orari` | Orari (read-only) |
| `/mesimdhenesi/klasat` · `/mesimdhenesi/klasat/{id}` | my class-subjects · one class-subject: its lessons and students |
| `/mesimdhenesi/klasat/{id}/ditari` (`?gjysmevjetori=1\|2`; + POST `/nota`, `/gjysmevjetori`) | Ditari i notave: marks, weighted averages and term grades; a mark entered by hand |
| `/mesimdhenesi/klasat/{id}/nxenesit/{studentId}` | one student in the subject: marks in every term, homework, a new mark |
| `/mesimdhenesi/notat/{id}` (+ POST `/fshij`) | a mark entered by hand: change or delete it (any other mark leads to where it was given) |
| `/mesimdhenesi/detyrat` (`?gjendja=aktive\|skicat\|te-kaluara&lenda=`) · `/krijo` (`?lenda=`) · `/{id}` · `/{id}/ndrysho` (+ POST `/{id}/publiko`, `/{id}/skice`, `/{id}/fshij`) | assignments: list, new, its page with the class's table of submissions, edit; publish, back to draft, delete |
| `/mesimdhenesi/dorezimet/{id}` (+ POST `/vlereso`) | what one student handed in (previous / next student), and the review: a mark with a comment, or back for revision |
| `/mesimdhenesi/vleresimet` (`?lenda=`) · `/krijo` (`?lenda=`) · `/{id}` · `/{id}/ndrysho` (+ POST `/{id}/rezultatet`, `/{id}/fshij`) | Vlerësimet: list, new, the results grid, edit; delete while it has no results |
| `/mesimdhenesi/njoftimet` (`?lista=tuajat`) · `/krijo` (`?klasa=`) · `/{id}/ndrysho` (+ POST `/{id}/fshij`) | Njoftimet: “Për ju” (everyone, the teachers, the classes they teach or lead) and their own; a new one for one of their classes; change or delete their own |

**Admin — `/admin`**

| Path | Page |
|---|---|
| `/admin` | Paneli |
| `/admin/perdoruesit` (`?q=&roli=&gjendja=&hyrja=asnjehere`; + `/krijo`, `/{id}/ndrysho`) | all users, status, roles, new temporary password; those who have never signed in |
| `/admin/nxenesit` · `/admin/mesimdhenesit` | role-filtered views |
| `/admin/nxenesit/shto` · `/admin/mesimdhenesit/shto` · `/admin/perdoruesit/shto` | add a student · teacher · administrator |
| `/admin/perdoruesit/{id}/ndrysho` | edit any account; issue a login slip; activate/deactivate |
| POST `/admin/nxenesit/fletet` · `/admin/mesimdhenesit/fletet` | login slips for a class · for all teachers without credentials |
| `/admin/fletet-e-hyrjes/{id}` | the printable slips (this admin's session only, 30 minutes) |
| `/admin/vitet-shkollore` (+ `/shto`, `/{id}/ndrysho`, POST `/{id}/aktual`) | school years & semesters, the current year |
| `/admin/vitet-shkollore/{id}/kalimi` (+ POST) | the end of the year (W8): the plan, then moving the current year's classes one grade up into this one |
| `/admin/plani-mesimor` · `/admin/plani-mesimor/{grade}` | the curriculum: grades, their subjects and weekly hours, default shift |
| `/admin/lendet` (+ `/shto`, `/{id}/ndrysho`) | subjects and the grades that study them; electives and the subject they stand in for |
| `/admin/sallat` (+ `/{id}/ndrysho`) | rooms |
| `/admin/klasat` (+ `/shto`, `/{id}/ndrysho`) | classes |
| `/admin/klasat/{id}` (+ POST `/lendet`, `/lendet/shto`, `/lendet/hiq`) | one class: who teaches each subject and how many hours, which elective it takes, its students |
| `/admin/orari?ndrrimi=1\|2&shfaq=lendet\|mesimdhenesit` | the whole-school sheet per shift (subjects or teacher numbers), printable |
| `/admin/orari/klasa/{id}` | one class's week: the timetable builder |
| `/admin/orari/oret` (POST `/{shift}`) | bell schedule of both shifts |
| `/admin/orari/mesimdhenesi/{id}` | one teacher's week, as the teacher sees it |
| `/admin/orari/numrat?ndrrimi=1\|2` (POST `/{shift}`, `/{shift}/apliko`) | the timetable in numbers per shift: typed as printed, checked, applied to the classes |
| `/admin/kujdestaria?ndrrimi=1\|2` (POST `/{shift}`; `/vendet/shto`, `/vendet/{id}`, `/vendet/{id}/fshij`) | daily duty roster per shift; duty posts |
| `/admin/notat` (`?lista=gjysmevjetori&q=&klasa=&lenda=&gjysmevjetori=`) · `/admin/notat/{id}` · `/admin/notat/gjysmevjetori/{id}` | marks and term grades of the year; correcting one, with a reason and its history |
| `/admin/detyrat` (`?q=&klasa=&lenda=&gjendja=aktive\|skicat\|te-kaluara`) · `/admin/detyrat/{id}` · `/admin/dorezimet/{id}` | oversight of every assignment of the year, read-only: the list, one assignment with its class's table, what one student handed in |
| `/admin/lajmet` (`?q=&kategoria=&gjendja=skicat\|te-publikuara\|ne-fokus`) · `/shto` (`?kategoria=`) · `/{id}` · `/{id}/ndrysho` (+ POST `/{id}/publiko`, `/{id}/skice`, `/{id}/fshij`) | posts: list, write, the preview as it will read, change; publish, back to a draft, delete |
| `/admin/kategorite` (POST `/shto`, `/{id}`, `/{id}/fshij`) | the sections of the news: add, rename and order, delete while empty |
| `/admin/njoftimet` (`?q=&per=&klasa=&gjendja=aktive\|skaduara`) · `/shto` · `/{id}/ndrysho` (+ POST `/{id}/fshij`) | every announcement, the teachers’ too: find, write (everyone, the students, the teachers or one class), change or delete any |
| `/admin/mesazhet` (`?lista=te-palexuara&q=`) · `/admin/mesazhet/{id}` (+ POST `/{id}/hap`, `/{id}/palexuar`, `/{id}/fshij`) | the contact form's inbox: opening one (a POST) marks it as read; mark unread, answer by e-mail, delete (logged) |
| `/admin/faqja` (POST) · `/admin/faqja/pyetjet` (POST `/shto`, `/{id}`, `/{id}/fshij`) · `/admin/faqja/lidhjet` (POST `/shto`, `/{id}`, `/{id}/fshij`) | what the public site says: the school's details and the texts of Rreth nesh; the questions of Pyetje të shpeshta; the useful links of the footer |
| `/admin/cilesimet` (POST) | platform settings: the thresholds at which points suggest a mark, the largest upload, the weight of each category of mark |
| `/admin/statistikat` | the current year in figures: who has signed in, homework handed in and marked, how the marks are spread, the same per class |
| `/admin/aktiviteti` (`?fusha=&q=`) | the whole activity log by area (`Labels::ACTIVITY_AREAS`) and by a word or a name |
| POST `/asistenti` · POST `/asistenti/rifillo` | the assistant (§9.7), for everyone: one question answered as JSON; a new conversation |

---

## 11. UI & design system

### 11.1 Reading the logo

The mark is a **solid teal square fractured by three white lines**. The lines cut across the square and meet to form a triangle, reaching all the way to the edges. It is geometric, calm and modern. Read literally, separate lines converge on one shared shape, which is a fitting image for a *kuvend* (an assembly).

The wordmark is a geometric sans: *GJIMNAZI* is light and widely tracked, and *KUVENDI I ARBËRIT* is bold.

That gives the whole identity: **one confident colour, white space, straight lines, geometry.** Everything below is derived from it.

### 11.2 Palette (≈ a dozen tokens, nothing random)

| Token | Hex | Role | Contrast |
|---|---|---|---|
| `--brand` | `#009EB4` | exact logo teal: logo, large display accents, rules, active indicators, focus ring | 3.2:1 on white → **large text/decoration only** |
| `--brand-strong` | `#007A8C` | links, primary buttons (white text), small teal text | 5.0:1 on white ✅ |
| `--brand-deep` | `#00606F` | hover/pressed state of primary | — |
| `--brand-tint` | `#E6F5F7` | highlights: today's lesson, selected rows | — |
| `--ink` | `#0D2530` | deep petrol-blue: body text, dark sections, portal sidebar | 14.8:1 on paper ✅ |
| `--ink-2` | `#34505B` | secondary text | ≈ 8:1 ✅ |
| `--ink-3` | `#5E727B` | meta text, captions | 5.0:1 ✅ |
| `--paper` | `#F8F7F3` | warm off-white page background (editorial "paper") | — |
| `--surface` | `#FFFFFF` | cards, tables, forms | — |
| `--line` | `#E2DFD7` | hairline rules and borders | — |
| `--clay` | `#D2694A` | **secondary accent** from the school building's terracotta facade: editorial kickers, "Në fokus", small highlights on the public site | decorative/large only |
| `--clay-strong` | `#A6482E` | clay as small text | 5.9:1 ✅ |

**Semantic colours** are used only for status, always with an icon and a word, never colour alone: success `#2F7A55`, warning `#9A6A00`, danger `#B3261E`, info = brand.

**Focus and state indicators** use `--focus` = `--brand-strong` (4.7:1 on paper). The pure logo teal measures 2.99:1 on paper, just under the 3:1 minimum for non-text indicators. This was found by the live contrast check in the style guide.

**Colour rules**
- Teal is the primary colour. Clay appears on **< 5 % of any screen** and **never** in status or feedback UI, so it can't be confused with "danger".
- Teal text on the dark ink background passes (4.9:1), so the brand colour works on both light and dark sections.

### 11.3 Typography

| Use | Face | Why |
|---|---|---|
| Display & headlines, article text | **Newsreader** (serif, optical sizes, true italics) | Built for editorial reading: it gives the "magazine" voice while staying academic rather than fashion |
| UI, navigation, tables, forms, numbers | **Manrope** (geometric sans, tabular figures) | Echoes the logo's geometric wordmark but stays legible in dense dashboards; tabular numbers keep grade columns aligned |

- *Ballina*'s headline "Dija ndërtohet bashkë." is one face throughout, Newsreader 400 upright: white, with "bashkë" in the logo's teal (`.hero__accent`, `--brand`, 4.9:1 on ink). Since 5 Dec 2026 (the creator's choice) the word is set apart by its colour alone, no longer in italics.
- Fonts are **self-hosted** (no requests to Google at runtime). Both cover ë/ç.
- Type scale (desktop): display 88 / 64 · h1 44 · h2 32 · h3 24 · h4 19 · body 16 (articles 19 serif) · small 14 · kicker 12.
- **Kickers** are 12 px uppercase, `+0.14em` tracking, in teal or clay (e.g. `ARRITJE · 12 TETOR 2026`), like a magazine's section labels.
- Headlines are set tight (line-height ≈ 1.05, slight negative tracking). Body text is set loose (1.6).
- The portal uses the serif sparingly: the greeting ("Mirëmëngjes, Arta.") and page titles. That keeps it recognisably the same product as the website.

### 11.4 Signature motif: "the fractured square"

The logo's white lines, at their exact angles, become the site's graphic device:
- thin lines crossing the hero photograph;
- the corner of the auth screen;
- section dividers;
- empty-state illustrations.

It is recognisably *this school's* and not a stock gradient or blob. It is used sparingly, one appearance per screen at most.

### 11.5 Layout, components, motion

- **Grid.** 12 columns, 1280 px max width, generous margins (24 px on phones, 48 px on desktop), and a 4 px spacing base.
- **Shape.** Crisp editorial edges: radius 2–6 px (not bubbly 16 px cards), **hairline borders instead of heavy shadows**, and a single soft shadow reserved for floating elements (menus, dialogs).
- **Components** (built once, used everywhere): buttons (primary / secondary / quiet / danger), inputs with inline Albanian validation messages, selects, file drop zone, cards, data tables (sticky header, stacked on mobile), status badges, grade chips, tabs, flash messages, confirm dialog, pagination, empty states, and the timetable grid.
- **Motion.** 150–250 ms ease-out. Content reveals gently on scroll on the public site (`data-reveal`: only what starts below the fold, and nothing is hidden without JavaScript), and images zoom slowly on hover (`--dur-zoom`). Every duration is a token. Everything respects `prefers-reduced-motion`.

### 11.6 Public website composition

- **Header.** A thin utility bar (phone · e-mail · *Portali →*), then the masthead: logo on the left, navigation (*Ballina · Rreth nesh · Lajme · Programet · Stafi · Kontakti*; *Stafi* only when signed in) and a single outlined **Hyr** button. When logged in, the button reads **Paneli im**.
- **Home page** reads like a magazine cover, top to bottom:
  1. a full-bleed school photograph with a large serif statement and the line motif;
  2. "Në fokus": one featured story with a large image and a pull quote;
  3. latest news in an asymmetric grid (one large + three stacked, not a uniform card wall);
  4. "Shkolla në numra" with live counts, or the figures set in *Faqja e shkollës*;
  5. programmes;
  6. achievements;
  7. the principal's word, as a serif pull quote;
  8. a closing band leading into the portal.
- **Articles.** A narrow reading column (≈ 680 px), a large cover with caption, drop-cap intro, and related stories.

### 11.7 Portal shell & dashboards

**Shell**
- Desktop: a deep-ink sidebar (logo mark, role navigation) and a light top bar (page title, bell, avatar menu), with content on paper.
- Phone (**students**): a bottom tab bar — *Paneli · Orari · Detyrat · Notat · Më shumë* — because students mostly use phones.

**Dashboards** (built in T15, `Services/DashboardView`). At most five modules each, and every module answers a real question. Each shows a few items with their count and a *Të gjitha* link to its full page, and agrees with that page (the same items, in the same order, by the same rules).

| Nxënës | Mësimdhënës | Admin |
|---|---|---|
| **"Mirëmëngjes, Arta."** + date, class, homeroom teacher | **"Mirëdita, Prof. Krasniqi."** (title and surname; the first name when there is no title) + lessons a week; the day's duty when they have it | Four live numbers, each opening its list: active students, teachers, classes, accounts never signed into (*Llogaritë* `?hyrja=asnjehere`) |
| *Tani / Në vazhdim* and today's lessons | The same across both shifts; a day without lessons is said once | *Aktiviteti i fundit*: the latest eight entries of the log, by whom and when |
| *Detyrat në pritje*: still to do (new or returned), soonest deadline first, with how long is left; late work still accepted is pointed out | *Për t'u vlerësuar*: work handed in per assignment (how many, since when, how many late) and tests held without results, whatever has waited longest first | *Veprime të shpejta*: add a student / teacher, a new class, a new announcement, the timetable (writing news joins in T16) |
| *Vlerësimet e ardhshme*: "Sot", "Nesër", "Pas 5 ditësh" | *Vlerësimet e ardhshme* in all their classes | *Përgatitja e shkollës*: the setup checklist, folded away once every step is done |
| *Notat e fundit*, with the term's overall average as *Notat* works it out | *Detyrat e fundit*: the open assignments, then the latest past ones, with how many of the class handed each in; drafts not yet published pointed out | Recent posts (T16) and new contact messages (T18) |
| *Njoftimet*: pinned first, who wrote each and the start of its text; one line of school news (T17) | *Njoftimet* for them | — |

Every module has a designed empty state in plain Albanian — e.g. *"Nuk keni detyra në pritje."*, *"Asgjë nuk pret vlerësimin tuaj."* — rather than a blank box, with the way forward where there is one (*Detyrë e re*, *Vlerësim i ri*). Opening a dashboard changes nothing.

### 11.8 Responsive & accessibility

- **Breakpoints:** 480 / 768 / 1024 / 1280. Tables become stacked cards on phones. Every page fits 320 px (WCAG's reflow width) without scrolling sideways, and wide tables scroll inside their own frame. A grid's single phone column is `minmax(0, 1fr)`, so a wide card never widens the page.
- **Tap targets** are ≥ 44 px on phones: small buttons, page links and the grids' fields grow to 44 px below 768 px. The one exception is the timetable in numbers, a replica of the printed sheet typed at a desk, whose cells keep 32 px (above WCAG's 24 px).
- **Accessibility:**
  - `<html lang="sq">`, semantic landmarks and a skip link that is the first keyboard stop;
  - visible focus rings in brand teal, on every stop (a field's inner parts too: `:focus-within`);
  - every input has a `<label>` and errors are tied to their field;
  - WCAG AA contrast (checked above);
  - status is never conveyed by colour alone.
- **Checked in a real browser** by `tests/ui_test.mjs` on every page of every role (T22).

### 11.9 Where the design system lives (built in T03)

| What | Where |
|---|---|
| Tokens (every colour, size, spacing, motion value) | `public/assets/css/tokens.css` |
| Fonts (`@font-face`), reset, type roles, utilities | `public/assets/css/base.css`; files in `public/assets/fonts/` (SIL OFL, licences alongside) |
| Components (buttons, forms, tables, badges, grades, alerts, tabs, timetable, dialog, menus…) | `public/assets/css/components.css` |
| Layout shells | `site.css` (public), `auth.css` (sign-in), `portal.css` (sidebar, top bar, tab bar, dashboard grid) |
| Logo mark | `public/assets/img/brand/mark.svg`: rebuilt from the logo with measured line positions and thickness; the wordmark is set in Manrope next to it (`partials/brand.php`). If the school has the original vector logo, it can replace the mark 1:1. |
| Motif | `public/assets/img/brand/lines.svg`, used as a CSS mask (`.motif`), so any colour works |
| Icons | `public/assets/img/icons.svg` sprite (one line family), via the `icon('name')` helper |
| Behaviour | `public/assets/js/app.js`: menus/drawer, dropdowns, tabs, confirm dialog, busy buttons, password toggle, reveal. Everything works without it. |
| Navigation menus | `app/Support/Navigation.php` (site, portal per role, phone tab bar) |
| Shared view pieces | `app/Views/partials/` (head, brand, site header/footer, flash, confirm dialog, timetable day/week) |
| Reference | `/_stilet` (style guide with live contrast and font checks), `/_stilet/portali?roli=nxenes\|mesimdhenes\|admin` (development only). The sign-in screens are the real `/hyr` and `/ndrysho-fjalekalimin`. |

**Breakpoints in use:**
- 480 px: the sign-in button in the header folds into the menu.
- 768 px: the week grid replaces the day tabs, and the phone tab bar hides.
- 1024 px: the desktop navigation and portal sidebar appear.
- 1200 px: dashboard modules sit side by side next to the sidebar.

---

## 12. Language: Albanian

### 12.1 Voice

- **Buttons and links** use the short singular imperative, the standard UI convention: *Hyr, Ruaj, Dorëzo detyrën, Dil*.
- **Sentences and messages** use the polite *ju*: *"Mirë se vini"*, *"Ju lutemi plotësoni fushën"*.
- **No emoji, no exclamation-mark enthusiasm.** The tone is warm and professional, as fits a Kosovo gymnasium.

### 12.2 Glossary (one word per concept, everywhere)

| Concept | Albanian | Concept | Albanian |
|---|---|---|---|
| Home | **Ballina** | Dashboard | **Paneli** |
| About us | Rreth nesh | Profile · Settings | Profili · Cilësimet |
| News · Article | Lajme · Artikull | Featured | **Në fokus** |
| Contact | Kontakti | FAQ | Pyetje të shpeshta |
| Log in · Log out | **Hyr · Dil** | Username · Password | Emri i përdoruesit · Fjalëkalimi |
| Temporary password | Fjalëkalim i përkohshëm | Credential slip | Fleta e hyrjes |
| Student(s) | Nxënësi · Nxënësit | Teacher(s) | **Mësimdhënësi · Mësimdhënësit** |
| Administrator | Administratori | Homeroom teacher | Kujdestari i klasës |
| Class (XII-1) | Klasa (the official timetable says *paralelja*) | Subject(s) | Lënda · Lëndët |
| Grade (X, XI, XII) | Klasa X · XI · XII | Curriculum | **Plani mësimor** |
| Timetable · Period · Room | Orari · Ora · Salla | Shift | Ndërrimi (paradite / pasdite) |
| Homework / Assignment | Detyra · Detyrat | Submit homework | **Dorëzo detyrën** |
| Draft · Publish | **Skicë** · Publiko | Back to draft | Kthe në skicë |
| Attached files (an assignment's) | Materialet | Instructions | Udhëzimet |
| Submission(s) | Dorëzimi · Dorëzimet | Deadline | Afati (i dorëzimit) |
| Assessment (test, exam…) | Vlerësimi · Vlerësimet | Test · Exam · Project · Oral | Test · Provim · Projekt · Përgjigje me gojë |
| Grade(s) | Nota · Notat | Average | Mesatarja |
| Term · Term grade | Gjysmëvjetori · Nota e gjysmëvjetorit | Grade book | Ditari i notave |
| Results (of an assessment) · Points | Rezultatet · Pikët | Correct (a mark) · Reason | Korrigjo · Arsyeja |
| Teacher's feedback | Komenti i mësimdhënësit | Returned for revision | Kthyer për përmirësim |
| Announcements | **Njoftimet** | Notifications (bell) | **Lajmërimet** |
| Pinned (announcement) | I fiksuar (*Fiksoje në krye të njoftimeve*) | Shown until · Expired | Shfaqet deri më · Ka skaduar |
| Achievements | Arritjet | Programmes | Programet |
| Save · Cancel · Edit · Delete | Ruaj · Anulo · Ndrysho · Fshij | Upload · Download | Ngarko · Shkarko |
| Active · Inactive | Aktiv · Joaktiv | Search | Kërko |
| Elective (subject) | Lëndë zgjedhore | Elective lessons (the curriculum slot) | Mësim zgjedhor |

Grade words: 5 Shkëlqyeshëm · 4 Shumë mirë · 3 Mirë · 2 Mjaftueshëm · 1 Pamjaftueshëm.
Days: e hënë, e martë, e mërkurë, e enjte, e premte.
Greeting by hour: Mirëmëngjes (< 12:00) · Mirëdita (< 18:00) · Mirëmbrëma.

### 12.3 Formatting

- **Dates:** `e premte, 2 tetor 2026`. Month names are lowercase: janar, shkurt, mars, prill, maj, qershor, korrik, gusht, shtator, tetor, nëntor, dhjetor.
- **Times:** 24-hour, `08:50`.
- **Decimals:** comma (**4,25**).

---

## 13. Security checklist

| Threat | Mitigation |
|---|---|
| SQL injection | PDO prepared statements only; `EMULATE_PREPARES=false`; ORDER BY / column names only from whitelists |
| Malformed input | every query/body value is checked for valid UTF-8 in `Request`; invalid bytes are replaced before anything reaches the database, so odd clients get a normal validation message, never a 500 |
| XSS | `e()` (`htmlspecialchars`, UTF-8, `ENT_QUOTES`) on all output; posts rendered by an escape-first formatter; strict **Content-Security-Policy** (no inline scripts or styles) |
| CSRF | per-session token on every POST, checked centrally; logout is POST; `SameSite=Lax` cookies |
| Broken access control | role guard per route group + ownership policies per object + authorised file streaming; 404 for others' objects |
| Credential attacks | bcrypt via `password_hash`; login throttling per identifier and IP; generic error messages; forced change of temporary passwords; no public sign-up |
| Session hijacking/fixation | strict mode, regenerate ID on login and privilege change, HttpOnly/SameSite/Secure cookies, idle + absolute timeout |
| Malicious uploads | extension allow-list + `finfo` MIME check + size limits; random names; stored outside the web root; served with `Content-Disposition: attachment` and `nosniff`; images validated with `getimagesize()` |
| Open redirects | redirects only to internal paths; notification URLs are internal paths |
| Information leakage | `display_errors` off in production; errors logged; friendly error pages; `app/`, `config/`, `storage/`, `database/` denied by `.htaccess` |
| Clickjacking & sniffing | `X-Frame-Options: DENY` / `frame-ancestors 'none'`, `X-Content-Type-Options: nosniff`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy` |
| Spam on public forms | honeypot field + per-IP rate limit (`contact_messages`) |
| The assistant (T25) | the code decides what goes to the model (no names for a visitor), the model only answers; no tools, nothing changes; answers shown as text; per-reader and per-day limits; only counts stored; the API key only on the server |
| Auditability | `activity_log` for admin actions (role/status changes, grade corrections, deletions); `updated_by` on marks |
| DB privileges | production uses a dedicated DB user limited to `kuvendi_lms` (not `root`) |
| The hosted demo (T26) | the database over TLS with its CA checked; secrets only in Render's dashboard, never in git; the proxy's headers trusted only where `TRUST_PROXY` says there is one; demo accounts with no published password, the demo logins with temporary passwords shown once; `noindex` and a line saying it is not the school's site |

---

## 14. Decisions

### Confirmed by the school (26–27 Sep 2026)

1. **No self sign-up.** The school creates every account and hands the credentials to the student; the site offers *Hyr* only (§6.1).
2. **Only the administration edits the timetable.** Teachers see theirs read-only.
3. **Two semesters** (*Gjysmëvjetori i parë / i dytë*).
4. **Bell schedule.** Two shifts of six 45-minute lessons. The morning starts at 08:00 and the afternoon at 14:00. Breaks are 5 minutes, except two 10-minute main breaks after the 2nd and the 4th lesson (seeded in `lesson_periods`).
5. **School structure.** Three grades — X, XI, XII — with 15 classes each, written **XII-1, XI-5, X-13** as on the school's official timetable. (They were written X/13 until 27 Sep 2026.)
   - Morning shift: **XI-1 … XI-7 and XII-1 … XII-15** (22 classes).
   - Afternoon shift: **X-1 … X-15 and XI-8 … XI-15** (23 classes).

   That is well over a thousand students, so every admin list is searchable, filterable by grade and class, and paginated. Every class has a *kujdestar* (homeroom teacher), who also teaches. More grades and classes can be added from the admin panel.
6. **Terminology:** *Ballina*, *Mësimdhënësit*, *Dil*, and *Njoftimet* (announcements) vs *Lajmërimet* (personal notifications).
7. **Brand assets.**
   - `images/logo1.png` is the only logo file; no vector original exists. The SVG mark rebuilt from it (§11.9) is the logo used everywhere.
   - There are no higher-resolution photos of the school. The public site therefore leads with typography and the logo's line motif. The one photo (640×480) appears only behind dark overlays, never as a sharp full-bleed image.
   - The sign-in slogan *"Dija ndërtohet bashkë."* is approved for now.
8. **Subjects and weekly hours** (27 Sep 2026). Every grade has **30 lessons a week** (6 a day × 5 days).

   | Subject | X | XI | XII |
   |---|:-:|:-:|:-:|
   | Gjuhë shqipe | 3 | 3 | 4 |
   | Gjuhë angleze | 2 | 2 | 2 |
   | Gjuhë gjermane | 2 | 2 | 1 |
   | Matematikë | 4 | 4 | 4 |
   | Kimi | 2 | 3 | 3 |
   | Biologji | 3 | 2 | 3 |
   | Fizikë | 2 | 3 | 3 |
   | Edukatë fizike | 2 | 2 | 2 |
   | Mësim zgjedhor | 2 | 2 | 2 |
   | Teknologji (TIK) | 2 | 1 | 2 |
   | Gjeografi | 2 | 2 | 2 |
   | Histori · Art figurativ · Muzikë | 2 · 1 · 1 | — | — |
   | Filozofi · Psikologji | — | 2 · 2 | — |
   | Astronomi | — | — | 2 |

   Filozofi and Psikologji are two subjects. The timetable confirms it: XI classes have 13 subjects.
9. **The official morning timetable** (*Orari i mësimit, Paradite, 2026/2027*, dated 21.09.2026; the photo is kept off the repository, its content is in `database/demo/`) confirms how lessons work:
   - every class has six lessons a day, Monday to Friday;
   - the printed seventh column is empty;
   - cells hold the teacher's number rather than a name;
   - each class keeps its room.

   The sheet gives no clock times, so the bell schedule of decision 4 stands.
10. **Teachers** (staff list 2026–2027). The school has 72 teachers, numbered 1–73. The number is the one in the timetable's cells.
    - Number 52 is empty. 74–76 are marked "mz", which means *Mësim zgjedhor* (the elective lessons); no teacher is named for them.
    - 53 is Besarta Ajeti (the timetable spells it "Besata").
    - A full teaching norm is **20 lessons a week**; part-time teachers have fewer (`teacher_profiles.weekly_norm`).
    - Subjects known so far: 26 (Enver Bajrami) teaches Matematikë in XII-1 and XII-2, and *Orientim në karrierë* in XII-1, XII-2, XII-5, XII-8, XII-9 and XII-10. That elective takes the place of *Mësim zgjedhor* in those classes (§7.3, decision 18), and in XII-1 and XII-2 its lessons are the two on Thursday.
11. **Daily duty** (*Kujdestaria e ditës*), from the bottom of the morning timetable. Each school day one teacher keeps watch in the hall (*Salla*) and two on each of the three floors. Some places are empty on the sheet. Every teacher on the morning roster teaches that morning.
12. **School details** (from the school's letterhead, 27 Sep 2026), in `settings`: Rruga “Fatmir Hasani” nr. 14, 70000 Ferizaj · +383 49 923 828 · imersion7@gmail.com · principal (*drejtori*) Bajram Rexhepi. They appear in the public site's top bar and footer.
13. **Git history is kept as it is.** The timetable photo removed from the repository stays in the history of earlier commits; the history is not rewritten.

### Design defaults (change any time)

- **Usernames.** Every account gets a generated username; the e-mail is optional. Login accepts either.
- **Marks.** 1–5 with a teacher-decided term grade; averages equally weighted until the school sets weights.
- **Shifts** (confirmed 27 Sep 2026): grade X attends the afternoon shift, XI and XII the morning shift.
- **Shift per class.** Each class belongs to one shift. If classes switch shifts during the year, the admin changes the class's shift and the lesson times follow automatically (§9.1).

### Still open

- **Which subject each teacher teaches** (number → subject). The school will send it (only 26 is known so far). Until then the real morning timetable is kept as teacher numbers (the timetable in numbers, §9.1), and the morning classes keep a demo timetable taught by demo teachers. Once the subjects are entered, the morning classes can be applied.
- **The afternoon timetable** (X-1…X-15, XI-8…XI-15), with its homeroom teachers and daily duty. The school will send it.
- **Credential delivery.** Printed slips work without any setup. Should the school also want them e-mailed, that needs the school's SMTP account.
- **The rest of the school's details** (founding year, about text, the principal's message, map, social media, higher-resolution photos) are left empty in the DB until provided. Nothing is invented.

### Out of scope for v1 (good candidates later)

Attendance (*mungesat*), parent accounts, e-mail notifications and e-mail password reset, a class materials library, PDF report cards, and messaging between users.
