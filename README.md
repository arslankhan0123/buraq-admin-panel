# Buraq — Multi-tenant Admin Panel (Laravel 13 · PHP 8.4)

A role-based, multi-tenant admin panel with a dark "AI" theme (violet → cyan gradients, glass cards, light/dark toggle).
Every tenant gets **its own database**.

## Roles

| Who | Where they log in | What they can do |
|---|---|---|
| **Master admin** (created by seeder) | `/login` → `/admin` | Create / edit / suspend / delete tenants, manage subscription plans, renew subscriptions, resend login details |
| **Tenant owner** | `/login` → `/app` | Manage users, companies, sites, profile, password and SMTP settings (within plan limits) |
| **Tenant users** (created by the tenant) | `/login` → `/app` | `admin`: everything · `manager`: companies & sites · `staff`: view only |

There is **no register route** — accounts are only created by the master admin (tenants) or by a tenant (its users).
One login form serves everyone, so each email must be unique across the platform.

## Key features

- **Database per tenant**: creating a tenant creates `buraq_tenant_<workspace-id>` and runs the tenant migrations (`database/migrations/tenant`). Deleting a tenant drops it.
- **Subscriptions**: plans limit users / companies / sites and switch features on/off (custom SMTP, team roles, staff login, analytics, priority support). Expired or suspended tenants are locked out until renewed.
- **Credential emails**: when a tenant is created or updated, its login email + password are emailed automatically. Tenant users also get their login by email — sent through the tenant's own SMTP when configured.
- **Tenant settings**: profile, password, SMTP (password stored encrypted) with a "send test email" button.
- Landing page with an **Admin Panel Login** button → login → the right dashboard.

## Setup

Requirements: PHP 8.4, Composer, MySQL 8 / MariaDB (or PostgreSQL). No Node build is needed — CSS/JS are plain files in `public/`.

```bash
composer install
cp .env.example .env
php artisan key:generate
```

Edit `.env`:

```dotenv
APP_NAME=Buraq
APP_URL=http://localhost:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=buraq_central      # central (master) database
DB_USERNAME=root               # must be allowed to CREATE / DROP DATABASE
DB_PASSWORD=

MASTER_ADMIN_EMAIL=admin@buraq.test
MASTER_ADMIN_PASSWORD=Admin@12345

MAIL_MAILER=smtp               # platform mailer used for tenant credential emails
MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS=no-reply@yourdomain.com
```

Then:

```bash
php artisan migrate --seed      # central tables + master admin + 3 demo plans
php artisan serve
```

Open http://localhost:8000 → **Admin Panel Login** → sign in with the master admin from `.env`
(default `admin@buraq.test` / `Admin@12345` — change it under *My profile*).

> For a quick local try without MySQL you can keep `DB_CONNECTION=sqlite`; tenant databases are then
> created as files in `database/tenants/`.

## Useful commands

```bash
php artisan db:seed --class=MasterAdminSeeder   # (re)create the master admin
php artisan tenants:migrate                     # run new tenant migrations on every tenant DB
php artisan tenants:migrate --tenant=acme       # one tenant
php artisan test                                # feature tests
```

## Where things are

- `app/Support/Tenancy/` — `TenantDatabaseManager` (create / migrate / connect / drop), `TenantService`, `TenantContext`, `TenantMailer`
- `app/Http/Middleware/InitializeTenancy.php` — connects the signed-in tenant's DB, checks status & subscription
- `app/Http/Controllers/Admin/*` — master admin panel · `app/Http/Controllers/Tenant/*` — tenant panel
- `database/migrations/` — central DB · `database/migrations/tenant/` — every tenant DB
- `resources/views/` — Blade views · `public/css/buraq.css` — theme
