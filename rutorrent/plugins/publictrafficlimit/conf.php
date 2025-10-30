<?php
// Default configuration for the Public Traffic Limit plugin.
// Copy this file to conf.php.local if you prefer to keep local overrides outside of version control.

$publictrafficlimitConf = array(
    // Master toggle for the plugin. Disable to stop any automatic enforcement.
    'enabled' => true,

    // Upload/download limits (KiB/s) applied to torrents considered "public".
    // Set to 0 to keep the direction unlimited.
    'upload_limit_kib'   => 250,
    'download_limit_kib' => 2500,

    // Minimum share ratio that allows a torrent to bypass the public limits.
    // For example, a value of 1.5 means torrents with ratio >= 1.5 will be left unlimited.
    'ratio_grace' => 1.0,

    // Apply limits immediately when the plugin is loaded.
    'apply_on_startup' => true,

    // While the ruTorrent UI is open, the plugin can re-apply the limits periodically.
    // Set in minutes. Use 0 to disable periodic refreshes from the web UI.
    'ui_refresh_minutes' => 15,

    // Treat trackers whose hostname matches ANY of these PCRE patterns as private, even if the torrent isn't flagged private.
    'private_tracker_patterns' => array(
        '/\\.whatcd\\./i',
        '/\\.redacted\\.ch$/i',
    ),

    // Treat trackers that match ANY of these PCRE patterns as public, even if marked private.
    'forced_public_patterns' => array(
        '/publictracker\\.example\\.org/i',
    ),
);
