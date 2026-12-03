# Time Clock

Server-side time clock (punch in / punch out) for Laravel 11 and 12 applications.

The client only sends the intent (`in` or `out`). The server stamps the time, enforces shift rules, and stores every punch as an append-only event. Shifts are derived from those events.

## Status

**Stage 1 — package skeleton and domain core** (done):

- `punch_events` table and append-only `PunchEvent` model (update/delete throw `ImmutablePunchEvent`)
- Shift state machine: no double `in`, no `out` without an open `in`
- Shift calculator with overnight support and review flag for stale open shifts
- `RecordPunch` use case stamping time from a server-side `Clock` (UTC)

**Stage 2 — device enrollment and PIN** (done):

- Device enrollment with a random token stored only as a SHA-256 hash, carried by a long-lived cookie
- Device list, rename and revoke
- Employee code + PIN (hashed), set, reset and unlocked by an admin
- Per-employee lockout and per-device rate limiting
- JSON punch endpoint and admin endpoints
- `RecordPunch` runs in a transaction holding a row lock on the employee's credential

**Stage 3 — kiosk UI and report** (done):

- `GET device` (is this browser enrolled?), admin credential list and employee search
- `ShiftReport` query: shifts per employee for whole local days, overnight shifts reported whole, stale open shifts flagged
- JSON report and XLSX export (`maatwebsite/excel`)
- Vue 2 components: punch modal, report, admin (devices + codes/PINs), with overridable UI strings (English default, Spanish included)
- Server messages translatable under `time-clock::` (`en`, `es`)

**Stage 4 — audited corrections** (done):

- Append-only `punch_adjustments` (`add`, `void`, `retime`, `confirm`); original punches are never edited
- `EffectiveTimeline` (originals + adjustments) feeds the shift calculator, the report and the export
- Correction rules: mandatory reason, no future or too-old times, valid resulting sequence, no self-adjustment by default
- Stored `needs_review` punches flag their shift until an admin confirms them; `review_reasons` per shift
- `POST adjustments` and `GET adjustments` (corrections log); report shows original vs effective times, author and reason

## Install

The package lives in a private GitHub repository. Add it as a VCS repository in the consumer app's `composer.json`:

```json
"repositories": [
    { "type": "vcs", "url": "https://github.com/Santiago1801/time-clock" }
]
```

Then require it:

```bash
composer require santiago1801/time-clock:dev-main
```

The service provider is auto-discovered. Run the migrations:

```bash
php artisan migrate
```

## Configuration

Publish the config file (optional):

```bash
php artisan vendor:publish --tag=time-clock-config
```

| Key | Env | Default | Purpose |
|---|---|---|---|
| `timezone` | `TIME_CLOCK_TIMEZONE` | `app.timezone` | Timezone for display and grouping. Storage is always UTC. |
| `user_model` | `TIME_CLOCK_USER_MODEL` | `App\User` | Employee model. |
| `open_shift_review_hours` | `TIME_CLOCK_OPEN_SHIFT_REVIEW_HOURS` | `16` | Open shifts older than this are flagged for review. |
| `route_prefix` | `TIME_CLOCK_ROUTE_PREFIX` | `time-clock` | URL prefix of every package route. |
| `middleware` | — | `['web']` | Middleware for every package route. Keep `web` (cookies, session, CSRF). |
| `admin_ability` | `TIME_CLOCK_ADMIN_ABILITY` | `time-clock.admin` | Gate ability required by the admin routes. |
| `device_cookie` | `TIME_CLOCK_DEVICE_COOKIE` | `time_clock_device` | Name of the device cookie. |
| `device_cookie_minutes` | `TIME_CLOCK_DEVICE_COOKIE_MINUTES` | 5 years | Device cookie lifetime. |
| `pin_min_length` | `TIME_CLOCK_PIN_MIN_LENGTH` | `4` | Minimum PIN length (digits only). |
| `pin_max_length` | `TIME_CLOCK_PIN_MAX_LENGTH` | `8` | Maximum PIN length. |
| `max_failed_attempts` | `TIME_CLOCK_MAX_FAILED_ATTEMPTS` | `5` | Consecutive wrong PINs before the employee is locked. |
| `lockout_minutes` | `TIME_CLOCK_LOCKOUT_MINUTES` | `15` | How long the employee lock lasts. |
| `device_max_attempts_per_minute` | `TIME_CLOCK_DEVICE_MAX_ATTEMPTS_PER_MINUTE` | `10` | Failed punch attempts allowed per device per minute. |
| `report_max_days` | `TIME_CLOCK_REPORT_MAX_DAYS` | `93` | Longest report/export/corrections-log range in days (inclusive). |
| `adjustment_max_age_days` | `TIME_CLOCK_ADJUSTMENT_MAX_AGE_DAYS` | `62` | Corrections cannot use, void or retime times older than this. |
| `adjustment_reason_min_length` | `TIME_CLOCK_ADJUSTMENT_REASON_MIN_LENGTH` | `5` | Minimum length of a correction reason. |
| `allow_self_adjustment` | `TIME_CLOCK_ALLOW_SELF_ADJUSTMENT` | `false` | Let an admin correct their own punches (anti-fraud: keep `false`). |

To customize the migrations, publish them with `--tag=time-clock-migrations`.

`timezone` decides which local day a punch belongs to in reports and the offset of every returned time. Set it explicitly (for example `TIME_CLOCK_TIMEZONE=America/Costa_Rica`) if `app.timezone` is UTC.

## Admin authorization (Gate)

Admin routes require an authenticated user (`auth`) and the Gate ability named by `admin_ability`. If the app does not define it, the package defines it as **deny everyone**, so nothing is exposed by accident. Define it in the app, for example in `AppServiceProvider::boot()`:

```php
use Illuminate\Support\Facades\Gate;

Gate::define('time-clock.admin', fn (\App\User $user) => $user->hasRole('admin'));
```

The app's definition always wins, whether it is registered before or after the package boots.

## HTTP routes

All routes are JSON, use the `route_prefix` and the `middleware` from the config. With the defaults:

| Method | URI | Access | Body | Success |
|---|---|---|---|---|
| `POST` | `/time-clock/punch` | enrolled device | `employee_code`, `pin`, `type` (`in`/`out`) | `201` |
| `GET` | `/time-clock/device` | anyone | — | `200` `{enrolled, name?}` |
| `GET` | `/time-clock/csrf-token` | anyone | — | `200` `{token}` |
| `POST` | `/time-clock/devices/enroll` | admin | `name` | `201` + device cookie |
| `GET` | `/time-clock/devices` | admin | — | `200` |
| `PATCH` | `/time-clock/devices/{id}` | admin | `name` | `200` |
| `POST` | `/time-clock/devices/{id}/revoke` | admin | — | `200` |
| `PUT` | `/time-clock/credentials/{userId}` | admin | `employee_code`, `pin` | `200` |
| `POST` | `/time-clock/credentials/{userId}/unlock` | admin | — | `200` |
| `GET` | `/time-clock/credentials` | admin | — | `200` |
| `GET` | `/time-clock/employees?q=` | admin | — | `200` (max 20) |
| `GET` | `/time-clock/report?start=&end=&user_id=` | admin | — | `200` |
| `GET` | `/time-clock/report/export?start=&end=&user_id=` | admin | — | `200` XLSX |
| `POST` | `/time-clock/adjustments` | admin | see *Corrections* | `201` |
| `GET` | `/time-clock/adjustments?start=&end=&user_id=` | admin | — | `200` corrections log |

Admin routes answer `401` to guests and `403` to users without the ability.

### Punch

The device is identified only by its cookie. The employee is identified only by `employee_code` + `pin`; the logged-in session user (if any) plays no part. Any other input (dates, times, user or device ids) is ignored. The server checks, in order:

1. device enrolled and not revoked → otherwise `403` `device_not_enrolled`
2. device rate limit → otherwise `429` `too_many_attempts`
3. employee lockout → otherwise `429` `too_many_attempts`
4. PIN → otherwise `422` `invalid_credentials`
5. shift state → otherwise `422` `already_clocked_in` or `not_clocked_in`

Success:

```json
{ "employee": { "name": "Ana" }, "type": "in", "occurred_at": "2026-12-02T08:00:00-06:00" }
```

`occurred_at` is the server time in the configured `timezone`. Errors use `{ "message": "...", "code": "..." }`; malformed input gets Laravel's standard `422` validation response.

### Device status

`GET device` tells the kiosk whether the browser's cookie belongs to an enrolled, non-revoked device: `{"enrolled": true, "name": "Front desk"}` or `{"enrolled": false}`. It needs no login and does not update `last_used_at`.

### CSRF token

`GET csrf-token` returns the current session's CSRF token, `{"token": "..."}`, with `Cache-Control: no-store`. It needs no login and no enrolled device: the token only proves the request comes from a page of the app, never who is punching. The punch modal uses it to keep a kiosk page that stays open all day working after the session expires (see *Security notes*). The route is named `time-clock.csrf-token` and uses a controller, so `route:cache` works.

### Credentials and employees

`GET credentials` lists employees that have a code: `user_id`, `name`, `employee_code`, `failed_attempts`, `locked` (evaluated with the server clock) and `locked_until`. The PIN hash is never returned. `GET employees?q=ana` searches the configured user model by `name` (literal match, max 20, by name) and returns `id`, `name`, `employee_code` (or `null`).

### Report

`start` and `end` are local dates (`Y-m-d`) in the configured `timezone`, both inclusive; `end` must not be before `start`, and the range cannot exceed `report_max_days`. `user_id` is optional.

```json
{
  "start": "2026-12-01", "end": "2026-12-01", "timezone": "America/Costa_Rica",
  "employees": [{
    "user_id": 7, "name": "Ana", "employee_code": "E-100", "total_minutes": 750,
    "shifts": [
      { "start": "2026-12-01T08:00:00-06:00", "end": "2026-12-01T12:30:00-06:00", "minutes": 270, "needs_review": false },
      { "start": "2026-12-01T22:00:00-06:00", "end": "2026-12-02T06:00:00-06:00", "minutes": 480, "needs_review": false }
    ]
  }]
}
```

- Shifts are computed from the **effective timeline** (see *Corrections*). Each shift also has `review_reasons` (`open_too_long`, `flagged_punch`, `unmatched_in`), `adjusted` (a punch was added, retimed or voided), `punches` (`punch_event_id` or `adjustment_id`, `type`, `source` `original`/`added`, `original_at` (null when added), `effective_at`, `adjusted`, `voided`, `needs_review`; voided punches stay listed in the shift they fell in) and `adjustments` (`action`, `reason`, `author` = the user model's `name`, `created_at` in the configured timezone).
- A shift belongs to the day it **starts**. An overnight shift that starts inside the range is reported whole, including its `out` after the range; one that started before the range is left out.
- An open shift has `end` and `minutes` `null`. It has `needs_review: true` when it is older than `open_shift_review_hours` (against the server clock), when the employee punched `in` again without an `out`, or (any shift) when one of its punches is stored as `needs_review` and no admin confirmed it.
- `total_minutes` adds closed shifts only. Employees without shifts in the range are omitted; employees are sorted by name.

`report/export` takes the same parameters and downloads `time-clock-report_{start}_{end}.xlsx` with one row per shift: employee, code, date, in, out (with its date when the shift ends on another day), hours (decimal, 2 places; empty for open shifts), needs review, adjusted (yes/no) and adjustment notes (`Retime: reason (author)`, separated by `; `). Headings follow the app locale.

### Corrections

Original punches are **never edited or deleted**. An admin correction is a separate, append-only, audited `punch_adjustments` row (the model refuses updates and deletes, and nothing is mass assignable). Reports use the *effective timeline* = originals + adjustments:

| Action | Fields | Effect |
|---|---|---|
| `add` | `type` (`in`/`out`), `occurred_at` | A punch that was never recorded. |
| `void` | `punch_event_id`, or `adjustment_id` of an `add` | The punch is ignored (still shown, struck through). Voiding an `add` is how an admin undoes their own mistake. |
| `retime` | `punch_event_id`, `occurred_at` | New effective time of an original punch. Several retimes: the latest wins, all are kept. |
| `confirm` | `punch_event_id` | Reviewed a punch stored as `needs_review`; clears the flag in the effective timeline only. |

Rules (checked on the server, inside the employee lock, all or nothing):

- `reason` is required, at least `adjustment_reason_min_length` characters (max 500).
- `occurred_at` cannot be in the future (server clock) nor older than `adjustment_max_age_days`; the punch being voided or retimed cannot be older than that either.
- Only original punches can be retimed or confirmed; only flagged punches can be confirmed; a punch is voided at most once and a voided punch cannot be corrected again; the punch or `add` must belong to `user_id`.
- The corrected timeline must not break the shift rules (two `in` in a row, an `out` without `in`) in a way the current one does not already. Fixes that need two changes at once (add a missing `in` + `out`, void a test `in` + `out`) are sent together in `corrections`.
- **Self-adjustment is forbidden by default:** an admin cannot correct their own punches (`allow_self_adjustment`).
- The author is always the authenticated user; the timestamps come from the server clock.

`POST adjustments`, one correction:

```json
{ "action": "retime", "user_id": 7, "punch_event_id": 41, "occurred_at": "2026-12-01T08:00", "reason": "Badge reader was down" }
```

or several validated and stored together:

```json
{ "user_id": 7, "reason": "Forgot both punches", "corrections": [
  { "action": "add", "type": "in", "occurred_at": "2026-12-01T08:00" },
  { "action": "add", "type": "out", "occurred_at": "2026-12-01T16:00" }
] }
```

`occurred_at` is a local datetime (`Y-m-d\TH:i`) in the configured `timezone`. Success is `201` with `{"adjustments": [...]}`. Malformed input gets Laravel's standard `422`; rule violations answer `{"message", "code"}` (`422`, or `403` for `self_adjustment`) with these codes: `incomplete_correction`, `punch_not_found`, `adjustment_not_found`, `already_voided`, `punch_voided`, `not_flagged`, `invalid_timeline`, `future_time`, `too_old`, `reason_too_short`, `self_adjustment`.

`GET adjustments?start=&end=&user_id=` is the corrections log: corrections **made** in those local days (same validation as the report), newest first, each with `action`, `user_id`, `employee`, `punch_event_id`, `adjustment_id`, `type`, `occurred_at`, `reason`, `created_by`, `author`, `created_at` and `target` (the corrected punch as recorded, `null` for `add`).

### Enrolling a device

An admin opens the app on the kiosk browser and calls `POST devices/enroll`. The response sets the device cookie on that browser. Enrolling again from the same browser creates a new device; revoke the old one from the list. `GET devices` marks the requesting browser's device with `is_current`.

## Vue 2 components

The package ships three Vue 2 (options API) components, styled with Bootstrap 4 and using the global `axios`. There is no build step in the package: publish the sources into the app and let the app's laravel-mix build them.

```bash
php artisan vendor:publish --tag=time-clock-assets
# -> resources/assets/js/vendor/time-clock/{components,messages,support.js}
```

Register them in `resources/assets/js/app.js`:

```js
Vue.component('time-clock-punch-modal', require('./vendor/time-clock/components/TimeClockPunchModal.vue').default);
Vue.component('time-clock-report', require('./vendor/time-clock/components/TimeClockReport.vue').default);
Vue.component('time-clock-admin', require('./vendor/time-clock/components/TimeClockAdmin.vue').default);

// Spanish UI for every component (optional; English is the default).
window.timeClockMessages = require('./vendor/time-clock/messages/es').default;
```

Mount them in your Blade views:

```blade
{{-- Navbar button + modal (any page, any logged-in user or none) --}}
<button type="button" class="btn btn-outline-light" data-toggle="modal" data-target="#timeClockPunchModal">Marcar</button>
<time-clock-punch-modal></time-clock-punch-modal>

{{-- Admin pages, behind your own admin check --}}
<time-clock-report></time-clock-report>
<time-clock-admin></time-clock-admin>
```

| Component | Props | What it does |
|---|---|---|
| `TimeClockPunchModal` | `prefix` (`/time-clock`), `messages`, `modalId` (`timeClockPunchModal`), `tokenRefreshMinutes` (`10`) | On open, checks `GET device` and blocks if not enrolled. Refreshes the CSRF token before a punch when needed and retries a `419` once (see *Security notes*). Employee code + PIN (`type=password`, numeric keypad) and Clock in / Clock out buttons; no date or time inputs. Shows the employee name and the server time, or the error for the response `code`. The PIN is cleared after every attempt and the form after success. Emits `punched` / `failed`. |
| `TimeClockReport` | `prefix`, `messages` | Date range + employee filter, table grouped by employee with totals, needs-review and Adjusted badges, Export button with the same filters. Per shift: punches with original vs effective time, the correction trail, and a correction form (change time, void, confirm review, add missing punch, void shift, add missing shift) with a mandatory reason. A corrections log (audit) for the same filters. |
| `TimeClockAdmin` | `prefix`, `messages` | Enroll this browser, list/rename/revoke devices (current browser marked), search employees, set code + PIN, unlock. |

Feedback uses the app's `window.flash(message, level)` when it exists, otherwise an inline Bootstrap alert.

### UI strings

Every string comes from one messages object (`messages/en.js`). Override any subset, per component with the `messages` prop or globally with `window.timeClockMessages`; the prop wins. `messages/es.js` is a complete Spanish set:

```blade
<time-clock-punch-modal :messages="{ punch: { title: 'Reloj' }, errors: { invalid_credentials: 'Código o PIN incorrecto' } }"></time-clock-punch-modal>
```

Punch errors: a message configured for the response `code` wins; otherwise the server's message (already translated to the app locale) is shown.

## Translations

Server messages (punch errors, PIN and report validation, export headings) use the `time-clock::messages` namespace with `en` and `es` files and follow the app locale (`APP_LOCALE=es`). To change them:

```bash
php artisan vendor:publish --tag=time-clock-lang
# -> lang/vendor/time-clock/{en,es}/messages.php
```

Laravel's own validation messages (required, date format, …) come from the app's `lang/{locale}/validation.php`.

## Usage from code

```php
use Sd\TimeClock\Application\RecordPunch;
use Sd\TimeClock\Domain\Exceptions\PunchRejected;
use Sd\TimeClock\Domain\PunchType;

try {
    $punch = app(RecordPunch::class)->handle(userId: $user->id, type: PunchType::In, ip: $request->ip());
} catch (PunchRejected $e) {
    // AlreadyClockedIn or NotClockedIn
}
```

The kiosk flow (device, rate limit, lockout, PIN, shift) is `Sd\TimeClock\Application\RecordKioskPunch`; admin use cases are `ManageDevices`, `ManageCredentials` and `CorrectPunches` (`handle($employeeId, $authorId, $reason, [Correction::retime($eventId, $utc), ...])`); admin listings are `EmployeeListing` and `AdjustmentAudit`.

```php
use Sd\TimeClock\Application\ShiftReport;

$employees = app(ShiftReport::class)->forDates('2026-12-01', '2026-12-15', userId: null);
// list<EmployeeReport>: userId, name, employeeCode, shifts (Shift with local times), totalMinutes
```

## Security notes

- **Device tokens:** 40 random bytes; only the SHA-256 hash is stored. The plaintext exists once, in the enrollment response cookie. The cookie is `httpOnly`, `SameSite=Lax`, follows `session.secure`, and is encrypted by `EncryptCookies` in the `web` group. Revoked or unknown tokens are treated as not enrolled.
- **PINs:** digits only, hashed with Laravel's `Hash`. Never logged or returned.
- **No user enumeration:** an unknown employee code returns exactly the same response as a wrong PIN, spends a comparable hashing time, and counts against the device rate limit. See *Locked vs unknown code* below for the one exception.
- **Lockout:** after `max_failed_attempts` consecutive wrong PINs the employee is locked for `lockout_minutes`, evaluated with the server `Clock`. A correct PIN, an admin PIN reset, or `unlock` clears it. Attempts are counted under a row lock, so parallel guesses cannot exceed the limit.
- **Device rate limit:** Laravel `RateLimiter` keyed by device id, counting failed attempts (unknown code, wrong PIN, locked employee). It uses the app cache store; use a shared store (Redis, database) when running several app servers.
- **Concurrency:** reading the last punch, checking the shift state and inserting run in one transaction holding `SELECT ... FOR UPDATE` on the employee's credential row. Employees punching through `RecordPunch` without a credential row have nothing to lock.
- **CSRF (required):** the routes use the `web` group, so every `POST`/`PUT`/`PATCH` (including the kiosk punch) must carry the CSRF token, or Laravel answers `419`. The bundled components rely on the app's global `axios`, which sends `X-XSRF-TOKEN` from the `XSRF-TOKEN` cookie automatically; also keep `<meta name="csrf-token" content="{{ csrf_token() }}">` in the layout if your `bootstrap.js` sets `X-CSRF-TOKEN` from it. CSRF protection stays on for the punch route; do not add it to the CSRF `except` list.
- **Kiosk token refresh:** a kiosk page stays open longer than the session lifetime, so its token eventually goes stale. Before each punch, `TimeClockPunchModal` fetches `GET csrf-token` when the modal was just opened or the last refresh is older than `tokenRefreshMinutes` (default `10`), then sets `axios.defaults.headers.common['X-CSRF-TOKEN']` and updates `<meta name="csrf-token">` if present, so other components on the page get the fresh token too. If a punch still answers `419`, the modal refreshes the token and retries that same request once; a second failure shows `errors.session_expired`. Other errors are never retried and a successful punch is never resent. The PIN is cleared after every attempt either way. No page reload is needed.
- **Client IP (trusted proxies):** stored from `$request->ip()`. Behind a proxy, load balancer or Docker ingress, configure Laravel's trusted proxies (Laravel 11/12: `->withMiddleware(fn ($m) => $m->trustProxies(at: [...]))` in `bootstrap/app.php`), or every punch records the proxy IP. Never trust all proxies on a host reachable directly from the internet: clients could then forge `X-Forwarded-For`.
- **Locked vs unknown code (429 vs 422):** an unknown code and a wrong PIN both answer `422` `invalid_credentials`. A locked employee answers `429` `too_many_attempts`, which reveals that the code exists. Accepted trade-off: reaching a lock takes `max_failed_attempts` wrong PINs, which the per-device limit slows down, and telling the employee to wait is more useful at the kiosk than a misleading "invalid PIN".
- **Append-only punches and bulk queries:** `PunchEvent` and `PunchAdjustment` refuse model updates and deletes, but query-builder mass operations (`PunchEvent::query()->update()`/`->delete()`) bypass model methods. For a hard guarantee, connect the app with a database user that has no `UPDATE`/`DELETE` privilege on `punch_events` and `punch_adjustments` (or add database triggers that reject them).
- **Corrections:** only admins (the Gate ability) can correct; never their own punches unless `allow_self_adjustment` is enabled; every correction keeps author, reason and server time, and the originals stay untouched.

## Testing

```bash
composer install
vendor/bin/phpunit
```

## License

MIT
