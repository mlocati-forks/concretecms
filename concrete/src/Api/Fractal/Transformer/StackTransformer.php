<?php

declare(strict_types=1);

namespace Concrete\Core\Api\Fractal\Transformer;

use Concrete\Core\Api\Model\AbstractStack;
use Concrete\Core\Api\Model\Stack as StackModel;
use Concrete\Core\Page\Page;
use Concrete\Core\Page\Stack\Stack;

defined('C5_EXECUTE') or die('Access Denied.');

class StackTransformer extends AbstractStackTransformer
{
    /**
     * {@inheritdoc}
     *
     * @see \Concrete\Core\Api\Fractal\Transformer\AbstractStackTransformer::createModel()
     */
    protected function createModel(Stack $stack): AbstractStack
    {
        $model = new StackModel();
        $model->folder = $this->getFolder($stack);

        return $model;
    }

    protected function getParentPage(Page $page): ?Page
    {
        $parentID = (int) $page->getCollectionParentID();
        $parent = $parentID === 0 ? null : Page::getByID($parentID);

        return $parent instanceof Page && !$parent->isError() ? $parent : null;
    }

    /**
     * @return string an empty string when the stack is filed in no folder
     */
    private function getFolder(Stack $stack): string
    {
        $names = [];
        $page = $this->getParentPage($stack);
        while ($page !== null && $page->getPageTypeHandle() === STACK_CATEGORY_PAGE_TYPE) {
            array_unshift($names, (string) $page->getCollectionName());
            $page = $this->getParentPage($page);
        }

        return implode('/', $names);
    }
}
