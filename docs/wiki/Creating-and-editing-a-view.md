Written against the unreleased `main` branch.

A view is a named, ordered set of columns for one list screen. Create one under **Settings → Admin Columns**, and change it later by opening it from **Show saved views**.

## Create a view

1. Enter a **View name** and pick the **List screen**.
2. Choose **Add column** for each column. A view needs a name, a screen and at least one column: otherwise the editor says **Enter a view name, choose a list screen, and add at least one column.**
3. Set each column's **Type**, key, **Heading** and **Width**. Use **Move up** and **Move down** to order the columns, and **Remove** to drop one.
4. Turn on **Allow wide tables to scroll** when the combined width is larger than the screen.
5. Set who can use the view, or leave both access fields empty. See [Showing a view to some users only](Showing-a-view-to-some-users-only.md).
6. Choose **Save view**.

## Column types and keys

The key says which value the column shows. Use a WordPress column key, an ACF field key, a custom field name, or a taxonomy name. For a built-in value, use one of the keys listed under **Built-in value keys** on the editor.

| Type | What it shows |
| --- | --- |
| **WordPress column** | A column WordPress already provides for that list. |
| **Built-in value** | A common post or media value, chosen from **Built-in value keys**. |
| **Custom field** | A custom field by key. Denied unless the site authorizes it; see [Custom field permissions](Custom-field-permissions.md). |
| **ACF field** | An Advanced Custom Fields field. ACF is required, and the field must be authorized and registered; see [Custom field permissions](Custom-field-permissions.md). |
| **Taxonomy** | The terms a post has in one taxonomy. |

## What each column can do

Each column has five switches: **Sort**, **Filter**, **Edit in list**, **Bulk edit** and **CSV**. A switch has an effect only where the field and the list screen support it. See [Sorting and filtering](Sorting-and-filtering.md), [Editing in the list](Editing-in-the-list.md) and [Exporting selected rows to CSV](Exporting-selected-rows-to-CSV.md).

## Edit or delete a view

- Open **Show saved views (N)** and choose a view to reopen it in the editor. Saving replaces the view.
- **Delete view** asks **Delete this saved view?** and, once confirmed, reports **View deleted.**
- **New view** starts a blank editor.
- Deactivating the plugin keeps every view. Uninstalling it removes the plugin's own settings.

A person who cannot manage views sees **You do not have permission to change views.**
