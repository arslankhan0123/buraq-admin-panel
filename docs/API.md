# Buraq Mobile API

Base URL: `https://your-domain.com/api` (local: `http://127.0.0.1:8000/api`)

All requests and responses are JSON. Send `Accept: application/json` on every request.

## How it works

- API users are the same people as the panel users (the `users` table). Any active user can use the API, even one with no admin-panel permissions.
- `POST /api/login` checks the email and password and returns a **Bearer token**.
- Send the token on every request: `Authorization: Bearer <token>`.
- Tokens last 90 days, and are revoked on logout or when the user changes their password on another device.

## Errors

| Status | Meaning | `code` |
|---|---|---|
| 401 | Missing / invalid / expired token, or wrong credentials | `unauthenticated`, `invalid_credentials` |
| 403 | User account is inactive | `user_inactive` |
| 404 | Record not found | |
| 422 | Validation error: `{ "message": "...", "errors": { "field": ["..."] } }` | |
| 429 | Too many login attempts | `too_many_attempts` |

Error shape: `{ "message": "Human readable text", "code": "machine_code" }`

---

## Authentication

### POST `/login`
```json
{ "email": "sara@example.com", "password": "secret", "device_name": "Pixel 8" }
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
    "user": { "id": 3, "name": "Sara", "email": "sara@example.com", "phone": null, "role": "staff", "role_label": "Staff", "status": "active" }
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

Admins and users with the *Live locations* permission see these on the **Live locations** page of the web panel (it refreshes every 5 seconds).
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
  -d email=sara@example.com -d password=secret | php -r 'echo json_decode(stream_get_contents(STDIN))->data->token;')

curl -H "Accept: application/json" -H "Authorization: Bearer $TOKEN" http://127.0.0.1:8000/api/sites
curl -X POST -H "Accept: application/json" -H "Authorization: Bearer $TOKEN" \
  -d latitude=31.5204 -d longitude=74.3587 http://127.0.0.1:8000/api/location
```

## Setup after pulling these changes

The app now uses a single database. On a development machine, rebuild it (this recreates every table and the admin user):

```bash
php artisan migrate:fresh --seed
```

Admin login stays `admin@buraq.test` / `Admin@12345` (or whatever `MASTER_ADMIN_*` is set to in `.env`).

Location history older than 30 days is deleted daily by `php artisan locations:prune` (needs the Laravel scheduler running, or run it from cron). Use `--days=N` to change the retention.
