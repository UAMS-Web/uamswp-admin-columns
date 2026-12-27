# Decisions

## 2026-12-04 | Copy layouts per site

Keep UAMSWP Admin Columns settings in a separate site option. Import existing layouts by their legacy IDs so a second import preserves any local changes to the copied views. WordPress owns the list queries and row actions. The plugin adds columns and controls through admin hooks.

## 2026-12-26 | Only the unit suite runs on Windows and macOS, and the `legs` job goes (#50)

The `checks` call in `ci.yml` sets `all-platform-jobs: pest` in place of `linux-only: false`, and the `legs` job is removed. Pest keeps its three runners, and every other job runs on Linux. The two removed settings prove each release of the shared chain, which `UAMS-Web/wordpress-plugin-template` does for every repository. Dropping Pest on Windows and macOS as well was not chosen: `UAMS-Web/uams-claude-skills#1387` asks that for every public plugin.
