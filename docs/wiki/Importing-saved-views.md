Written against the unreleased `main` branch.

A site that already uses Admin Columns Pro can copy its saved layouts into this plugin instead of rebuilding them.

1. Open **Settings → Admin Columns** and choose **Import saved views**.
2. The plugin reads the site's existing Admin Columns Pro tables. When none exist, the page says **No Admin Columns Pro views were found for this site.**
3. After the import, the page reports the result in the form **Imported N views. Skipped N views and N columns.**
4. Review each imported view: its headings, widths and the values its columns show.

What the import does and does not do:

- **It never changes the original.** Admin Columns Pro tables are only read.
- **It skips existing copies.** Running the import again does not duplicate a view.
- **It skips a layout whose access rules cannot be verified**, and a view whose saved access rules are absent or invalid. Such a layout is counted in the skipped total, and nothing is shared that the plugin cannot check.
- **Views are local to one site.** On a multisite network, run the import on each site being tested.
- **A view imported with `0.1.0` needs a permissions review** before it is enabled for other users. See [Showing a view to some users only](Showing-a-view-to-some-users-only.md).

Imported views can keep column definitions for other plugins that are active. Check the headings and values before removing the original plugin from a production site; see [Pilot limits](Pilot-limits.md).
