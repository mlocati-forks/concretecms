<?php

declare(strict_types=1);

namespace Concrete\Core\Api\Model;

defined('C5_EXECUTE') or die('Access Denied.');

/**
 * @OA\Schema(
 *     title="GlobalArea",
 * )
 */
class GlobalArea extends AbstractStack
{
    /**
     * @OA\Property(format="int64", title="Page ID", description="ID of the page holding the global area. The blocks of a global area live in the Main area of that page, which the areas endpoints work with: the pages drawing the global area hold none of them")
     *
     * @var int
     */
    public $id;

    /**
     * @OA\Property(title="Global Area Name", description="Handle of the area in the pages that draw it")
     *
     * @var string
     */
    public $name;

    /**
     * @OA\Property(type="array", nullable=true, title="Blocks", description="Blocks of the global area, answered only where include_contents is on. NULL when the request may not read them, and for no other reason: either it carries no user, as a token of the client credentials flow does, or that user may not view the page listing the stacks and the one holding this global area", @OA\Items(ref="#/components/schemas/Block"))
     *
     * @var array<string,mixed>[]|null
     */
    public $blocks;

    /**
     * @OA\Property(type="array", title="Localized versions", description="Versions of the global area speaking the language of a section of the site, each described the way the localized version of a stack is. Empty where the site speaks one language only", @OA\Items(ref="#/components/schemas/LocalizedStack"))
     *
     * @var \Concrete\Core\Api\Model\LocalizedStack[]
     */
    public $localized;
}
