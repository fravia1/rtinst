<?php
require_once dirname(__FILE__) . '/../../php/util.php';
require_once dirname(__FILE__) . '/../../php/settings.php';
require_once dirname(__FILE__) . '/publictrafficlimit.php';

$conf = PublicTrafficLimit::loadConfig();

$settings = rTorrentSettings::getInstance();
$settings->registerPlugin('publictrafficlimit');

if(!empty($conf['apply_on_startup']))
{
    // Apply limits silently when ruTorrent loads the plugin so we do not rely on the web UI being opened.
    PublicTrafficLimit::apply($conf);
}
