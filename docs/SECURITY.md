# Security

The security review (T21): how the portal protects its people and its data, checked against the OWASP Top 10 (2021), what the review tested, what it found, and what the live server must add. Reviewed on **3 December 2026**.

## 1. How it is built

- **Only `public/` is served.** Every request goes through `public/index.php`. `app/`, `config/`, `database/`, `storage/`, `tests/` and `docs/` cannot be reached from a browser.
- **Who may do what is decided in two places:**
  - the route group: `auth`, then `password.changed`, then `role:…`, in `app/routes.php`;
  - a policy for every ID taken from an address: someone else's record gives 404, never a hint that it exists.
- **Every POST is checked for the form's token.** The router adds the check to every non-GET route by itself. Nothing changes on a GET; a GET to a POST-only address gives 405.
- **SQL lives only in `app/Models`, as prepared statements.** PDO uses native prepares, and errors throw exceptions. Column names and `ORDER BY` come only from fixed lists. In searches, `%` and `_` are escaped, so they match only themselves.
- **Every value is escaped on output** with `e()`. Texts people write are shown through `PostFormatter` and `PlainText`, which escape first and only then read paragraphs and links. Raw HTML is never stored.
- **The browser's own defences are switched on:**
  - a Content-Security-Policy with a nonce per request: no `unsafe-inline` or `unsafe-eval`, scripts and styles from the site only;
  - no framing (`frame-ancestors 'none'`, `X-Frame-Options: DENY`);
  - `nosniff`, a referrer policy, a permissions policy, and `Cross-Origin-Opener-Policy`;
  - HSTS over HTTPS;
  - pages seen while signed in are never stored (`Cache-Control: no-store`).
- **Sessions:**
  - the cookie is `HttpOnly`, `SameSite=Lax`, and `Secure` over HTTPS;
  - signing in gives a new session ID and a new form token;
  - a session ends after 60 minutes idle and 12 hours in all;
  - signing out is a POST.
- **Passwords:**
  - stored with `password_hash` and rehashed as PHP's default improves;
  - a password policy;
  - temporary passwords from the login slips must be changed at the first sign-in, and slips live only in the issuing administrator's session;
  - a wrong sign-in gets one general message, and repeated attempts are slowed down.
- **Files:**
  - homework files are checked by extension **and** content and stored under random names in `storage/`, outside the web root;
  - they are served only after the same policy check as their page, always as a download with `nosniff`;
  - news photos are images, checked by their content;
  - nothing in `public/uploads/` can run.
- **The record:** the activity log records every change, who made it and from which network. Failed sign-ins are recorded. Errors go to `storage/logs/`. Passwords are never logged.

## 2. The OWASP Top 10, one by one

| Risk | What protects the portal | How it is checked |
|---|---|---|
| **A01 Broken access control** | Role guards on route groups, a policy for every ID (404), the form token on every POST, GET never changes anything | `security_test` (179 routes, as a guest and each role; every `/admin`, `/mesimdhenesi`, `/nxenesi` route bound to its role; only the public pages open), the ownership checks in every feature suite |
| **A02 Cryptographic failures** | `password_hash` (bcrypt), `random_bytes` for tokens and file names, HTTPS with HSTS and `Secure` cookies on the live server, slip passwords never stored in plain text | `auth_test`, `users_test` (a slip's password is never in the log), the live server (§5) |
| **A03 Injection** | Prepared statements only, identifiers from fixed lists, `LIKE` wildcards escaped; output escaped everywhere, the CSP | Code review (no value is ever concatenated into SQL), `%` searches in `admin_test`, hostile text on 81 pages in `security_test` |
| **A04 Insecure design** | Sign-in throttling; the contact form's honeypot and limits (5 in 10 minutes, 20 a day per network); confirmation before deleting; the last active administrator cannot be removed | `auth_test`, `site_test`, `users_test`, checked by hand (TESTING §4) |
| **A05 Security misconfiguration** | Development tools only in development; the production error page shows nothing; no directory listings; private folders refused; `public/uploads/` cannot run scripts; the headers above | `security_test` (no `/_sistemi` or `/_stilet` in production, private paths, the 404 page), `news_test` (a script among the photos never runs), the live server (§5) |
| **A06 Vulnerable components** | No third-party PHP or JavaScript at all; only PHP, MariaDB and Apache, kept up to date on the server | §5 |
| **A07 Identification and authentication failures** | General sign-in errors, throttling, a new session ID at sign-in, idle and absolute timeouts, POST-only sign-out, temporary passwords changed at once, a password policy | `auth_test`, `security_test` |
| **A08 Software and data integrity failures** | No `unserialize`, `eval` or shell calls; no remote code; uploads checked by their content | Code review, `assignments_test`, `submissions_test`, `news_test`, `security_test` |
| **A09 Logging and monitoring failures** | The activity log (who, what, when, from where), failed sign-ins, the error log, and *Aktiviteti* to read them | `admin_test`, every suite's logging checks |
| **A10 Server-side request forgery** | The server never fetches an address someone gives it; links are only shown, and only `http(s)` | Code review, `admin_test` (`javascript:` and `ftp:` refused) |

## 3. What the review tested

`tests/security_test.sh` (315 checks):

1. **Who reaches every route.** Every one of the 179 routes the live server has (the 183 in development, minus 4 development tools), requested as a guest, a student, a teacher and an administrator:
   - the guest is sent to sign in;
   - the right role reaches the page, and an unknown ID gives 404, never an error;
   - every other role gets 403;
   - every POST without the form's token is refused, and the other roles' POSTs are refused even with a valid token.

   It also checks that only the public pages need no sign-in, and that the live server has no development tools.
2. **Hostile text.** A string made to break out of the page (`T21<x-t21>"data-t21="1`) is put in every field a person can type:
   - people's names, a teacher's title, a subject, a category of mark, the school year, a class's stream, a duty post, a news section;
   - a post, an announcement, an assignment and what was handed in, the teacher's comment, a test, a mark's title and comment, a notification;
   - a question, a link, a contact message, a log entry;
   - every detail of the school, and the web addresses.

   81 pages of the four roles show it 4 to 106 times each, always as text, never as markup or as an attribute.
3. **Uploads:**
   - a script, a `.pdf.php`, a `.phtml` and an `.htaccess` are refused, and nothing is stored;
   - a name that climbs folders keeps only its last part and is stored under a random name in `storage/`;
   - a name with a right-to-left override is stored without it;
   - the download is an attachment, `nosniff` and never stored by the browser;
   - the stored file cannot be opened from a browser.
4. **Headers and the session:**
   - the headers listed above, and no `X-Powered-By`;
   - the session cookie, and a new session ID at sign-in;
   - signing out by GET gives 405, and the old session is gone after signing out;
   - `app/`, `config/` (including `config.local.php`), `storage/logs/`, `database/`, `tests/`, `docs/` and `.git/` cannot be read, and folders are not listed;
   - the 404 page shows no server path or stack trace.

## 4. Findings

The review found **no vulnerability in the code**:
- every route is guarded as intended;
- no hostile text came out as markup;
- no value reaches SQL unbound;
- uploads, sessions and headers behave as designed.

What remains is the live server's configuration (§5), part of the launch in T23.

## 5. What the live server must add (T23)

- **HTTPS** with a valid certificate. HSTS and `Secure` cookies switch on by themselves over HTTPS.
- **`app.url`** set to the school's address, so printed slips and shared links never take their address from the request.
- **`app.env = production`**: no development tools, no error details.
- **Apache:**
  - `ServerTokens Prod` and `ServerSignature Off`, so the version is not announced (the development XAMPP sends `Apache/2.4.58 (Win64) OpenSSL/3.1.3 PHP/8.2.12`);
  - `TraceEnable Off`;
  - the document root at `public/`.
- **PHP:** `expose_php = Off`, `display_errors = Off`, `log_errors = On`, and `session.cookie_secure` coming from the HTTPS check that is already in place.
- **The database:** a dedicated user with only the privileges the portal needs, not `root`.
- **Files:** `storage/` writable by the web server and readable by nobody else. Backups kept off the server.
- **Updates:** PHP, MariaDB and Apache kept current.
