<?php

declare(strict_types=1);

namespace Concrete\Tests\Api\Stack;

use Concrete\Core\Api\Fractal\Transformer\BaseBlockTransformer;
use Concrete\Core\Api\Fractal\Transformer\GlobalAreaTransformer;
use Concrete\Core\Block\Block;
use Concrete\Core\Entity\Site\Site;
use Concrete\Core\Multilingual\Page\Section\Section;
use Concrete\Core\Page\Stack\Stack;
use Concrete\TestHelpers\Api\SchemaFieldsTrait;
use Concrete\Tests\TestCase;

defined('C5_EXECUTE') or die('Access Denied.');

/**
 * @see \Concrete\Core\Api\Fractal\Transformer\GlobalAreaTransformer
 */
class GlobalAreaTransformerTest extends TestCase
{
    use SchemaFieldsTrait;

    public function testAGlobalAreaIsDescribedWithThePageHoldingItsBlocks(): void
    {
        $globalArea = $this->createGlobalArea(301, 'Header Navigation');

        $transformed = self::asRead($this->createTransformer()->transform($globalArea));

        static::assertSame([
            'id' => 301,
            'name' => 'Header Navigation',
            'localized' => [],
        ], $transformed);
    }

    public function testTheBlocksOfAGlobalAreaComeFromItsOnlyAreaWhenAsked(): void
    {
        $globalArea = $this->createGlobalArea(301, 'Header Navigation');
        $block = $this->createMock(Block::class);
        $block->method('getBlockID')->willReturn(184);
        $block->method('getBlockTypeHandle')->willReturn('top_navigation_bar');
        $globalArea->method('getBlocks')->with(STACKS_AREA_NAME)->willReturn([$block]);

        $transformed = self::asRead($this->createTransformer(true)->transform($globalArea));

        $this->assertFieldsAre('GlobalArea', $transformed);
        static::assertSame([['id' => 184, 'type' => 'top_navigation_bar']], $transformed['blocks']);
    }

    public function testTheBlocksOfAGlobalAreaTheRequestMayNotReadAreNull(): void
    {
        $globalArea = $this->createGlobalArea(301, 'Header Navigation');
        $globalArea->expects(static::never())->method('getBlocks');

        $transformed = self::asRead($this->createTransformer(true, false)->transform($globalArea));

        static::assertNull($transformed['blocks']);
    }

    public function testTheLocalizedVersionsOfAGlobalAreaTravelWithIt(): void
    {
        $globalArea = $this->createGlobalArea(301, 'Header Navigation');
        $site = $this->createMock(Site::class);
        $site->method('getSiteID')->willReturn(2);
        $section = $this->createMock(Section::class);
        $section->method('getLocale')->willReturn('it_IT');
        $section->method('getSite')->willReturn($site);
        $localized = $this->createGlobalArea(302, 'Header Navigation');
        $localized->method('getMultilingualSection')->willReturn($section);

        $transformed = self::asRead($this->createTransformer(false, true, [$localized])->transform($globalArea));

        static::assertSame([
            ['locale' => 'it_IT', 'site_id' => 2, 'id' => 302],
        ], $transformed['localized']);
    }

    /**
     * @param \Concrete\Core\Page\Stack\Stack[] $localizedStacks the versions of the global area speaking
     *                                                           the language of a section of the site
     */
    private function createTransformer(bool $includeContents = false, bool $mayReadContents = true, array $localizedStacks = []): GlobalAreaTransformer
    {
        return new class ($includeContents, $mayReadContents, $localizedStacks) extends GlobalAreaTransformer {
            /**
             * @var bool
             */
            private $mayReadContents;

            /**
             * @var \Concrete\Core\Page\Stack\Stack[]
             */
            private $localizedStacks;

            /**
             * @param \Concrete\Core\Page\Stack\Stack[] $localizedStacks
             */
            public function __construct(bool $includeContents, bool $mayReadContents, array $localizedStacks)
            {
                parent::__construct($includeContents);
                $this->mayReadContents = $mayReadContents;
                $this->localizedStacks = $localizedStacks;
            }

            /**
             * {@inheritdoc}
             *
             * @see \Concrete\Core\Api\Fractal\Transformer\Traits\GetStackBlocksTrait::canReadStackContents()
             */
            protected function canReadStackContents(Stack $stack): bool
            {
                return $this->mayReadContents;
            }

            /**
             * {@inheritdoc}
             *
             * @see \Concrete\Core\Api\Fractal\Transformer\Traits\GetStackBlocksTrait::createBlockTransformer()
             */
            protected function createBlockTransformer(): BaseBlockTransformer
            {
                // the real one asks a block for its API value, which only a block of a real page can answer
                return new class extends BaseBlockTransformer {
                    /**
                     * {@inheritdoc}
                     *
                     * @see \Concrete\Core\Api\Fractal\Transformer\BaseBlockTransformer::transform()
                     */
                    public function transform(Block $block)
                    {
                        return ['id' => $block->getBlockID(), 'type' => $block->getBlockTypeHandle()];
                    }
                };
            }

            /**
             * {@inheritdoc}
             *
             * @see \Concrete\Core\Api\Fractal\Transformer\AbstractStackTransformer::getLocalizedStacks()
             */
            protected function getLocalizedStacks(Stack $stack): array
            {
                return $this->localizedStacks;
            }
        };
    }

    /**
     * @return \Concrete\Core\Page\Stack\Stack&\PHPUnit\Framework\MockObject\MockObject
     */
    private function createGlobalArea(int $id, string $name): Stack
    {
        $stack = $this->createMock(Stack::class);
        $stack->method('getCollectionID')->willReturn($id);
        $stack->method('getStackName')->willReturn($name);

        return $stack;
    }
}
