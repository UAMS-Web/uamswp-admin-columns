# UAMSWP Admin Columns

Configure the columns on WordPress list screens. The plugin uses the [UAMS WordPress plugin template](https://github.com/UAMS-Web/wordpress-plugin-template).

## Install and try it

1. On a test copy of the site, upload the plugin ZIP under **Plugins → Add Plugin → Upload Plugin** and activate it. WordPress 6.8+ and PHP 8.2+ are required.
2. Open **Settings → Admin Columns**. Use **Import saved views** to copy the site's existing Admin Columns Pro layouts, or create a view from scratch.
3. Deactivate Admin Columns Pro and its free companion if present. Open a list and choose a saved view. For Media, use **List mode**.
4. Review a Provider or Location view as an administrator, then sign in as an editor to check view access and field permissions.
5. Test a filter, switch between sort directions, edit a disposable row, and export selected rows to CSV. On multisite, repeat the import on each site being tested.

Saved layouts are local to the current site. Import uses the existing Admin Columns Pro tables and does not modify them. It skips existing copies and layouts whose saved access rules cannot be verified. Review access on any views imported with 0.1.0 before enabling them for other users. The original WordPress layout is available from the view selector. Deactivating UAMSWP Admin Columns preserves views. Uninstalling it removes its own settings.

## Supported features

- Named views with ordered columns, headings, widths, optional horizontal scrolling, and access by role or user ID.
- Lists for posts, pages, custom post types, terms, media in List mode, and users.
- WordPress columns, common post and media values, ACF fields, custom field values, and post taxonomies. ACF is required for ACF columns.
- Sorting and filtering on supported post and media columns. Custom metadata sorting and filtering are disabled until field-specific query permissions and large-list performance are verified. Taxonomy filters use the term slug.
- List editing for supported post and term fields, media alt text, and simple ACF values. Changes require permission on each object. WordPress Quick Edit remains available on native columns.
- CSV export of explicitly selected rows. Exportable fields are selected per view.

## Custom field permissions

Custom metadata and ACF are denied by default, except editable attachment alt text on the Media list. A site-owned policy can opt in to specific fields through the `uamswp_admin_columns_allow_field` filter, which receives the current decision, screen, object ID, column and operation (`read`, `export`, or `write`). Allow only known fields for the appropriate users and operations. ACF requires an explicitly registered WordPress metadata key with a site-owned authorization policy, plus a supported top-level field in a group matching the post. The plugin does not register keys or expose them through REST. Generic metadata is not writable.

## Pilot limits

Admin Columns Pro filter presets, Gravity Forms entry views, third-party columns without an active provider, and complex ACF or arbitrary custom-field editing need separate validation or implementation. Imported views can retain column definitions for other active plugins. Review the headings and values before removing the original plugin from a production site.

## Development

- `composer install` installs development tools. `composer test:unit` runs the unit suite.
- `composer setup:integration` installs the integration test tools. `composer test:integration` expects a dedicated test database and a WordPress core copy.
- Set `WP_MULTISITE=1` to run the integration suite in multisite mode.
- `composer test:phpcs`, `composer test:pint`, `composer stan`, and `composer test:refactor` run code checks.
- `composer check:archive` checks the download. `composer build` builds the installation ZIP from the current Git commit.

## Credits

Developed and maintained by UAMS Web Services.

GPL-3.0-or-later. Copyright (C) 2026 University of Arkansas for Medical Sciences.
