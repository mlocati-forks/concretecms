<?php

declare(strict_types=1);

namespace Concrete\Core\Api\Fractal\Transformer;

use Concrete\Core\Api\Fractal\Transformer\Traits\GetStackBlocksTrait;
use Concrete\Core\Api\Model\AbstractStack;
use Concrete\Core\Entity\Site\Site;
use Concrete\Core\Multilingual\Page\Section\Section;
use Concrete\Core\Page\Stack\Stack;
use League\Fractal\TransformerAbstract;

defined('C5_EXECUTE') or die('Access Denied.');

/**
 * What describing a stack and a global area share, since the core keeps the blocks of both in a stack.
 */
abstract class AbstractStackTransformer extends TransformerAbstract
{
    use GetStackBlocksTrait;

    /**
     * @var bool
     */
    protected $includeContents;

    /**
     * @var \Concrete\Core\Entity\Site\Site|null
     */
    protected $site;

    /**
     * @param bool $includeContents whether the blocks travel with what holds them
     * @param \Concrete\Core\Entity\Site\Site|null $site the site whose languages the localized versions are
     *                                                   limited to, NULL for every language a version was made for
     */
    public function __construct(bool $includeContents = false, ?Site $site = null)
    {
        $this->includeContents = $includeContents;
        $this->site = $site;
    }

    /**
     * @return array<string,mixed>
     */
    public function transform(Stack $stack): array
    {
        return $this->describe($stack)->jsonSerialize();
    }

    /**
     * Get what a client reads of a stack, or of the global area it holds the blocks of.
     */
    public function describe(Stack $stack): AbstractStack
    {
        $model = $this->createModel($stack);
        $model->id = (int) $stack->getCollectionID();
        $model->name = (string) $stack->getStackName();
        if ($this->includeContents) {
            $model->blocks = $this->getStackBlocks($stack);
        } else {
            // the blocks are no part of the answer unless they were asked for
            unset($model->blocks);
        }
        $model->localized = $this->describeLocalized($stack);

        return $model;
    }

    /**
     * Get the model to describe a stack with, carrying what only its kind has.
     */
    abstract protected function createModel(Stack $stack): AbstractStack;

    /**
     * @return \Concrete\Core\Api\Model\LocalizedStack[]
     */
    protected function describeLocalized(Stack $stack): array
    {
        $localizedStackTransformer = $this->createLocalizedStackTransformer();
        $localized = [];
        foreach ($this->getLocalizedStacks($stack) as $localizedStack) {
            $localized[] = $localizedStackTransformer->describe($localizedStack);
        }

        return $localized;
    }

    protected function createLocalizedStackTransformer(): LocalizedStackTransformer
    {
        return new LocalizedStackTransformer($this->includeContents);
    }

    /**
     * A stack belongs to every site of the installation, and so do its localized versions: they are read
     * from the stack itself, because going through the languages of one site leaves out the versions made
     * for the languages of another.
     *
     * @return \Concrete\Core\Page\Stack\Stack[]
     */
    protected function getLocalizedStacks(Stack $stack): array
    {
        $localizedStacks = $stack->getLocalizedStacks();
        if ($this->site === null) {
            return $localizedStacks;
        }
        // the languages of a site are the multilingual sections its pages hang from
        $sectionIDs = array_map('intval', Section::getIDList($this->site));

        return array_values(array_filter($localizedStacks, static function (Stack $localized) use ($sectionIDs): bool {
            return in_array((int) $localized->getMultilingualSectionID(), $sectionIDs, true);
        }));
    }
}
