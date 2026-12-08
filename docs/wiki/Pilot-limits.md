Written against the unreleased `main` branch.

The plugin is in a pilot. These areas need separate validation or implementation:

- Admin Columns Pro filter presets.
- Gravity Forms entry views.
- Third-party columns without an active provider.
- Complex ACF fields and arbitrary custom field editing.

Other limits:

- **Imported views can keep column definitions for other active plugins.** Review the headings and values before removing the original plugin from a production site.
- **Saved layouts are local to the site.** On multisite, import on each site being tested.
- **Views imported with `0.1.0` need an access review** before broader rollout. See [Showing a view to some users only](Showing-a-view-to-some-users-only.md).
- No production data, deployment or release is covered by the pilot.
