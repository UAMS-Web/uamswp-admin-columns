Written against the unreleased `main` branch.

A list can export the rows a person selects as a CSV file. Which columns are exported is chosen per view: a column is included when its **CSV** switch is on.

1. Open a list with a view that has columns with **CSV** on. Without any, the list offers no export: **Choose a view with export columns and select rows to export.**
2. Select the rows. With no rows selected the plugin says **Select rows in the table first.**
3. Choose **Export selected to CSV**.

What to expect:

- **Only the selected rows are exported**, never the whole list.
- **The same access rules apply as on screen.** Content and excerpts follow password protection, and custom fields are exported only when the site authorizes the `export` operation. See [Custom field permissions](Custom-field-permissions.md).
- **A view that changed since the page loaded is refused**: **This view changed. Reload the page before exporting.**
