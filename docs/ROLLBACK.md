# Rolling back Performant Warranty Registration

For a site owner or a support person. Each claim names the file that makes it true.

## Before you change anything

1. Back up the site's database and `wp-content/uploads` (the plugin writes nothing to disk; the database holds every registration).
2. Keep the zip of the version you are running, so you can put it back.

## Going back to the previous zip

1. Tick **Keep registrations and settings when the plugin is deleted** on Tools → Warranty Registrations (the switch is in the settings panel on that screen). Without it, deleting the plugin removes your registrations. (`src/Admin/SettingsPanel.php`, `src/Core/Settings.php`)
2. Deactivate the plugin, then delete it. Nothing is removed on deactivation: there is no deactivation hook, and no background job runs. (`src/Lifecycle.php`, `performant-warranty-registration.php`)
3. Upload the previous zip under Plugins → Add New → Upload Plugin, and activate it.
4. Check Tools → Warranty Registrations. The status header should be green. If it is red with "Repair", press Repair. (`src/Status/Header.php`)

Installing an older zip never removes registrations. Upgrades only add to the table: a migration runs only when the stored table version is behind the code, and it does not delete or rewrite a registration's values. (`src/Lifecycle.php` `run_migrations`, `src/Registration/Table.php`)

If you skip step 1, deleting the plugin removes the table and the settings. To get them back, restore the database backup you made before you started.

## What deactivating stops and keeps

| | After deactivation |
| --- | --- |
| Registrations (the database table) | Kept |
| Settings, the privacy text and the warranty lengths | Kept |
| The form block | Prints nothing (the block is not registered) |
| The `[performant_warranty_form]` shortcode | Shows as its own text until the plugin is active again |
| Emails | Stop: nothing is sent to customers or the owner |
| Scheduled events | None exist, so none are removed |

(`src/Form/Block.php`, `src/Form/Shortcode.php`, `src/Lifecycle.php`; the readme FAQ says the same.)

## What the plugin leaves in the database

Everything carries the prefix `perfwarranty_`.

| Item | Kind | Removed on delete, when "keep" is not ticked | Removed on delete, when "keep" is ticked |
| --- | --- | --- | --- |
| `{prefix}perfwarranty_registrations` | Table: the registrations | Yes | No |
| `perfwarranty_settings` | Option: switches, hidden fields, texts, warranty lengths | Yes | No |
| `perfwarranty_db_version` | Option: table version | Yes | No |
| `perfwarranty_last_mail_error` | Option: the last failed email, if any | Yes | No |
| `perfwarranty_keep_data` | Option: the keep choice | Yes | Yes (the choice is removed, so a later delete removes the data) |
| `perfwarranty_rl_*`, `perfwarranty_turned_away`, `perfwarranty_insights` | Transients: rate-limit counters, turned-away count, insights | Yes | Yes |
| `perfwarranty_settings_error_*`, `perfwarranty_terms_error_*` | Transients: one-off messages after a failed save | Yes | Yes |

On a multisite network, each site's items are removed, and the network's own `perfwarranty_` settings too. (`src/Lifecycle.php` `uninstall`, `uninstall_site`; `uninstall.php`.)

Post meta, user meta and cookies: none are written. (No `add_post_meta`, `update_user_meta` or `setcookie` call exists in `src/`.)

## Checking it worked

- After a delete with "keep" ticked, the table and the settings option are still in the database: `wp db query "SHOW TABLES LIKE '%perfwarranty%'"` lists the table, and `wp option get perfwarranty_settings` returns the values.
- After a delete without "keep", neither is present.
