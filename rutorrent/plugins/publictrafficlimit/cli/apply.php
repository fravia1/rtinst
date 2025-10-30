#!/usr/bin/env php
<?php
require_once dirname(__FILE__) . '/../../../php/util.php';
require_once dirname(__FILE__) . '/../../../php/xmlrpc.php';
require_once dirname(__FILE__) . '/../publictrafficlimit.php';

$conf = PublicTrafficLimit::loadConfig();
$result = PublicTrafficLimit::apply($conf);

echo json_encode($result, JSON_PRETTY_PRINT) . PHP_EOL;

exit(!empty($result['success']) ? 0 : 1);
