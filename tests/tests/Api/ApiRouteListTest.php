<?php

declare(strict_types=1);

namespace Concrete\Tests\Api;

use Concrete\Core\Api\ApiRouteList;
use Concrete\Core\Api\OpenApi\SourceRegistry;
use Concrete\Core\Routing\RouteActionFactoryInterface;
use Concrete\Core\Routing\Router;
use Concrete\Tests\TestCase;
use OpenApi\Generator;
use Symfony\Component\Routing\Matcher\UrlMatcher;
use Symfony\Component\Routing\RequestContext;
use Symfony\Component\Routing\RouteCollection;

defined('C5_EXECUTE') or die('Access Denied.');

class ApiRouteListTest extends TestCase
{
    /**
     * @var \Symfony\Component\Routing\RouteCollection|null
     */
    private static $routes;

    /**
     * @var array<string, array>|null
     */
    private static $operations;

    public function testBlockTypeRoutesAreRegistered(): void
    {
        $paths = self::getPaths();

        static::assertContains('/ccm/api/1.0/block_types', $paths);
        static::assertContains('/ccm/api/1.0/block_types/{blockTypeHandle}', $paths);
    }

    public function testTheFileSetRoutesAreRegistered(): void
    {
        $paths = self::getPaths();

        static::assertContains('/ccm/api/1.0/file_sets', $paths);
        static::assertContains('/ccm/api/1.0/file_sets/{fileSetID}', $paths);
    }

    public function testTheBoardRoutesAreRegistered(): void
    {
        $paths = self::getPaths();

        static::assertContains('/ccm/api/1.0/boards', $paths);
        static::assertContains('/ccm/api/1.0/boards/{boardID}', $paths);
        static::assertContains('/ccm/api/1.0/boards/{boardID}/instances', $paths);
    }

    public function testTheCalendarRoutesAreRegistered(): void
    {
        $paths = self::getPaths();

        static::assertContains('/ccm/api/1.0/calendars', $paths);
        static::assertContains('/ccm/api/1.0/calendars/{calendarID}', $paths);
        static::assertContains('/ccm/api/1.0/calendars/{calendarID}/events', $paths);
        static::assertContains('/ccm/api/1.0/calendars/{calendarID}/events/{eventID}', $paths);
    }

    public function testThePageTypesRouteIsRegistered(): void
    {
        static::assertContains('/ccm/api/1.0/page_types', self::getPaths());
    }

    public function testThePageTemplatesRouteIsRegistered(): void
    {
        static::assertContains('/ccm/api/1.0/page_templates', self::getPaths());
    }

    public function testThePageThemesRouteIsRegistered(): void
    {
        static::assertContains('/ccm/api/1.0/page_themes', self::getPaths());
    }

    public function testThePageFeedsRoutesAreRegistered(): void
    {
        $paths = self::getPaths();

        static::assertContains('/ccm/api/1.0/page_feeds', $paths);
        static::assertContains('/ccm/api/1.0/page_feeds/{pageFeedID}', $paths);
    }

    public function testTheExpressEntitiesRoutesAreRegistered(): void
    {
        $paths = self::getPaths();

        static::assertContains('/ccm/api/1.0/express_entities', $paths);
        static::assertContains('/ccm/api/1.0/express_entities/{entityID}', $paths);
    }

    public function testTheAttributeRoutesAreRegistered(): void
    {
        $paths = self::getPaths();

        static::assertContains('/ccm/api/1.0/attribute_categories', $paths);
        static::assertContains('/ccm/api/1.0/attribute_categories/{categoryHandle}/keys', $paths);
        static::assertContains('/ccm/api/1.0/attribute_types', $paths);
    }

    public function testTheSystemRoutesAreRegistered(): void
    {
        $paths = self::getPaths();

        static::assertContains('/ccm/api/1.0/system/info', $paths);
        static::assertContains('/ccm/api/1.0/system/guide', $paths);
        static::assertContains('/ccm/api/1.0/system/openapi', $paths);
        static::assertContains('/ccm/api/1.0/system/references', $paths);
        static::assertContains('/ccm/api/1.0/system/cache', $paths);
    }

    public function testTheLayoutPresetsRouteIsRegistered(): void
    {
        static::assertContains('/ccm/api/1.0/layout_presets', self::getPaths());
    }

    public function testTheStacksRouteIsRegistered(): void
    {
        static::assertContains('/ccm/api/1.0/stacks', self::getPaths());
    }

    public function testTheGlobalAreasRoutesAreRegistered(): void
    {
        $paths = self::getPaths();

        static::assertContains('/ccm/api/1.0/global_areas', $paths);
        static::assertContains('/ccm/api/1.0/global_areas/{globalAreaID}', $paths);
    }

    public function testTheSortBlocksRouteIsRegistered(): void
    {
        static::assertContains('/ccm/api/1.0/pages/{pageID}/{areaHandle}/sort', self::getPaths());
    }

    /**
     * The ID of a file is asked nothing of, so the routes are told apart by the order they are registered in.
     */
    public function testTheIncomingFilesAreNotTakenForAFile(): void
    {
        $routes = self::getRoutes();
        $matched = (new UrlMatcher($routes, new RequestContext('', 'GET')))->match('/ccm/api/1.0/files/incoming');

        static::assertSame('\\Concrete\\Core\\Api\\Controller\\Files::listIncomingFiles', $routes->get($matched['_route'])->getAction());
    }

    /**
     * A client reads in the specification which endpoints there are, and the router is what answers.
     */
    public function testEveryOperationOfTheSpecificationHasARoute(): void
    {
        $missing = array_diff(array_keys(self::getOperations()), array_keys(self::getApiRoutes()));

        static::assertSame([], array_values($missing));
    }

    public function testEveryRouteIsAnOperationOfTheSpecification(): void
    {
        $missing = array_diff(array_keys(self::getApiRoutes()), array_keys(self::getOperations()));

        static::assertSame([], array_values($missing));
    }

    /**
     * The scopes are written twice: on the route, which is what lets a token through, and in the
     * annotation, where a client reads the scope to ask for.
     */
    public function testEveryRouteTakesTheScopesItsOperationDeclares(): void
    {
        $routes = self::getApiRoutes();
        $different = [];
        foreach (self::getOperations() as $name => $operation) {
            if (!isset($routes[$name])) {
                continue;
            }
            $declared = [];
            foreach ($operation['security'] ?? [] as $security) {
                foreach ($security as $scopes) {
                    $declared = array_merge($declared, $scopes);
                }
            }
            $declared = array_values(array_unique($declared));
            $taken = $routes[$name]->getOption('oauth_scopes');
            $taken = array_values(array_filter(array_map('trim', is_array($taken) ? $taken : explode(',', (string) $taken)), 'strlen'));
            sort($declared);
            sort($taken);
            if ($declared !== $taken) {
                $different[$name] = ['route' => $taken, 'specification' => $declared];
            }
        }

        static::assertSame([], $different);
    }

    /**
     * The routes of the API, by method and path. The ones of the Express objects are left out: they
     * depend on the objects of the installation, and no annotation describes them.
     *
     * @return array<string, \Concrete\Core\Routing\Route>
     */
    private static function getApiRoutes(): array
    {
        $routes = [];
        foreach (self::getRoutes() as $route) {
            if (strpos($route->getPath(), '/ccm/api/1.0/') !== 0 || $route->hasDefault('objectHandle')) {
                continue;
            }
            foreach ($route->getMethods() as $method) {
                $routes["{$method} {$route->getPath()}"] = $route;
            }
        }

        return $routes;
    }

    /**
     * The operations of the specification, by method and path.
     *
     * @return array<string, array>
     */
    private static function getOperations(): array
    {
        if (self::$operations === null) {
            $sourceRegistry = new SourceRegistry();
            $sourceRegistry->addDefaultSources();
            $spec = json_decode((string) json_encode(Generator::scan($sourceRegistry->getSources())), true);
            self::$operations = [];
            foreach ($spec['paths'] as $path => $operations) {
                foreach (['get', 'post', 'put', 'delete', 'patch'] as $method) {
                    if (is_array($operations[$method] ?? null)) {
                        self::$operations[strtoupper($method) . ' ' . $path] = $operations[$method];
                    }
                }
            }
        }

        return self::$operations;
    }

    /**
     * @return string[]
     */
    private static function getPaths(): array
    {
        $paths = [];
        foreach (self::getRoutes() as $route) {
            $paths[] = $route->getPath();
        }

        return $paths;
    }

    /**
     * The routes of the API, loaded once in a router of their own: the one of the application is shared
     * with every other test, and what it already holds depends on the installation.
     */
    private static function getRoutes(): RouteCollection
    {
        if (self::$routes === null) {
            $router = new Router(new RouteCollection(), app(RouteActionFactoryInterface::class));
            $router->loadRouteList(new ApiRouteList());
            self::$routes = $router->getRoutes();
        }

        return self::$routes;
    }
}
