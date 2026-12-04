<?php

declare(strict_types=1);

namespace Concrete\Core\Api\Fractal\Transformer;

use Concrete\Core\Api\Model\AbstractStack;
use Concrete\Core\Api\Model\GlobalArea;
use Concrete\Core\Page\Stack\Stack;

defined('C5_EXECUTE') or die('Access Denied.');

class GlobalAreaTransformer extends AbstractStackTransformer
{
    /**
     * {@inheritdoc}
     *
     * @see \Concrete\Core\Api\Fractal\Transformer\AbstractStackTransformer::createModel()
     */
    protected function createModel(Stack $stack): AbstractStack
    {
        return new GlobalArea();
    }
}
