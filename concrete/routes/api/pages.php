<?php

defined('C5_EXECUTE') or die('Access Denied.');

/**
 * @var Concrete\Core\Application\Application $app
 * @var Concrete\Core\Routing\Router $router
 */

$router->get('/pages', '\Concrete\Core\Api\Controller\Pages::listPages')
    ->setScopes('pages:read')
;

$router->get('/pages/{pageID}/children', '\Concrete\Core\Api\Controller\Pages::sitemapPages')
    ->setScopes('pages:read')
;

$router->post('/pages', '\Concrete\Core\Api\Controller\Pages::add')
    ->setScopes('pages:add')
;

$router->get('/pages/{pageID}', '\Concrete\Core\Api\Controller\Pages::read')
    ->setRequirement('pageID', '[0-9]+')
    ->setScopes('pages:read')
;

$router->put('/pages/{pageID}', '\Concrete\Core\Api\Controller\Pages::update')
    ->setRequirement('pageID', '[0-9]+')
    ->setScopes('pages:update')
;

$router->delete('/pages/{pageID}', '\Concrete\Core\Api\Controller\Pages::delete')
    ->setRequirement('pageID', '[0-9]+')
    ->setScopes('pages:delete')
;

