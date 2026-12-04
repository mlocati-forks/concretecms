<?php

declare(strict_types=1);

namespace Concrete\Core\Api\Model;

defined('C5_EXECUTE') or die('Access Denied.');

/**
 * What a stack and a global area share, since the core keeps the blocks of both in a stack.
 * It is no schema of the specification: each class extending it describes these properties in its own words.
 */
abstract class AbstractStack implements \JsonSerializable
{
    /**
     * @var int
     */
    public $id;

    /**
     * @var string
     */
    public $name;

    /**
     * @var array<string,mixed>[]|null
     */
    public $blocks;

    /**
     * @var \Concrete\Core\Api\Model\LocalizedStack[]
     */
    public $localized;

    /**
     * {@inheritdoc}
     *
     * @see \JsonSerializable::jsonSerialize()
     *
     * @return array<string,mixed>
     */
    public function jsonSerialize(): array
    {
        return (array) $this;
    }
}
