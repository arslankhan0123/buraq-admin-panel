# Buraq — Admin Panel (Laravel 13 · PHP 8.4)

A role-based admin panel with a dark "AI" theme (teal → cyan gradients, glass cards, light/dark toggle).
One company, **one database**. Manage users, companies and sites, follow live locations on a map, and serve a mobile API.

## Roles and permissions

| Role | Access |
|---|---|
| `master_admin` (created by the seeder) | Everything, always. The only role that can create, edit or delete other master admins |
| `admin` | Everything, always (but cannot touch master admin accounts) |
| `manager` / `staff` | Only what an admin ticks in **Users → Add/Edit user → Permissions** |

Permissions are per module and action: Users, Companies, Sites (view / add / edit / delete), Live locations (view) and Forms and Reports (see below) and Settings (email SMTP). Granting any action also grants *view* of that module. Choosing a role pre-fills a sensible starting set.

A manager/staff user with **no permissions cannot sign in to the admin panel** — they can still sign in to the mobile app (API). Permissions are checked on every request, so revoking one takes effect immediately. Only admins can create or edit admin accounts, only a master admin can manage master admin accounts, and nobody can grant a permission they do not have themselves.

There is **no register route** — an admin (or a user allowed to add users) creates every account; login details are emailed.

## Dynamic forms and reports

**Forms** (sidebar → Forms → Build form): add inputs (text, long text, number, email, date, dropdown, multi-select, checkbox, file / image upload), mark them required, reorder them. People fill the form in the panel or in the mobile app; answers are kept under *Answers* and can be downloaded as CSV.

**Reports** (sidebar → Reports) come in two kinds:

- **Report form** (*Build report form*): works exactly like a form. You add inputs (with dropdowns that read live from Users, Companies or Sites, file uploads and so on); people fill it in and submit it as a report, in the panel or from the mobile app. Submitted reports are listed under *Answers*, can be opened one by one and downloaded as CSV.
- **Data report** (*Build data report*): pick what to report on (Users, Companies or Sites), tick the columns and add filters. Opening it shows a table that can be filtered and downloaded as CSV.

Uploaded files (max 10 MB; images, PDF, Office files, csv, txt, zip) are stored privately in `storage/app/private/dynamic/` and can only be downloaded from the Answers page by users with the *See submissions* permission. If uploads fail, raise `upload_max_filesize` and `post_max_size` in `php.ini` (PHP defaults to 2 MB).

**Dropdown options** come from either a list you type (`Label` or `value|Label`, one per line) or an **existing module**. Module dropdowns are read from the database every time the form is shown, so a user, company or site added tomorrow appears by itself. Only active records are listed unless you untick *Only active records*; old answers keep showing the record's current name.

To make another module available to dropdowns and reports, add it to `App\Support\Builder\Sources::definitions()`.

## Key features

- **Users** with roles, per-module permissions and active / inactive status; the last active admin and the last active master admin cannot be removed or demoted.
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

Upgrading an old multi-tenant development database? Rebuild it: `php artisan migrate:fresh --seed`.

## Useful commands

```bash
php artisan db:seed --class=MasterAdminSeeder   # (re)create the master admin
php artisan locations:prune --days=30           # delete old location history (scheduled daily)
php artisan test                                # feature tests
```

## Where things are

- `app/Http/Controllers/Admin/*` — the panel · `app/Http/Controllers/Api/*` — mobile API
- `app/Models/` — `User`, `Company`, `Site`, `Setting`, `UserLocation`, `ApiToken`
- `app/Support/AppMailer.php` — sends mail with the saved SMTP settings
- Permissions are Gates named `<module>.<action>` (e.g. `companies.edit`) defined from `User::MODULES`; routes use `can:` middleware
- `resources/views/` — Blade views · `public/css/buraq.css` — theme
