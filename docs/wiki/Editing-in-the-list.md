Written against the unreleased `main` branch.

A column can be edited without opening the item when its **Edit in list** switch is on (single rows) or its **Bulk edit** switch is on (several rows at once), and the field supports it.

## Bulk edit

1. Select rows in the table.
2. In **Edit selected rows**, pick the column and choose **Edit selected**.
3. Enter the new value and save. The plugin reports **Saved N of N rows.**

With no rows selected the plugin says **Select rows in the table first.**

## What to expect

- **Permission is checked on each object.** If one selected row cannot be edited, the batch is refused with **One or more selected rows cannot be edited.**
- **A bulk change is validated as a whole before anything is written.** When the value is not accepted for every selected row, nothing is saved: **Nothing was saved. The value was not accepted for every selected row.** Row-level storage failures are reported by row.
- **A column that cannot be edited** says **This column cannot be edited.**
- **A view that changed since the page loaded is refused**: **This view changed. Reload the page before editing.** Reload the list and try again.
- **Supported fields:** post and term fields, media alt text, and simple ACF values. Generic custom metadata is not writable. See [Custom field permissions](Custom-field-permissions.md).
- WordPress Quick Edit stays available on native columns.

Try an edit on a disposable row before using it on real content.
