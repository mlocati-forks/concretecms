<?php

defined('C5_EXECUTE') or die('Access Denied.');

/**
 * @var Concrete\Core\Application\Application $app
 * @var Concrete\Core\Routing\Router $router
 */

$router->get('/blocks/{blockID}', '\Concrete\Core\Api\Controller\Blocks::read')
    ->setRequirement('blockID', '[0-9]+')
    ->setScopes('blocks:read')
;

$router->delete('/blocks/{blockID}', '\Concrete\Core\Api\Controller\Blocks::delete')
    ->setRequirement('blockID', '[0-9]+')
    ->setScopes('blocks:delete')
;
