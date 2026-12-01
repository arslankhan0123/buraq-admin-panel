# Buraq Mobile API

Base URL: `https://your-domain.com/api` (local: `http://127.0.0.1:8000/api`)

All requests and responses are JSON. Send `Accept: application/json` on every request.

## How it works

- Tenant users live in **their own tenant's database** (`users` table).
- `POST /api/login` finds which tenant the email belongs to, checks the password against that tenant's database, and returns a **Bearer token**.
- The token is bound to that one tenant. Every later request is automatically connected to that tenant's database only, so a user can never see another tenant's data.
- Send the token on every request: `Authorization: Bearer <token>`.
- Tokens last 90 days, and are revoked on logout or when the user changes their password on another device.

## Errors

| Status | Meaning | `code` |
|---|---|---|
| 401 | Missing / invalid / expired token, or wrong credentials | `unauthenticated`, `invalid_credentials` |
| 402 | The tenant's subscription has expired | `subscription_expired` |
| 403 | Workspace suspended, user inactive, or the plan has no user logins | `tenant_suspended`, `user_inactive`, `feature_unavailable` |
| 404 | Record not found (in this tenant) | |
| 422 | Validation error: `{ "message": "...", "errors": { "field": ["..."] } }` | |
| 429 | Too many login attempts | `too_many_attempts` |

Error shape: `{ "message": "Human readable text", "code": "machine_code" }`

---

## Authentication

### POST `/login`
```json
{ "email": "sara@acme.com", "password": "secret", "device_name": "Pixel 8" }
```
`device_name` is optional.

Response `200`:
```json
{
  "message": "Signed in.",
  "data": {
    "token": "12|Xk3...",
    "token_type": "Bearer",
    "expires_at": "2027-03-02T03:00:00+00:00",
    "user": { "id": 3, "name": "Sara", "email": "sara@acme.com", "phone": null, "role": "staff", "role_label": "Staff", "status": "active",
              "tenant": { "id": 1, "name": "Acme Ltd", "slug": "acme" } }
  }
}
```

### POST `/logout`
Revokes the current token. Send `{ "all_devices": true }` to revoke every token of this user.

---

## Profile

### GET `/profile`
Returns `{ "data": { ...user } }`.

### PUT `/profile`
Any of: `name`, `email`, `phone`. Email must be unique across the whole system (it is the login).
Returns `{ "message": "Profile updated.", "data": { ...user } }`.

### PUT `/profile/password`
```json
{ "current_password": "old", "password": "new-password", "password_confirmation": "new-password" }
```
Minimum 8 characters. All other devices are signed out.

---

## Companies

### GET `/companies`
Query: `search` (name / email / city), `status`, `per_page` (1-100, default 20), `page`.

```json
{
  "data": [ { "id": 1, "name": "Acme Steel", "email": null, "phone": null, "registration_no": null,
              "address": null, "city": "Lahore", "country": "Pakistan", "status": "active",
              "sites_count": 2, "created_at": "..." } ],
  "links": { "first": "...", "last": "...", "prev": null, "next": "..." },
  "meta": { "current_page": 1, "last_page": 1, "per_page": 20, "total": 1 }
}
```

### GET `/companies/{id}`
Same fields plus a `sites` array.

## Sites

### GET `/sites`
Query: `search` (name / code / city), `company_id`, `status`, `per_page`, `page`.

```json
{ "data": [ { "id": 5, "company_id": 1, "company": { "id": 1, "name": "Acme Steel" }, "name": "Plant 1", "code": "P1",
              "address": null, "city": "Lahore", "contact_person": null, "contact_phone": null, "status": "active", "created_at": "..." } ],
  "links": {}, "meta": {} }
```

### GET `/sites/{id}`
Returns `{ "data": { ...site } }`.

---

## Live location

The tenant's admins, managers and owner see these on the **Live locations** page of the web panel (refreshes every 10 seconds).
A user shows as **online** if their last ping is less than 5 minutes old.

### POST `/location`
Send this every 10-30 seconds while the user is on duty.
```json
{
  "latitude": 31.5204,
  "longitude": 74.3587,
  "accuracy": 12.5,
  "speed": 3.2,
  "heading": 90,
  "battery": 80,
  "recorded_at": "2026-12-02T03:15:00+05:00"
}
```
Only `latitude` (-90..90) and `longitude` (-180..180) are required. `speed` is in **metres/second**, `accuracy` in metres, `recorded_at` is the device time (defaults to now).
Returns `201` with the saved point.

### POST `/location/batch`
For points collected while the phone was offline (max 200 per request):
```json
{ "locations": [ { "latitude": 31.53, "longitude": 74.36, "recorded_at": "2026-12-02T03:10:00+05:00" } ] }
```
Returns `201` `{ "data": { "saved": 1 } }`.

### GET `/location/latest`
The signed-in user's last known position (`data` is `null` if none yet).

---

## Quick test with curl

```bash
TOKEN=$(curl -s -X POST http://127.0.0.1:8000/api/login -H "Accept: application/json" \
  -d email=sara@acme.com -d password=secret | php -r 'echo json_decode(stream_get_contents(STDIN))->data->token;')

curl -H "Accept: application/json" -H "Authorization: Bearer $TOKEN" http://127.0.0.1:8000/api/sites
curl -X POST -H "Accept: application/json" -H "Authorization: Bearer $TOKEN" \
  -d latitude=31.5204 -d longitude=74.3587 http://127.0.0.1:8000/api/location
```

## Setup after pulling these changes

```bash
php artisan migrate           # central: api_tokens table + single Unlimited plan
php artisan tenants:migrate   # every tenant database: user_locations table
```

Location history older than 30 days is deleted daily by `php artisan locations:prune` (needs the Laravel scheduler running, or run it from cron). Use `--days=N` to change the retention.
