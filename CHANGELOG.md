# Changelog

## [Unreleased]
### Added
- Plugin skeleton: composer package, LibreNMS menu entry, placeholder page, settings page.
- Own database connection `librefdb` (database `librefdb_history`); LibreNMS DB is read-only.
- Migrations: `fdb_entries`, `fdb_segments` (timeline), `sync_runs`.
- `lnms librefdb:install` command: creates the database (or prints SQL for the DB admin) and runs migrations; migration log stays in the plugin DB.

### Fixed
- Menu entry used a named route; with a stale LibreNMS route cache every page crashed. Now uses a plain URL.
