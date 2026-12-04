<?php

declare(strict_types=1);

namespace Concrete\Tests\Api\Controller;

use Concrete\Core\Api\Controller\System;
use Concrete\Core\Api\Guide\GuideGenerator;
use Concrete\Core\Api\OpenApi\SourceRegistry;
use Concrete\Core\Api\OpenApi\SpecGenerator;
use Concrete\Core\Application\Application;
use Concrete\Core\Cache\Command\ClearCacheCommand;
use Concrete\Core\Config\Repository\Repository;
use Concrete\Core\Http\Request;
use Concrete\Tests\TestCase;
use Mockery as M;
use OpenApi\Generator;
use Symfony\Component\Yaml\Yaml;

defined('C5_EXECUTE') or die('Access Denied.');

/**
 * @see \Concrete\Core\Api\Controller\System::openapi()
 * @see \Concrete\Core\Api\Controller\System::guide()
 * @see \Concrete\Core\Api\Controller\System::clearCache()
 */
class SystemTest extends TestCase
{
    public function testTheSpecificationIsServedAsJson(): void
    {
        $response = $this->getSpecification('');

        static::assertSame('application/json', $response->headers->get('Content-Type'));
        $specification = json_decode($response->getContent(), true);
        static::assertIsArray($specification);
        static::assertArrayHasKey('/ccm/api/1.0/system/openapi', $specification['paths']);
    }

    public function testTheSpecificationIsServedAsYaml(): void
    {
        $response = $this->getSpecification('yaml');

        static::assertSame('application/yaml', $response->headers->get('Content-Type'));
        $specification = Yaml::parse($response->getContent());
        static::assertIsArray($specification);
        static::assertArrayHasKey('/ccm/api/1.0/system/openapi', $specification['paths']);
    }

    public function testTheGuideIsServedAsMarkdown(): void
    {
        $guideGenerator = M::mock(GuideGenerator::class);
        $guideGenerator->shouldReceive('getGuide')->andReturn('# The API of this site');

        $response = (new System(Request::createFromGlobals(), $guideGenerator, M::mock(SpecGenerator::class)))->guide();

        static::assertSame('text/markdown; charset=' . APP_CHARSET, $response->headers->get('Content-Type'));
        static::assertSame('# The API of this site', $response->getContent());
    }

    public function testTheCacheIsClearedLeavingTheThumbnailsAndTheEmptyGlobalAreasAlone(): void
    {
        $app = $this->createApplicationClearingTheCache(false, false);

        $response = $this->createSystem(true, $app)->clearCache();

        static::assertSame(204, $response->getStatusCode());
        static::assertSame('', $response->getContent());
    }

    public function testTheThumbnailsAndTheEmptyGlobalAreasAreDeletedWhenAsked(): void
    {
        $app = $this->createApplicationClearingTheCache(true, true);

        $response = $this->createSystem(true, $app, ['thumbnails' => 'true', 'empty_global_areas' => 'true'])->clearCache();

        static::assertSame(204, $response->getStatusCode());
    }

    public function testTheCacheIsNotClearedForARequestThatMayNot(): void
    {
        $app = M::mock(Application::class);
        $app->shouldNotReceive('executeCommand');

        $response = $this->createSystem(false, $app)->clearCache();

        static::assertSame(403, $response->getStatusCode());
    }

    /**
     * Get an application that expects the cache to be cleared once, this way.
     *
     * @return \Concrete\Core\Application\Application&\Mockery\MockInterface
     */
    private function createApplicationClearingTheCache(bool $thumbnails, bool $emptyGlobalAreas): Application
    {
        $config = M::mock(Repository::class);
        $config->shouldReceive('set')->once()->with('concrete.cache.clear.thumbnails', $thumbnails);
        $app = M::mock(Application::class);
        $app->shouldReceive('make')->with('config')->andReturn($config);
        $app->shouldReceive('executeCommand')->once()->with(M::on(static function ($command) use ($emptyGlobalAreas): bool {
            return $command instanceof ClearCacheCommand && $command->doClearGlobalAreas() === $emptyGlobalAreas && $command->logCacheClear();
        }));

        return $app;
    }

    /**
     * @param bool $mayClearCache whether the request carries a user who may open the page of the
     *                            dashboard that clears the cache
     * @param array<string,string> $query
     */
    private function createSystem(bool $mayClearCache, Application $app, array $query = []): System
    {
        $request = Request::createFromGlobals();
        $request->query->add($query);
        $system = new class ($request, M::mock(GuideGenerator::class), M::mock(SpecGenerator::class), $mayClearCache) extends System {
            /**
             * @var bool
             */
            private $mayClearCache;

            public function __construct(Request $request, GuideGenerator $guideGenerator, SpecGenerator $specGenerator, bool $mayClearCache)
            {
                parent::__construct($request, $guideGenerator, $specGenerator);
                $this->mayClearCache = $mayClearCache;
            }

            /**
             * {@inheritdoc}
             *
             * @see \Concrete\Core\Api\Controller\System::canClearCache()
             */
            protected function canClearCache(): bool
            {
                return $this->mayClearCache;
            }
        };
        $system->setApplication($app);

        return $system;
    }

    /**
     * @return \Symfony\Component\HttpFoundation\Response
     */
    private function getSpecification(string $format)
    {
        $request = Request::createFromGlobals();
        if ($format !== '') {
            $request->query->set('format', $format);
        }
        $sourceRegistry = new SourceRegistry();
        $sourceRegistry->addDefaultSources();
        // the real one adds to the specification the Express objects of the site, which live in the database
        $specGenerator = M::mock(SpecGenerator::class);
        $specGenerator->shouldReceive('getSpec')->andReturn(Generator::scan($sourceRegistry->getSources()));

        return (new System($request, M::mock(GuideGenerator::class), $specGenerator))->openapi();
    }
}
