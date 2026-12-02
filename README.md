# Time Clock

Server-side time clock (punch in / punch out) for Laravel 11 applications.

The client only sends the intent (`in` or `out`). The server stamps the time, enforces shift rules, and stores every punch as an append-only event. Shifts are derived from those events.

## Status

**Stage 1 — package skeleton and domain core** (done):

- `punch_events` table and append-only `PunchEvent` model (update/delete throw `ImmutablePunchEvent`)
- Shift state machine: no double `in`, no `out` without an open `in`
- Shift calculator with overnight support and review flag for stale open shifts
- `RecordPunch` use case stamping time from a server-side `Clock` (UTC)

Not yet available: device enrollment, PIN, HTTP routes, kiosk UI, reports, corrections (Stages 2–4).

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

To customize the migration, publish it with `--tag=time-clock-migrations`.

## Usage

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

## Testing

```bash
composer install
vendor/bin/phpunit
```

## License

MIT
