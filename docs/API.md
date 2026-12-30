# Buraq Mobile API

Base URL: `https://your-domain.com/api` (local: `http://127.0.0.1:8000/api`)

All requests and responses are JSON. Send `Accept: application/json` on every request.

## How it works

- API users are the same people as the panel users (the `users` table). Any active user who is signed in can use every endpoint: the API has no permissions or roles (those only control the admin panel).
- `POST /api/login` checks the email and password and returns a **Bearer token**.
- Send the token on every request: `Authorization: Bearer <token>`.
- Tokens last 90 days, and are revoked on logout or when the user changes their password on another device.

## Response format

**Every** response has the same three parts:

```json
{ "status": "Success", "message": "Companies fetched.", "data": { ... } }
```

- `status`: `"Success"` or `"Error"`.
- `message`: a short human-readable sentence you can show to the user.
- `data`: the result as an object named after the module. A list has `count`, the list (`companies`, `sites`, `forms`, `reports`, `rows`) and, when paged, `pagination`. A single record sits under its own name (`company`, `site`, `user`, `form`, `report`, `location`). It is `{}` when there is nothing to return.

List example:
```json
{ "status": "Success", "message": "Sites fetched.",
  "data": { "count": 1, "sites": [ { "id": 5, "name": "Plant 1" } ],
            "pagination": { "current_page": 1, "last_page": 1, "per_page": 20, "total": 1 } } }
```

Errors have no `data`:
```json
{ "status": "Error", "message": "Unauthenticated. Please sign in again.", "code": "unauthenticated" }
```
Validation errors (422) also carry `errors`, keyed by field: `{ "status": "Error", "message": "The email field is required.", "code": "validation_failed", "errors": { "email": ["The email field is required."] } }`.

| HTTP | Meaning | `code` |
|---|---|---|
| 401 | Missing / invalid / expired token, or wrong credentials | `unauthenticated`, `invalid_credentials` |
| 403 | Inactive account | `user_inactive` |
| 404 | Not found | `not_found` |
| 422 | Validation error | `validation_failed` |
| 429 | Too many attempts / requests | `too_many_attempts`, `too_many_requests` |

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
  "status": "Success",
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

Four endpoints. The profile has the same tabs, sections and fields as **Users → Employee profile** in the admin panel. **Settings → Profile API** decides which of them the app gets and which it may change: a tab, section or field that is switched off is missing from the replies, and sending it anyway only lists it in `ignored_fields`. So draw what the reply contains and do not hard-code fields.

### GET `/profile/show`
For looking at the profile. `data.profile.tabs` > `sections` > `fields` with `key`, `label` and a readable `value` (`null` when empty). `certificates`, `items` and `history` have `rows` instead of `fields`.

### GET `/profile/form`
For editing. `data.form.tabs` > `sections` > `fields`. Each field has `key`, `label`, `type` (`text`, `email`, `number`, `date`, `textarea`, `select`, `tags`, `file`), `required`, `editable`, `sensitive`, `options`, its saved `value`, and `name`: the input name to send it back with, e.g. `bankDetails[account_number]`. *Project*, *Supervisor* and *Approved by* are selects read live from the panel (active sites; active users without master admins): show the option's `label`, send its `value` (the id).

| Tab | Sections |
|---|---|
| `workerInfo` | `personal`, `emergency`, `account` (plus `more` for columns added to the table later) |
| `bankDetails` | `banking` |
| `tradesSafety` | `trade`, `approvals`, `certificates` (list) |
| `availability` | `availability` |
| `officeUse` | `office`, `eligibility`, `licenses`, `offer` |
| `toolsPpe` | `items` (list) |

- `editable: false` (employee ID, role, crew, work eligibility status, and whatever is set to *View only* in the settings): show it, the office changes it.
- `sensitive: true` (institution, transit and account number, SIN): the value is masked, e.g. `•••• 4821`.
- A `file` value is `{ "url", "extension" }`. Open the `url` with the same Bearer token.

### POST `/profile/update`
Saves all tabs in one request. Group the values by tab. In form-data the same field is `bankDetails[account_number]`.
```json
{
  "workerInfo": { "first_name": "Muhammad", "city": "Calgary" },
  "bankDetails": { "bank_name": "Sample Bank", "account_number": "000000004821" },
  "tradesSafety": { "primary_trade": "Carpenter", "skills": ["Framing", "Formwork"] },
  "availability": { "availability_mon": "available", "availability_sun": "off" },
  "officeUse": { "job_position": "Apprentice carpenter" }
}
```
- **Missing, `null` or empty values keep what is stored.** To empty a field on purpose: `"clear_fields": ["dob"]` (not for required fields).
- A masked value that is sent back is ignored. Changed bank details wait for verification.
- Files: `multipart/form-data` e.g. `bankDetails[void_cheque_file]`; `bankDetails[remove_void_cheque_file]=1` deletes a stored one.
- New certificates: `tradesSafety[certificates][0][name]`, `tradesSafety[certificates][0][file]`, optional `issued_on`, `expires_on`.
- `toolsPpe[acknowledge_items][0]`: ids of issued tools the employee signs for.
- One wrong value gives `422` and nothing is saved. Errors have the same path, e.g. `errors["bankDetails.account_number"]`.

`data`: `updated_fields`, `ignored_fields` (read-only or unknown keys) and the new `form`.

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
  "status": "Success", "message": "Companies fetched.",
  "data": {
    "count": 1,
    "companies": [ { "id": 1, "name": "Acme Steel", "email": null, "phone": null, "registration_no": null,
                     "address": null, "city": "Lahore", "country": "Pakistan", "status": "active",
                     "sites_count": 2, "created_at": "..." } ],
    "pagination": { "current_page": 1, "last_page": 1, "per_page": 20, "total": 1 }
  }
}
```

### GET `/companies/{id}`
`data.company`: same fields plus a `sites` array.

## Sites

### GET `/sites`
Query: `search` (name / code / city), `company_id`, `status`, `per_page`, `page`.

```json
{ "status": "Success", "message": "Sites fetched.",
  "data": { "count": 1,
            "sites": [ { "id": 5, "company_id": 1, "company": { "id": 1, "name": "Acme Steel" }, "name": "Plant 1", "code": "P1",
                         "address": null, "city": "Lahore", "contact_person": null, "contact_phone": null, "status": "active", "created_at": "..." } ],
            "pagination": { "current_page": 1, "last_page": 1, "per_page": 20, "total": 1 } } }
```

### GET `/sites/{id}`
Returns `data.site`.

---

## Forms (dynamic)

Forms are built in the admin panel (**Forms**).

### GET `/forms`
Active forms: `data.count` and `data.forms` (`id`, `type`, `name`, `description`, `kind`, `needs_approval`).

### GET `/forms/{id}`
The form with its inputs under `data.form`:

```json
{ "status": "Success", "message": "Form fetched.", "data": { "form": { "id": 3, "name": "Site visit", "fields": [
  { "key": "assignee", "label": "Assign to", "type": "select", "required": true,
    "placeholder": null, "help": null,
    "options": [ { "value": "1", "label": "Sara" }, { "value": "2", "label": "Ali" } ] },
  { "key": "note", "label": "Note", "type": "text", "required": false, "options": null }
] } } }
```

Input types: `text`, `textarea`, `number`, `email`, `date`, `select`, `multiselect`, `checkbox`, `file`, `group`.
Dropdown `options` are read from the database on **every request**: when a dropdown reads from a module (users, companies, sites), a record added later appears without changing the form.

### POST `/forms/{id}/submissions`
Body: `{ "data": { "<key>": value } }`. Dropdowns take the option `value`, multi-select an array of values, checkbox `true`/`false`.
For a `file` input send the request as `multipart/form-data` (jpg, png, gif, webp, pdf, doc/docx, xls/xlsx, csv, txt, zip; max 10 MB each). The field description has `"multiple": false|true`:
- `multiple: false` → one file, part name `data[<key>]`.
- `multiple: true` → up to 10 files, repeat the part name `data[<key>][]` once per file (a single file is accepted too). Each file is checked on its own; errors come back as `errors["data.<key>.0"]`, `data.<key>.1`, …
A `group` input (a table of entries, e.g. one row per patrol) lists its `columns` (`key`, `label`, `type` text / textarea / number / date / time / select, `required`, `options`). Send a list of entries, as JSON
`{"data": {"patrol_entries": [{"time_range": "19:00-20:00", "summary": "patrol completed"}, {"time_range": "20:00-21:00"}]}}`
or as form-data `data[patrol_entries][0][time_range]`, `data[patrol_entries][0][summary]`, `data[patrol_entries][1][time_range]`, ... (up to 100 entries when `multiple` is `true`; only one entry when `multiple` is `false`; `time` columns as `HH:MM`). Completely empty entries are ignored; a required group needs at least one entry. Cell errors come back as `errors["data.patrol_entries.0.time_range"]`.

`201` on success (`data.submission.id` and `status`); `422` with `errors["data.<key>"]` when something is missing or not an allowed option.

When the form has `needs_approval: true`, the answer starts as `"status": "pending"` and is approved or denied in the admin panel. Inputs meant for the approver are not listed in `fields`, and are ignored if sent.

### GET `/forms/{id}/submissions?status=pending&per_page=25`
The signed-in user's own answers, newest first: `data.submissions` with `id`, `status` (`pending`, `approved`, `denied`, or `null` when no approval is needed), `submitted_at`, `reviewed_by`, `reviewed_at`, `review_note`, `answers` and `approver_answers` (lists of `key`, `label`, `value` as text), plus `pagination`. `/reports/{id}/submissions` does the same for a report form.

## Reports (dynamic)

A report has a `kind`:

- **`fill`**: a report form. The user fills it in and submits it, exactly like a form.
- **`data`**: a report that lists records. It is run with filters.

### GET `/reports`
`data.count` and `data.reports` (`id`, `type`, `name`, `description`, `kind`).

### GET `/reports/{id}`
`data.report` with `kind` and `fields`. For a `fill` report the fields are the inputs (same types and live dropdown options as a form). For a `data` report they are the filters.

### POST `/reports/{id}/submissions`  (kind `fill`)
Same body as a form: `data[KEY]` for each input, multipart/form-data when there is a file input. `201` with `data.submission.id`. A `data` report answers `422` with code `not_fillable`.

### GET `/reports/{id}/run?f[<key>]=value&per_page=25`  (kind `data`)
```json
{ "status": "Success", "message": "Report generated.",
  "data": { "count": 1, "report": { "id": 2, "name": "Sites report" },
            "columns": [ { "key": "name", "label": "Name" } ],
            "rows": [ { "name": "Alpha Yard" } ],
            "pagination": { "current_page": 1, "last_page": 1, "per_page": 25, "total": 1 } } }
```
Rows hold display text (a company column shows the company name). Required filters left empty or values that are not allowed give `422`. A `fill` report answers `422` with code `not_runnable`.

---

## Live location

The master admin and roles with the *Live locations* permission see these on the **Live locations** page of the web panel (it refreshes every 5 seconds).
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
  "battery": 80
}
```
Only `latitude` (-90..90) and `longitude` (-180..180) are required. `speed` is in **metres/second**, `accuracy` in metres. The date and time (`recorded_at` in the response) are always set by the server; a time in the request is ignored.
Returns `201` with the saved point.

The server adds these to every point by itself, the app does not send them:
- `crew_id`: the user's crew (`null` without a crew)
- `shift_id`: the shift that was running, `null` outside a shift
- `site_id`: the site within 100 m, else `null`
- `status`: `on_shift` (clocked in), `not_clocked_in` (the shift is running, no clock-in) or `off_shift`

Clock in and clock out save a point as well.

### POST `/location/batch`
For points collected while the phone was offline (max 200 per request):
```json
{ "locations": [ { "latitude": 31.53, "longitude": 74.36 } ] }
```
All points get the time at which the server receives them; the order of the list is kept. Returns `201` with `data.saved`.

### GET `/location/latest`
The signed-in user's last known position (`data.location` is `null` if none yet).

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

Location history is kept for good and shown under **Live locations → Location history**. Nothing is deleted automatically; to delete old points by hand run `php artisan locations:prune --days=365` (keeps the last 365 days).
