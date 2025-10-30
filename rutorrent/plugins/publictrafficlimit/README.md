# Public Traffic Limit (ruTorrent plugin)

The **Public Traffic Limit** plugin inspects every torrent handled by ruTorrent and applies per-torrent upload/download limits when the torrent belongs to a public tracker. Torrents flagged as private (through the torrent metadata) or whose tracker URLs match an allow-list remain unlimited.

The limits are enforced through rTorrent's native per-torrent rate controls, so they continue to work even if the ruTorrent UI is not open once they have been applied.

## Features

- Configurable upload and download limits (in KiB/s) for torrents on public trackers.
- Optional minimum seeding ratio before a torrent is exempt from public limits.
- Allow-list of tracker host patterns that should **never** be treated as public.
- Optional block-list of tracker host patterns that are always treated as public (useful when torrents are not flagged as private correctly).
- Re-applies the configuration to all torrents on ruTorrent startup, on demand from the toolbar button, via periodic background refresh while the UI is open, or through the included CLI helper for cron jobs.

## Installation

1. Copy the `publictrafficlimit` directory into `rutorrent/plugins/`.
2. Enable the plugin by adding it to the `plugins` array in ruTorrent's `conf/plugins.ini` (or via your preferred plugin manager).
3. Adjust the configuration in `conf.php` to match the limits you want to enforce.
4. (Optional) Add a cron entry using `php /path/to/rutorrent/plugins/publictrafficlimit/cli/apply.php` to periodically re-apply the limits even when the ruTorrent UI is not open.

## Configuration

All plugin settings live in `conf.php`:

- `enabled` &mdash; master toggle for the plugin.
- `upload_limit_kib` / `download_limit_kib` &mdash; limits for public torrents (KiB/s). `0` disables the limit.
- `ratio_grace` &mdash; torrents that have already seeded to at least this ratio are exempt from public limits.
- `private_tracker_patterns` &mdash; array of PCRE patterns that mark trackers as private even if the torrent is not flagged.
- `forced_public_patterns` &mdash; array of PCRE patterns that mark trackers as public even if the torrent claims to be private.
- `apply_on_startup` &mdash; apply limits as soon as the plugin loads.
- `ui_refresh_minutes` &mdash; periodic re-apply interval (minutes) while the ruTorrent UI is open. Set to `0` to disable.

After editing the configuration, refresh ruTorrent so the new values are loaded.

## Manual usage from the UI

The plugin adds a toolbar button labelled **Limit public torrents**. Clicking it immediately re-applies the current configuration. The operation log (bottom panel) receives a summary of the result.

## CLI helper

The `cli/apply.php` script reuses the same logic as the plugin action endpoint. Run it manually or schedule it via cron:

```bash
*/10 * * * * php /var/www/rutorrent/plugins/publictrafficlimit/cli/apply.php >/dev/null 2>&1
```

This keeps limits synced even when no one has ruTorrent open.

## Notes

- The plugin relies on the `d.is_private` flag exposed by rTorrent. If that flag is missing, the tracker patterns provide a fallback.
- Limits are applied using `d.set_up_rate` and `d.set_down_rate`, which expect bytes per second. The plugin converts the configured KiB/s limits accordingly.
- Returning a limit of `0` removes the rate cap for that direction.
- The plugin is idempotent: running it multiple times only reapplies the desired limits; it will not stack or double-apply rate changes.
