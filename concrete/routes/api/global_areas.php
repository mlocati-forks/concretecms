<?php

declare(strict_types=1);

defined('C5_EXECUTE') or die('Access Denied.');

/**
 * @var Concrete\Core\Application\Application $app
 * @var Concrete\Core\Routing\Router $router
 */

$router->get('/global_areas', '\Concrete\Core\Api\Controller\GlobalAreas::listGlobalAreas')
    ->setScopes('global_areas:read')
;

$router->get('/global_areas/{globalAreaID}', '\Concrete\Core\Api\Controller\GlobalAreas::read')
    ->setRequirement('globalAreaID', '[0-9]+')
    ->setScopes('global_areas:read')
;
