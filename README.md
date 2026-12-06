# Barangay360

**Barangay Information System** — a complete, responsive web platform for barangay offices, built with plain PHP, MySQL/MariaDB and Bootstrap 5.

Barangay360 brings public information, resident self-service, staff operations and administrator controls into one secure application: resident records, certificate and service requests, document management, programs and beneficiaries, announcements, complaints, reports, activity logs and system settings.

> The bundled dataset is fictional demonstration data. Replace the demo accounts and reset the database before using the system with real resident information.

---

## Highlights

- **Public portal** — barangay profile, announcements, programs/projects and online service information.
- **Resident portal** — self-registration, profile management, certificate requests with attachments, request tracking, printable certificates, complaints and notifications.
- **Staff workspace** — resident records, request processing, document library, programs, beneficiaries, announcements and complaint handling.
- **Captain oversight** — operational dashboard plus approval authority for service requests.
- **Administrator tools** — user management, service types and certificate templates, barangay officials, reports/analytics, CSV exports, activity logs and system settings.
- **Professional government UI** — deep navy, white and soft-blue palette, responsive sidebar/topbar shell, cards, tables, badges, empty states and print-ready certificates.
- **Security built in** — hashed passwords, PDO prepared statements, CSRF protection, escaped output, secure sessions, server-side RBAC, upload validation, brute-force throttling and audit logging.

---

## Tech Stack

| Layer | Technology |
| --- | --- |
| Runtime | PHP 8.2+ (tested on PHP 8.3) |
| Database | MySQL 8 / MariaDB 10.4+ |
| Server | Apache 2.4 (XAMPP, WAMP or similar) |
| Frontend | Bootstrap 5, Bootstrap Icons, Chart.js, custom design system |
| Dependencies | None required — frontend assets are vendored locally; no Composer or npm step |

Required PHP extensions: `pdo_mysql`, `mbstring`, `fileinfo`, `openssl`.

---

## Quick Start (XAMPP)

1. Copy the `barangay360` folder into your web root:
   - XAMPP: `C:\xampp\htdocs\barangay360`
2. Start **Apache** and **MySQL** from the XAMPP Control Panel.
3. Open the installer:
   - `http://localhost/barangay360/database/install.php`
4. The installer creates the `barangay360` database, imports `database/schema.sql` and seeds the demonstration data.
5. Sign in at:
   - `http://localhost/barangay360/auth/login.php`

CLI alternative:

```bash
cd C:\xampp\htdocs\barangay360
C:\xampp\php\php.exe database/install.php
```

To rebuild the demo database from scratch (destructive):

```text
http://localhost/barangay360/database/install.php?reset=1
```

> `?reset=1` drops and recreates the application database. Never use it against real data.

### Manual database import

1. Create a database named `barangay360` with `utf8mb4` / `utf8mb4_unicode_ci`.
2. Import `database/schema.sql`.
3. Run `database/install.php` once (without `reset`) to create the demo accounts and sample records — it only seeds when the `users` table is empty.

---

## Demo Accounts

| Role | Email | Password | Portal |
| --- | --- | --- | --- |
| Administrator | `admin@barangay360.test` | `Admin@12345` | Admin workspace |
| Barangay Staff | `staff@barangay360.test` | `Staff@12345` | Admin workspace |
| Barangay Captain | `captain@barangay360.test` | `Captain@12345` | Admin workspace |
| Resident | `resident@barangay360.test` | `Resident@12345` | Resident portal |

Resident accounts are linked to resident records. Staff and captain accounts can process records and requests; only administrators and the captain can approve service requests.

---

## Configuration

Database credentials and runtime settings live in `config/`:

- `config/config.php` — application identity, base URL detection, timezone, session timeout, upload limits and error handling.
- `config/database.php` — database connection defaults.

Environment variables override the database defaults:

| Variable | Default |
| --- | --- |
| `B360_DB_HOST` | `127.0.0.1` |
| `B360_DB_PORT` | `3306` |
| `B360_DB_NAME` | `barangay360` |
| `B360_DB_USER` | `root` |
| `B360_DB_PASS` | *(empty)* |

For production:

- Set `APP_DEBUG` to `false` in `config/config.php`.
- Change every demo password or remove demo accounts.
- Use a dedicated MySQL user instead of `root`.
- Serve the site over HTTPS.
- Keep `uploads/` and `storage/` writable but outside version control.
- Point the web root at the project folder (or keep the sub-folder base URL detection intact).

The application auto-detects its base path, so it works both at `http://localhost/` and `http://localhost/barangay360/`.

---

## Modules & Workflows

### Service request lifecycle

```text
Pending → Under Review → Approved → Ready for Pickup → Released
                       ↘ Rejected
                       ↘ For Compliance
```

- Residents submit a request, choose a service and attach supporting documents.
- Staff review/process requests. Approval and certificate release are protected by role checks.
- A printable certificate is generated automatically when a request is approved.
- Residents are notified at every status change and can print released certificates.
- Residents can leave one feedback rating after release.

### Main areas

| Area | What it covers |
| --- | --- |
| Dashboard | Role-aware KPIs, recent activity, request/announcement summaries |
| Residents | Search, filter, paginate, create/update, verify, archive/restore |
| Service Requests | Triage, assignment, status history, certificates, attachments, feedback |
| Documents | Categorized records, file uploads, archive/restore, authenticated downloads |
| Programs & Projects | Schedules, budgets, statuses, beneficiaries |
| Announcements | Draft/publish workflow, public visibility, resident notifications |
| Complaints | Resident submissions, status handling, remarks and resolution |
| Reports | Date-filtered statistics, charts, service summaries and CSV exports |
| Users & Roles | Account creation, role assignment, password reset, activation |
| Activity Logs | Sign-ins, record changes, approvals and administrative actions |
| Settings | Barangay identity, officials' names, certificate defaults and contact details |

---

## Project Structure

```text
barangay360/
├── actions/           Form/action handlers (auth, residents, requests, documents, ...)
├── admin/             Staff and administrator workspace pages
├── resident/          Resident portal pages
├── auth/              Login and registration
├── config/            App and database configuration
├── database/          schema.sql + installer/seeder
├── includes/          Bootstrap, helpers, auth/RBAC, layouts and sidebars
├── assets/            CSS, JavaScript and vendored frontend libraries
├── uploads/           Resident photos, request attachments and documents
├── storage/           Runtime logs
├── index.php          Public home page
├── announcements.php  Public announcements
├── programs.php       Public programs/projects
└── download.php       Authenticated file download gateway
```

All pages load `includes/bootstrap.php`, which wires configuration, the database, helpers and authentication. Access control is enforced in both page guards and action handlers — hiding a button is never treated as security.

---

## Security Notes

- Passwords are stored with PHP `password_hash()` and verified with `password_verify()`.
- Database access uses PDO prepared statements throughout.
- All state-changing forms carry a CSRF token; tokens are verified server-side.
- Output is escaped with the shared `e()` helper.
- Session cookies are `HttpOnly`, `SameSite=Lax`, scoped to the application path, and sessions expire after 45 minutes of inactivity.
- Login attempts are rate-limited per account/IP.
- Uploads are extension/MIME/size validated and stored with randomized names. `.htaccess` rules prevent script execution inside `uploads/`.
- Sensitive folders (`config/`, `includes/`, `storage/`, raw SQL files) are blocked from direct web access by `.htaccess`.
- Activity logging records sign-ins and key record changes with user and IP context.

If you deploy behind Nginx, replicate the `.htaccess` protections in your server configuration.

---

## Troubleshooting

**“Database setup required” screen**  
Start MySQL, confirm the credentials in `config/database.php` (or the `B360_DB_*` environment variables), then run `database/install.php`.

**403 when opening a `config/`, `includes/` or `storage/` file**  
This is expected. Those folders are intentionally blocked from direct browsing.

**Uploads fail**  
Ensure `uploads/` exists and is writable by Apache/PHP. Check the PHP upload limits (`upload_max_filesize`, `post_max_size`) if files above the configured limit are rejected.

**Login loops or “security token is invalid”**  
Confirm cookies are enabled for `localhost`, then clear the site cookies and sign in again. The CSRF token is regenerated after login.

**Charts or icons look unstyled**  
Confirm that `assets/vendor/` was copied with the project and that Apache can serve the folder. No CDN is required.

**Reset the demo**  
Run `database/install.php?reset=1` from the browser or `php database/install.php --reset` from the CLI.

---

## Verification Checklist

The implemented flows have been smoke-tested against a local XAMPP stack:

- Public pages, login and resident registration
- Resident profile/account updates and password change
- Request submission with attachment upload and feedback
- Complaint submission and status updates
- Staff/captain/admin role restrictions
- Full request workflow and certificate printing
- Document upload/download, announcements, programs and beneficiaries
- User management, service types, officials, settings and activity logs
- Report charts and CSV exports
- Responsive layout, print styles and protected upload/configuration folders

---

## License & Usage

Built as a demonstration Barangay Information System for educational and local-government use. Review and harden the configuration before production deployment.
