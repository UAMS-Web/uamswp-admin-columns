# Decisions

## 2026-12-04 | Copy layouts per site

Keep UAMSWP Admin Columns settings in a separate site option. Import existing layouts by their legacy IDs so a second import preserves any local changes to the copied views. WordPress owns the list queries and row actions. The plugin adds columns and controls through admin hooks.

## 2026-12-26 | The jobs follow the runners of the shared chain, and the `legs` job goes (#50)

The `checks` call in `ci.yml` keeps `linux-only: false`, and the `legs` job is removed. The shared chain then runs the unit suite on Linux, Windows and macOS and the other jobs on Linux. `UAMS-Web/uams-claude-skills#1387` sets this for every public plugin: unit tests use file paths and run commands, which differ between systems, and the plugins are developed on Windows and macOS. `legs` proves each release of the shared chain, which `UAMS-Web/wordpress-plugin-template` does for every repository. Until the chain moves the audit of the mutation annotations to Linux, that job runs on three systems as well once it is switched on.
