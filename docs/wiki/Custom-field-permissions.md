Written against the unreleased `main` branch.

Custom metadata and ACF fields are denied by default. The exception is attachment alt text on the Media list, which can be edited. A site opts specific fields in through the `uamswp_admin_columns_allow_field` filter.

## The filter

The filter receives the current decision, the screen, the object ID, the column, and the operation, and returns whether the operation is allowed.

| Operation | Meaning |
| --- | --- |
| `read` | Showing the value in the list. |
| `export` | Including the value in a CSV export. |
| `write` | Changing the value in the list. |

Allow only known fields, for the appropriate users and operations.

## ACF

An ACF column needs all of the following:

- A WordPress metadata key that is explicitly registered, with a site-owned authorization policy.
- A supported top-level field in a field group that matches the post.
- The site's filter allowing the operation.

The plugin does not register keys and does not expose them through REST. Generic metadata is not writable.

## Content and excerpts

Built-in content and excerpts follow password protection in the list and in the CSV export. A password-protected item does not reveal its content to a person who could not read it.

See also [Supported features](Supported-features.md) and [Pilot limits](Pilot-limits.md).
