Written against the unreleased `main` branch.

Sorting and filtering are switched on per column in the view editor, with the **Sort** and **Filter** switches, and take effect only where the column and the list screen support them.

## Sort

Choose a column heading that offers sorting to order the list, and choose it again to switch direction. Test both directions after building a view.

## Filter

When a view has filterable columns, a **Filter by column** control appears above the list.

1. Pick the column in **Filter by column**.
2. Enter the **Filter value** and choose **Filter**.
3. Choose **Clear column filter** to remove it.

A taxonomy filter matches the term slug.

## What is supported

- Sorting and filtering work on supported post and media columns, and the native WordPress controls stay.
- **Custom metadata sort and filter are disabled.** They stay off until field-specific query permissions and large-list performance are verified, so a custom field column does not offer them.

For what each screen supports, see [Supported features](Supported-features.md).
