# Time Clock

Server-side time clock (punch in / punch out) for Laravel 11 applications.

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

Not yet available: kiosk UI, reports, corrections (Stages 3–4).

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

To customize the migrations, publish them with `--tag=time-clock-migrations`.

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
| `POST` | `/time-clock/devices/enroll` | admin | `name` | `201` + device cookie |
| `GET` | `/time-clock/devices` | admin | — | `200` |
| `PATCH` | `/time-clock/devices/{id}` | admin | `name` | `200` |
| `POST` | `/time-clock/devices/{id}/revoke` | admin | — | `200` |
| `PUT` | `/time-clock/credentials/{userId}` | admin | `employee_code`, `pin` | `200` |
| `POST` | `/time-clock/credentials/{userId}/unlock` | admin | — | `200` |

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

### Enrolling a device

An admin opens the app on the kiosk browser and calls `POST devices/enroll`. The response sets the device cookie on that browser. Enrolling again from the same browser creates a new device; revoke the old one from the list. `GET devices` marks the requesting browser's device with `is_current`.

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

The kiosk flow (device, rate limit, lockout, PIN, shift) is `Sd\TimeClock\Application\RecordKioskPunch`; admin use cases are `ManageDevices` and `ManageCredentials`.

## Security notes

- **Device tokens:** 40 random bytes; only the SHA-256 hash is stored. The plaintext exists once, in the enrollment response cookie. The cookie is `httpOnly`, `SameSite=Lax`, follows `session.secure`, and is encrypted by `EncryptCookies` in the `web` group. Revoked or unknown tokens are treated as not enrolled.
- **PINs:** digits only, hashed with Laravel's `Hash`. Never logged or returned.
- **No user enumeration:** an unknown employee code returns exactly the same response as a wrong PIN, spends a comparable hashing time, and counts against the device rate limit. Note that a `429` for a locked employee does reveal that the code exists; reaching a lock already requires several failed attempts, which the device limit restricts.
- **Lockout:** after `max_failed_attempts` consecutive wrong PINs the employee is locked for `lockout_minutes`, evaluated with the server `Clock`. A correct PIN, an admin PIN reset, or `unlock` clears it. Attempts are counted under a row lock, so parallel guesses cannot exceed the limit.
- **Device rate limit:** Laravel `RateLimiter` keyed by device id, counting failed attempts (unknown code, wrong PIN, locked employee). It uses the app cache store; use a shared store (Redis, database) when running several app servers.
- **Concurrency:** reading the last punch, checking the shift state and inserting run in one transaction holding `SELECT ... FOR UPDATE` on the employee's credential row. Employees punching through `RecordPunch` without a credential row have nothing to lock.
- **CSRF:** the routes use the `web` group, so the kiosk page must send the CSRF token (Laravel's `X-XSRF-TOKEN` / `X-CSRF-TOKEN`).
- **Client IP:** stored from `$request->ip()`. Behind a proxy or load balancer, configure Laravel's trusted proxies or every punch records the proxy IP.
- **Append-only punches and bulk queries:** `PunchEvent` refuses model updates and deletes, but query-builder mass operations (`PunchEvent::query()->update()`/`->delete()`) bypass model methods. For a hard guarantee, connect the app with a database user that has no `UPDATE`/`DELETE` privilege on `punch_events` (or add a database trigger that rejects them).

## Testing

```bash
composer install
vendor/bin/phpunit
```

## License

MIT
