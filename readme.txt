=== UAMSWP Admin Columns ===
Tags: admin, columns, custom fields, multisite
Requires at least: 6.8
Requires PHP: 8.2
Stable tag: 0.2.0
License: GPL-3.0-or-later
License URI: https://www.gnu.org/licenses/gpl-3.0.html

Manage WordPress list columns and import saved Admin Columns Pro views.

== Installation ==

1. Upload the plugin ZIP from Plugins > Add Plugin > Upload Plugin.
2. Activate the plugin on a test site.
3. Go to Settings > Admin Columns and import or create a view.
4. Deactivate Admin Columns Pro before trying the new views on list screens.

== Changelog ==

= 0.2.0 =
* Harden access: password-aware content and excerpts in the list and CSV, custom fields denied unless the site authorizes them, persistent column identities with a stale-view check, whole-batch validation for bulk edits, and legacy imports skipped when their access rules are missing or invalid.
* Disable metadata sort and filter until a field-aware query policy exists.
* Add user guides and reference pages to the wiki.

= 0.1.0 =
* Initial version for team testing.
