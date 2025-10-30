<?php
require_once dirname(__FILE__) . '/../../php/util.php';
require_once dirname(__FILE__) . '/../../php/xmlrpc.php';
require_once dirname(__FILE__) . '/publictrafficlimit.php';

$conf = PublicTrafficLimit::loadConfig();

$mode = null;
if(isset($_REQUEST['mode']))
{
    $mode = $_REQUEST['mode'];
}
elseif(php_sapi_name() === 'cli')
{
    global $argv;
    if(isset($argv[1]))
    {
        $mode = $argv[1];
    }
}

if($mode === null)
{
    $mode = 'apply';
}

switch($mode)
{
    case 'config':
        $result = PublicTrafficLimit::getFrontendConfig($conf);
        break;
    case 'apply':
    default:
        $result = PublicTrafficLimit::apply($conf);
        break;
}

if(php_sapi_name() === 'cli')
{
    echo json_encode($result, JSON_PRETTY_PRINT) . PHP_EOL;
}
else
{
    cachedEcho(json_encode($result), 'application/json');
}
