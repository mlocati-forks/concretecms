<?php

use Concrete\Core\System\Info;
use Concrete\Core\System\InfoTransformer;
use League\Fractal\Resource\Item;

defined('C5_EXECUTE') or die('Access Denied.');

/**
 * @var Concrete\Core\Application\Application $app
 * @var Concrete\Core\Routing\Router $router
 */

$router->get('/system/info', '\Concrete\Core\Api\Controller\System::info')->setScopes('system:info:read');
$router->get('/system/openapi', '\Concrete\Core\Api\Controller\System::openapi')->setScopes('system:openapi:read');
$router->get('/system/guide', '\Concrete\Core\Api\Controller\System::guide')->setScopes('definitions:read');
$router->get('/system/references', '\Concrete\Core\Api\Controller\System::references')->setScopes('definitions:read');
$router->delete('/system/cache', '\Concrete\Core\Api\Controller\System::clearCache')->setScopes('system:cache:clear');
