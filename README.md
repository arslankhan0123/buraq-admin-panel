# Buraq — Admin Panel (Laravel 13 · PHP 8.4)

A role-based admin panel with a dark "AI" theme (teal → cyan gradients, glass cards, light/dark toggle).
One company, **one database**. Manage users, companies and sites, follow live locations on a map, and serve a mobile API.

## Roles and permissions

A fresh install has exactly one role, **`master_admin`** (made by the seeder). It can do everything and cannot be edited or deleted. Other roles are only **labels** (Supervisor, Accountant, ...) made under **Roles → Add role**.

**Permissions are set per user**: open **Users → Add / Edit user**, pick a role and tick what that person may do on the **Permissions** tab. Two users with the same role can have different permissions.

Permissions are per module and action: Users, Roles, Companies, Sites (view / add / edit / delete), Live locations (view), Forms and Reports (see below) and Settings (email SMTP). Granting any action also grants *view* of that module.

A user with **no permissions cannot sign in to the admin panel**; they can still sign in to the mobile app. **The mobile API has no permissions**: any active user who is signed in can use every endpoint. Panel permissions are checked on every request, so changing them takes effect immediately. Only a master admin can create or edit master admin accounts, nobody can tick a permission they do not have themselves, and nobody can manage a user who can do more than they can.

(Upgrading an older install: `php artisan migrate` turns the admin / manager / staff setups already in use into role labels and keeps every user's permissions.)

There is **no register route** — an admin (or a user allowed to add users) creates every account; login details are emailed.

## Employee profile

**Users → the person icon** opens the profile in 8 tabs: Overview, Worker Info, Bank Details, Trades & Safety, Availability, Office Use, Tools & PPE and History. It needs the *Employee profile* permission; *Bank Details* and *Office Use* each need their own permission as well. Account number and SIN are stored encrypted and only shown masked. Bank changes stay *Pending verification* until somebody marks them verified. Employees fill in the same form in the app (`GET /api/profile/show` and `/form`, `POST /api/profile/update`). **Settings → Profile API** sets per tab, section and field whether the app shows it and whether the employee may change it. The tabs and fields are defined in `App\Support\EmployeeProfileSections`.

## Dynamic forms and reports

**Forms** (sidebar → Forms → Build form): add inputs (text, long text, number, email, date, dropdown, multi-select, checkbox, file / image upload), mark them required, reorder them. People fill the form in the panel or in the mobile app; answers are kept under *Answers* and can be downloaded as CSV.

**Reports** (sidebar → Reports) come in two kinds:

- **Report form** (*Build report form*): works exactly like a form. You add inputs (with dropdowns that read live from Users, Companies or Sites, file uploads and so on); people fill it in and submit it as a report, in the panel or from the mobile app. Submitted reports are listed under *Answers*, can be opened one by one and downloaded as CSV.
- **Data report** (*Build data report*): pick what to report on (Users, Companies or Sites), tick the columns and add filters. Opening it shows a table that can be filtered and downloaded as CSV.

An input of type **Multiple entries (table)** lets the person add as many rows as needed, each with the columns you define (text, long text, number, date, time, dropdown), for example a time range and a summary for every patrol. Answers show the rows as a table; the app sends them as `data[key][0][column]` or a JSON list. A file input can be set to **single** or **multiple** files (up to 10 per answer); the mobile app sends many files as `data[key][]`. Uploaded files (max 10 MB each; images, PDF, Office files, csv, txt, zip) are stored privately in `storage/app/private/dynamic/` and can only be downloaded from the Answers page by users with the *See submissions* permission. If uploads fail, raise `upload_max_filesize` and `post_max_size` in `php.ini` (PHP defaults to 2 MB).

**Approval**: set *Approval* to *Needs approval* on a form or report form. Every answer then waits as *Pending* until a user who can see the submissions (*See submissions* permission) approves or denies it under *Answers*. An input can be marked *The approver, while approving*: the person submitting never sees it. The decision, who took it, when, and a note are always saved.

**Dropdown options** come from either a list you type (`Label` or `value|Label`, one per line) or an **existing module**. Module dropdowns are read from the database every time the form is shown, so a user, company or site added tomorrow appears by itself. Only active records are listed unless you untick *Only active records*; old answers keep showing the record's current name.

To make another module available to dropdowns and reports, add it to `App\Support\Builder\Sources::definitions()`.

## Key features

- **Users** with a role label, their own permissions and active / inactive status, and a **Roles** page for the labels; the last active master admin cannot be removed or demoted.
- **Companies and sites**, no limits.
- **Live locations** — users post their position from the mobile app, admins/managers see them on a map (`/admin/locations`).
- **Forms and reports** you build yourself, with dropdowns that read live from your modules.
- **API documentation page** at `/api/documentation` (endpoints, parameters, curl examples, sample responses, Postman download). Hide it in production with `API_DOCS_ENABLED=false` in `.env`.
- **Mobile API** — token login, profile, companies, sites, location, forms and reports. See `docs/API.md` and `docs/Buraq-API.postman_collection.json`.
- **Email** — login details are sent with the SMTP saved under *Settings → Email (SMTP)* (password stored encrypted), or with the mailer from `.env` when none is saved.

## Setup

Requirements: PHP 8.4, Composer, MySQL 8 / MariaDB (or SQLite). No Node build is needed.

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Edit the `DB_*` and `MAIL_*` values in `.env`, then:

```bash
php artisan migrate --seed
php artisan serve
```

Open http://localhost:8000 → **Admin Panel Login**. The seeder creates the master admin (role `master_admin`) from `.env`
(default `admin@buraq.test` / `Admin@12345`; change it under *Settings → Profile & security*).

Upgrading an old multi-tenant development database? Rebuild it with `php artisan migrate:fresh --seed`. Note: destructive commands (`migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`) are blocked by default; to run one on purpose set `ALLOW_DESTRUCTIVE_DB_COMMANDS=true` in `.env`, run it, then remove the line.

## Useful commands

```bash
php artisan db:seed --class=MasterAdminSeeder   # (re)create the master admin
php artisan locations:prune --days=365          # delete location history older than 365 days (never runs by itself)
php artisan test                                # feature tests
```

## Where things are

- `app/Http/Controllers/Admin/*` — the panel · `app/Http/Controllers/Api/*` — mobile API
- `app/Models/` — `User`, `Role`, `Company`, `Site`, `Setting`, `UserLocation`, `ApiToken`
- `app/Support/AppMailer.php` — sends mail with the saved SMTP settings
- Permissions are Gates named `<module>.<action>` (e.g. `companies.edit`) defined from `User::MODULES` and read from the user's own `permissions`; routes use `can:` middleware
- `resources/views/` — Blade views · `public/css/buraq.css` — theme
