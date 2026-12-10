<?php

defined('C5_EXECUTE') or die('Access Denied.');

/**
 * @var Concrete\Core\Application\Application $app
 * @var Concrete\Core\Routing\Router $router
 */

$router->get('/files', '\Concrete\Core\Api\Controller\Files::listFiles')
    ->setScopes('files:read')
;

// before /files/{fileID}, which would take "incoming" for the ID of a file
$router->get('/files/incoming', '\Concrete\Core\Api\Controller\Files::listIncomingFiles')
    ->setScopes('files:add')
;

$router->get('/files/{fileID}', '\Concrete\Core\Api\Controller\Files::read')
    ->setScopes('files:read')
;

$router->post('/files', '\Concrete\Core\Api\Controller\Files::add')
    ->setScopes('files:add')
;

$router->put('/files/{fileID}', '\Concrete\Core\Api\Controller\Files::update')
    ->setScopes('files:update')
;

$router->post('/files/{fileID}/move', '\Concrete\Core\Api\Controller\Files::move')
    ->setScopes('files:update')
;

$router->delete('/files/{fileID}', '\Concrete\Core\Api\Controller\Files::delete')
    ->setScopes('files:delete')
;
