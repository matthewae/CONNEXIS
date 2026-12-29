# CONNEXIS

- Read `docs/02-arsitektur.md` before adding or changing a module, and `docs/03-basis-data.md` before writing a migration.
- Business rules marked as assumptions in `docs/05-keputusan-terbuka.md` are not confirmed. Keep them configurable.
- User-facing text is in Indonesian. Code, table, and column names are in English.

## Internal Application, Two Report Versions

- Only company employees use CONNEXIS. Never add client accounts, a client portal, self-registration, or public pages. Every route except login requires authentication.
- Reports come in two versions, internal and external. Volumes, dates, and hours are identical in both. External reports must never load cost, wage, cash advance, vendor, or margin data. See `docs/02-arsitektur.md` section 9.

## Hosting Constraints

Production is Rumahweb **shared hosting** (cPanel, MariaDB, PHP up to 8.4), not Laravel Cloud or a VPS.

- No long-running processes: no queue workers, Horizon, Octane, Reverb, or supervisor. Use the `deferred` queue connection for after-response work.
- Cron may run as rarely as every 15 minutes. Schedule tasks only at minutes 0, 15, 30, or 45, and never rely on cron for user-facing work.
- No Node.js, Chromium, or Redis at runtime. Assets are built before deployment and PDFs are rendered in PHP.
- Concurrent PHP requests are capped at about 20 per account. Do not use polling (`wire:poll`) or per-keystroke requests.
