# UAMSWP Admin Columns

Configure the columns on WordPress list screens. The plugin uses the [UAMS WordPress plugin template](https://github.com/UAMS-Web/wordpress-plugin-template).

## Install and try it

1. On a test copy of the site, upload the plugin ZIP under **Plugins → Add Plugin → Upload Plugin** and activate it. WordPress 6.8+ and PHP 8.2+ are required.
2. Open **Settings → Admin Columns**. Use **Import saved views** to copy the site's existing Admin Columns Pro layouts, or create a view from scratch.
3. Deactivate Admin Columns Pro and its free companion if present. Open a list and choose a saved view. For Media, use **List mode**.
4. Review a Provider or Location view as an administrator, then sign in as an editor to check view access and field permissions.
5. Test a filter, switch between sort directions, edit a disposable row, and export selected rows to CSV. On multisite, repeat the import on each site being tested.

Saved layouts are local to the current site. Import uses the existing Admin Columns Pro tables and does not modify them. It skips existing copies and layouts whose saved access rules cannot be verified. Review access on any views imported with 0.1.0 before enabling them for other users. The original WordPress layout is available from the view selector. Deactivating UAMSWP Admin Columns preserves views. Uninstalling it removes its own settings.

## Documentation

The [wiki](https://github.com/UAMS-Web/uamswp-admin-columns/wiki) holds the guides and reference:

- [Your first view](https://github.com/UAMS-Web/uamswp-admin-columns/wiki/Your-first-view)
- [Importing saved views](https://github.com/UAMS-Web/uamswp-admin-columns/wiki/Importing-saved-views) and [creating and editing a view](https://github.com/UAMS-Web/uamswp-admin-columns/wiki/Creating-and-editing-a-view)
- [Supported features](https://github.com/UAMS-Web/uamswp-admin-columns/wiki/Supported-features), [custom field permissions](https://github.com/UAMS-Web/uamswp-admin-columns/wiki/Custom-field-permissions) and [pilot limits](https://github.com/UAMS-Web/uamswp-admin-columns/wiki/Pilot-limits)

## Development

- `composer install` installs development tools. `composer test:unit` runs the unit suite.
- `composer setup:integration` installs the integration test tools. `composer test:integration` expects a dedicated test database and a WordPress core copy.
- Set `WP_MULTISITE=1` to run the integration suite in multisite mode.
- `composer test:phpcs`, `composer test:pint`, `composer stan`, and `composer test:refactor` run code checks.
- `composer check:archive` checks the download. `composer build` builds the installation ZIP from the current Git commit.

## Credits

Developed and maintained by UAMS Web Services.

GPL-3.0-or-later. Copyright (C) 2026 University of Arkansas for Medical Sciences.
