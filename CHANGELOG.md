# Changelog

## [Unreleased]
### Added
- Plugin skeleton: composer package, LibreNMS menu entry, settings hook.
- Own database connection `librefdb` (database `librefdb_history`); LibreNMS DB is read-only.
- Migrations: `fdb_entries`, `fdb_segments` (timeline), `sync_runs`, `settings`.
- `lnms librefdb:install`: creates the database (or prints SQL for the DB admin) and runs migrations; migration log stays in the plugin DB.
- Web UI with tabs: Overview, Search, Synchronization, Updates, Settings (single URL, tabs via `?tab=`).
- English and Slovak translations; language selectable in plugin settings.
- Plugin's own settings stored in `librefdb_history.settings`.
- Updates tab: checks GitHub (latest release, or latest commit on main) and updates the plugin from the web
  in the background (download, DB migrations, LibreNMS route cache refresh) with a live log.

### Fixed
- Menu entry no longer uses a named route (stale LibreNMS route cache crashed every page).
