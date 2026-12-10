<?php

defined('C5_EXECUTE') or die('Access Denied.');

/**
 * @var Concrete\Core\Application\Application $app
 * @var Concrete\Core\Routing\Router $router
 */

$router->get('/users', '\Concrete\Core\Api\Controller\Users::listUsers')
    ->setScopes('users:read')
;

$router->get('/users/{userID}', '\Concrete\Core\Api\Controller\Users::read')
    ->setRequirement('userID', '[0-9]+')
    ->setScopes('users:read')
;

$router->post('/users', '\Concrete\Core\Api\Controller\Users::add')
    ->setScopes('users:add')
;

$router->put('/users/{userID}', '\Concrete\Core\Api\Controller\Users::update')
    ->setRequirement('userID', '[0-9]+')
    ->setScopes('users:update')
;

$router->post('/users/{userID}/change_password', '\Concrete\Core\Api\Controller\Users::changePassword')
    ->setRequirement('userID', '[0-9]+')
    ->setScopes('users:update')
;

$router->delete('/users/{userID}', '\Concrete\Core\Api\Controller\Users::delete')
    ->setRequirement('userID', '[0-9]+')
    ->setScopes('users:delete')
;
