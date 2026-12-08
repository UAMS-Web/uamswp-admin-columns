Written against the unreleased `main` branch.

A view can be limited to some roles or some people. Without a limit, everyone who can open the list can choose the view.

1. Open the view in **Settings → Admin Columns**.
2. In **Allowed roles**, pick one or more roles.
3. In **Allowed user IDs, separated by commas**, enter user IDs such as `12, 40`.
4. Choose **Save view**.

Leave both access fields empty to share the view with everyone who can open the list.

How access is read:

- A person sees the view when their role is listed or their user ID is listed.
- Access to the view does not grant access to data. Each column still checks permission on every object, and custom fields stay denied unless the site authorizes them. See [Custom field permissions](Custom-field-permissions.md).
- A view that is not available to the person shows **This view is unavailable.**

Check a restricted view twice: as an administrator to confirm it exists, then signed in as an editor, or a user with the listed role, to confirm what that person sees.

Views imported with `0.1.0` should be reviewed here before they are shown to other users; see [Importing saved views](Importing-saved-views.md).
