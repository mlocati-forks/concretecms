<?php

declare(strict_types=1);

namespace Concrete\Tests\Api;

use Concrete\Core\Api\ApiRouteList;
use Concrete\Core\Routing\Router;
use Concrete\Tests\TestCase;

defined('C5_EXECUTE') or die('Access Denied.');

class ApiRouteListTest extends TestCase
{
    public function testBlockTypeRoutesAreRegistered(): void
    {
        $paths = $this->getPaths();

        static::assertContains('/ccm/api/1.0/block_types', $paths);
        static::assertContains('/ccm/api/1.0/block_types/{blockTypeHandle}', $paths);
    }

    public function testTheFileSetRoutesAreRegistered(): void
    {
        $paths = $this->getPaths();

        static::assertContains('/ccm/api/1.0/file_sets', $paths);
        static::assertContains('/ccm/api/1.0/file_sets/{fileSetID}', $paths);
    }

    public function testTheBoardRoutesAreRegistered(): void
    {
        $paths = $this->getPaths();

        static::assertContains('/ccm/api/1.0/boards', $paths);
        static::assertContains('/ccm/api/1.0/boards/{boardID}', $paths);
        static::assertContains('/ccm/api/1.0/boards/{boardID}/instances', $paths);
    }

    public function testTheCalendarRoutesAreRegistered(): void
    {
        $paths = $this->getPaths();

        static::assertContains('/ccm/api/1.0/calendars', $paths);
        static::assertContains('/ccm/api/1.0/calendars/{calendarID}', $paths);
        static::assertContains('/ccm/api/1.0/calendars/{calendarID}/events', $paths);
        static::assertContains('/ccm/api/1.0/calendars/{calendarID}/events/{eventID}', $paths);
    }

    public function testThePageTypesRouteIsRegistered(): void
    {
        static::assertContains('/ccm/api/1.0/page_types', $this->getPaths());
    }

    public function testThePageTemplatesRouteIsRegistered(): void
    {
        static::assertContains('/ccm/api/1.0/page_templates', $this->getPaths());
    }

    public function testThePageThemesRouteIsRegistered(): void
    {
        static::assertContains('/ccm/api/1.0/page_themes', $this->getPaths());
    }

    public function testThePageFeedsRoutesAreRegistered(): void
    {
        $paths = $this->getPaths();

        static::assertContains('/ccm/api/1.0/page_feeds', $paths);
        static::assertContains('/ccm/api/1.0/page_feeds/{pageFeedID}', $paths);
    }

    public function testTheExpressEntitiesRoutesAreRegistered(): void
    {
        $paths = $this->getPaths();

        static::assertContains('/ccm/api/1.0/express_entities', $paths);
        static::assertContains('/ccm/api/1.0/express_entities/{entityID}', $paths);
    }

    public function testTheAttributeRoutesAreRegistered(): void
    {
        $paths = $this->getPaths();

        static::assertContains('/ccm/api/1.0/attribute_categories', $paths);
        static::assertContains('/ccm/api/1.0/attribute_categories/{categoryHandle}/keys', $paths);
        static::assertContains('/ccm/api/1.0/attribute_types', $paths);
    }

    public function testTheSystemRoutesAreRegistered(): void
    {
        $paths = $this->getPaths();

        static::assertContains('/ccm/api/1.0/system/info', $paths);
        static::assertContains('/ccm/api/1.0/system/guide', $paths);
        static::assertContains('/ccm/api/1.0/system/openapi', $paths);
        static::assertContains('/ccm/api/1.0/system/references', $paths);
        static::assertContains('/ccm/api/1.0/system/cache', $paths);
    }

    public function testTheLayoutPresetsRouteIsRegistered(): void
    {
        static::assertContains('/ccm/api/1.0/layout_presets', $this->getPaths());
    }

    public function testTheStacksRouteIsRegistered(): void
    {
        static::assertContains('/ccm/api/1.0/stacks', $this->getPaths());
    }

    public function testTheGlobalAreasRoutesAreRegistered(): void
    {
        $paths = $this->getPaths();

        static::assertContains('/ccm/api/1.0/global_areas', $paths);
        static::assertContains('/ccm/api/1.0/global_areas/{globalAreaID}', $paths);
    }

    public function testTheSortBlocksRouteIsRegistered(): void
    {
        static::assertContains('/ccm/api/1.0/pages/{pageID}/{areaHandle}/sort', $this->getPaths());
    }

    /**
     * @return string[]
     */
    private function getPaths(): array
    {
        $router = app(Router::class);
        $router->loadRouteList(new ApiRouteList());
        $paths = [];
        foreach ($router->getRoutes() as $route) {
            $paths[] = $route->getPath();
        }

        return $paths;
    }
}
