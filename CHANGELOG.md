# Changelog

All notable changes to this project are documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this
project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Changed

- The application form now tells application owners why the approval steps, who can open
  it, and the sign-on settings are locked: only a super-admin can change them, so they
  should ask the IT helpdesk.
- Error pages show a reason only when the code throws it as
  `ShownToUserHttpException`, meant for users; other exceptions (including
  `abort()`, missing routes and records) keep the default text.

## [1.3.0] - 2026-12-12

### Security

- Admin console permissions are enforced on the pages themselves, not only by hiding buttons.
  Filament authorizes create and edit pages through model policies, and there were none: a
  helpdesk agent could open their own account and give themselves super-admin, application
  owners could register applications and auditors could start access reviews. The rules now
  live in policies (`app/Policies`).
- Change password allows 5 wrong current passwords, then a 15-minute wait; failures are logged.
- A disabled account gets the same sign-in error as a wrong password, and the attempt counts
  toward lockout, so the form no longer confirms a disabled account's password.
- An application asking for a fresh sign-in (`max_age`) now ends the SSO session with single
  logout, so the other applications are signed out at once.
- Files attached to internal helpdesk notes are only served to people handling the ticket.
- A recovery code can no longer be used twice by two requests at the same moment.
- Filament 5.12.5 and a patched `web-token/jwt-library` (22 advisories); `ws` 8.23.2.

### Added

- Settings → System information: server, PHP (version, extensions, OPcache), Laravel and
  package versions, caches, database (version, size, largest tables), cache / session / queue
  stores, scheduler and queue activity, queued and failed jobs, disk space and the `sso:check`
  health checks, as the web server sees them. Super-admins only.

### Fixed

- The test suite could rebuild a real database: with a cached configuration
  (`php artisan optimize`) it ignored `phpunit.xml` and used the server's database. Tests now
  never load cached configuration, and refuse to start unless the database is an in-memory
  SQLite database or one whose name ends in `_test`.
- Only super-admins change an application's approval steps (skip the head of department,
  require IT security); an owner's save keeps them.
- Two approvers deciding the same step at once no longer advance the request twice, and two
  identical access requests sent at once no longer both get created.
- New-staff requests refuse an email that already has an account and a person who already has
  an open request.
- Attachments on the ticket, suggestion and reply forms are checked as soon as they are picked,
  listed, and can be removed; a wrong file no longer makes every later submit fail.
- Error messages name fields the way the forms label them; a wrong urgency shows an error.
- My applications no longer overflows on phones; the phone tab strip shows that it scrolls.
- Sign-in shows the "enter your username" message under the username field.
- Admin → Tickets opens on All open, so new unassigned tickets are visible.
- Request access hides the empty picker when there is nothing left to request, and says when an
  administrator approves in place of a missing application owner.

### Changed

- Broken application links (unknown or removed client) and 403, 404, 419, 429, 500 and 503
  errors show branded pages with a way home and to IT help, instead of JSON or framework pages.
- Dependencies: Laravel 13.46, Livewire 4.4.12, Spatie packages, predis 3.8 and the frontend
  build tools.

## [1.2.0] - 2026-11-26

### Added

- Nightly clean-up so tables stay small with many users: `sso:prune` (01:00) deletes
  application sessions 30 days after sign-out, sign-in events and change history after a year,
  read notifications after 90 days, expired remembered computers and failed jobs after 30 days,
  in batches; `passport:purge` (01:15) deletes expired and revoked tokens. The maintenance
  console's "Prune old records" now runs `sso:prune` (the old `model:prune` found nothing).
- Indexes on every foreign-key column (SQL Server does not create them by itself) and on
  `client_sessions.logged_out_at` and `users.last_login_at`.

### Changed

- Two-step verification is each user's own choice: they turn it on or off under
  Account → Security. Nothing forces it on any more.
- The token endpoint limits only failed client authentication (20 a minute per client and
  address, 60 per address) instead of every request (600 a minute per application), so a large
  application can exchange codes and refresh tokens for all its users.
- Back-channel logout: an application whose logout address does not answer is skipped for a
  minute (its logouts wait in the queue instead of holding up other jobs), with a 2-second
  connection timeout; deliveries are retried for an hour instead of three times.
- `sso:end-expired-sessions` works in batches of 1,000 with one session query per batch.

### Fixed

- Deleting an application role failed: it still cleared a table that the portfolio removal
  had dropped.

- Applications are signed out (back-channel logout) when the SSO session expires, not only
  when the user clicks "Sign out": idle timeout, maximum session length, or the browser session
  removed by "sign out other sessions" or a password change. The scheduled
  `sso:end-expired-sessions` command checks every minute; `client_sessions.session_id`
  (new column) links each application session to its browser session. Previously, signing in
  again after an idle timeout and then signing out left applications opened earlier signed in.

### Removed

- The application setting "Require two-step verification to open", the "Verify it's you"
  step-up screen, and the `applications.requires_mfa` column (dropped by a migration).
- The Settings → Two-step verification policy (always for administrators, outside the
  hospital network, hospital network ranges), forced set-up during sign-in, and the
  `sso:check` item about it.

### Security

- Dependency updates for published advisories: `symfony/http-kernel`, `symfony/routing`,
  `symfony/html-sanitizer`, `symfony/http-foundation`, `symfony/console` and `symfony/mime`
  7.4.24, `symfony/mailer` 7.4.24 (the patched long-term-support line, replacing 8.0.15),
  `league/csv` 9.30.0 and `egulias/email-validator` 4.0.5.

## [1.1.0] - 2026-11-24

### Added

- Settings → Cache, queue & Redis: Redis connection (Predis built in, phpredis when installed),
  cache and queue store selection, connection test with server advice, recommended preset,
  and a fail-safe that falls back to the database while Redis is unreachable.
- Settings → Maintenance commands: a fixed list of artisan commands (optimize, cache, queue,
  housekeeping, diagnostics) for super-admins, with output and an audit trail.
- `sso:check` reports on Redis.

### Changed

- The scheduler also drains the queue connection that is not in use, so no job is stranded
  after switching between the database and Redis.
- Settings are always cached in the `.env` cache store (`SETTINGS_CACHE_STORE`).
- New dependency: `predis/predis`, so Redis works without the phpredis extension.

## [1.0.0] - 2026-11-21

First public release.

### Added

- OpenID Connect provider: authorization code with PKCE, refresh tokens, client credentials,
  discovery, JWKS, RP-initiated logout and back-channel logout.
- Sign-in with Active Directory or local accounts, remembered accounts, lockout, password
  rules and session limits.
- Two-step verification with authenticator apps, recovery codes, trusted devices and step-up
  verification.
- Application registry with per-application roles, access modes and a scoped REST API.
- Access requests with approvals and escalation, access reviews and new-staff requests.
- IT helpdesk with SLAs, suggestions, and email, in-app, push and WhatsApp notifications.
- Audit log, sign-in activity and security alerts.
- Public Help & FAQ page linked from the sign-in screen.
- Readiness check (`sso:check`), encrypted backups (`sso:backup`), `sso:create-admin`.
- Windows deployment without internet: release zip, `install.cmd`, `update.cmd` and
  `scheduled-task.cmd`.
- Integration guides (PHP, .NET, Java, Node.js, Python, Moodle, Koha, Nextcloud, Grafana) and
  the `tahir242/sso-client` PHP library.
- SQL Server 2012 and 2014 compatibility.

[Unreleased]: https://github.com/tahir242/sso/compare/v1.3.0...HEAD
[1.3.0]: https://github.com/tahir242/sso/compare/v1.2.0...v1.3.0
[1.2.0]: https://github.com/tahir242/sso/compare/v1.1.0...v1.2.0
[1.1.0]: https://github.com/tahir242/sso/compare/v1.0.0...v1.1.0
[1.0.0]: https://github.com/tahir242/sso/releases/tag/v1.0.0
