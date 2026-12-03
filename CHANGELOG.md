# Changelog

All notable changes to this package are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [0.1.1] - 2026-12-03

### Added

- `GET {prefix}/csrf-token` (route `time-clock.csrf-token`): returns the current session's CSRF token as `{"token": "..."}` with `Cache-Control: no-store`. No login or enrolled device required.
- `TimeClockPunchModal` prop `tokenRefreshMinutes` (default `10`) and the `errors.session_expired` message (`en`, `es`).

### Fixed

- Kiosk punch failing with `419` after the session expired on a page left open all day. The punch modal now refreshes the CSRF token before punching and retries a `419` once with a fresh token, keeping CSRF protection on.

## [0.1.0] - 2026-12-03

- Initial release.

[0.1.1]: https://github.com/Santiago1801/time-clock/compare/v0.1.0...v0.1.1
[0.1.0]: https://github.com/Santiago1801/time-clock/releases/tag/v0.1.0
