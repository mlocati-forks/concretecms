<?php

namespace Concrete\Core\Api\Controller;

use Concrete\Core\Application\ApplicationAwareInterface;
use Concrete\Core\Application\ApplicationAwareTrait;
use Concrete\Core\Area\Area;
use Concrete\Core\Area\ApiArea;
use Concrete\Core\Block\Block;
use Concrete\Core\Block\BlockType\BlockType;
use Concrete\Core\Api\Style\CustomStyleDescriber;
use Concrete\Core\Api\Style\CustomStyleFactory;
use Concrete\Core\Block\BlockType\TemplateCatalog;
use Concrete\Core\Entity\StyleCustomizer\Inline\StyleSet;
use Concrete\Core\Error\UserMessageException;
use Concrete\Core\Page\AreaRefresher;
use Concrete\Core\Page\Page;
use Concrete\Core\Page\Stack\Stack;
use Concrete\Core\Page\Theme\Theme;
use Concrete\Core\Permission\Checker;
use Concrete\Core\Api\ApiController;
use Concrete\Core\Area\Exception\AreaNotFoundException;
use Concrete\Core\Block\Exception\BlockNotFoundException;
use Concrete\Core\Block\Traits\GetBlockToEditTrait;
use Concrete\Core\Block\Traits\ValidateBlockRequestTrait;
use Concrete\Core\Block\Command\AddBlockToPageCommand;
use Concrete\Core\Block\Command\DeleteBlockCommand;
use Concrete\Core\Block\Command\SortAreaBlocksCommand;
use Concrete\Core\Block\Command\UpdatePageBlockCommand;
use Concrete\Core\Block\Controller\SaveMode;
use Concrete\Core\Api\Fractal\Transformer\AreaTransformer;
use Concrete\Core\Api\Fractal\Transformer\BaseBlockTransformer;
use Concrete\Core\Api\Fractal\Transformer\CollectionVersionTransformer;
use Concrete\Core\Api\Resources;
use Concrete\Core\Error\ErrorList\ErrorList;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Messenger\Exception\HandlerFailedException;

class Areas extends ApiController implements ApplicationAwareInterface
{

    use ApplicationAwareTrait;
    use GetBlockToEditTrait;
    use ValidateBlockRequestTrait;

    /**
     * @OA\Post(
     *     path="/ccm/api/1.0/pages/{pageID}/areas/refresh",
     *     tags={"areas"},
     *     operationId="refreshPageAreas",
     *     summary="Draws a page, so that the areas it has are the ones its template makes.",
     *     description="Draw a page, so that the areas it has are the ones its template makes. Call it after adding a page, after changing the theme or the template of one, and whenever a page comes back with no areas at all; then read them with GET /pages/{pageID}?includes=areas.",
     *     security={
     *         {"authorization": {"pages:add"}},
     *         {"authorization": {"pages:areas:add_block"}}
     *     },
     *     @OA\Parameter(
     *         name="pageID",
     *         in="path",
     *         description="ID of page",
     *         required=true,
     *         @OA\Schema(
     *             type="integer",
     *             format="int64"
     *         )
     *     ),
     *     @OA\Response(
     *         response=204,
     *         description="The page was drawn",
     *     ),
     * )
     */
    public function refreshAreas($pageID)
    {
        $page = Page::getByID($pageID);
        if (!$page || $page->isError()) {
            return $this->error(t('Page not found.'), 404);
        }
        $permissions = new Checker($page);
        if (!$permissions->canEditPageContents()) {
            return $this->error(t('You do not have permission to edit the contents of this page.'), 403);
        }
        $this->app->make(AreaRefresher::class)->refresh($page);

        return new Response('', Response::HTTP_NO_CONTENT);
    }

    /**
     * @OA\Put(
     *     path="/ccm/api/1.0/pages/{pageID}/{areaHandle}",
     *     tags={"areas"},
     *     operationId="updatePageArea",
     *     summary="Updates an area of a page.",
     *     security={
     *         {"authorization": {"pages:areas:update"}}
     *     },
     *     @OA\Parameter(
     *         name="pageID",
     *         in="path",
     *         description="ID of page",
     *         required=true,
     *         @OA\Schema(
     *             type="integer",
     *             format="int64"
     *         )
     *     ),
     *     @OA\Parameter(
     *         name="areaHandle",
     *         in="path",
     *         description="Area Name",
     *         required=true,
     *         @OA\Schema(
     *             type="string"
     *         )
     *     ),
     *     @OA\RequestBody(ref="#/components/requestBodies/UpdatedArea"),
     *     @OA\Response(
     *         response=200,
     *         description="Successful operation",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", ref="#/components/schemas/Area")
     *         ),
     *     ),
     *     @OA\Response(
     *         response=403,
     *         description="You do not have the proper permissions to access this resource."
     *     ),
     *     @OA\Response(
     *         response=404,
     *         description="Page not found"
     *     ),
     * )
     */
    public function updateArea($pageID, $areaHandle)
    {
        $content = json_decode($this->request->getContent(), true);

        $page = Page::getByID($pageID, 'RECENT');
        if (!$page || $page->isError()) {
            return $this->error(t('Page not found.'), 404);
        }
        // the answer carries the area of the most recent version, even when nothing is changed
        if (!(new Checker($page))->canViewPageVersions()) {
            return $this->error(t('You do not have access to read the most recent unapproved version of page.'), 403);
        }
        // an area the page has never drawn has no record of its own, and writing its style creates it
        $area = Area::getOrCreate($page, $areaHandle);
        $stack = null;
        if ($area->isGlobalArea()) {
            $stack = Stack::getByName($area->getAreaHandle());
            if (!$stack || $stack->isError()) {
                return $this->error(t('The stack of this global area could not be found.'), 404);
            }
        }

        $newCustomStyle = $this->getRequestedCustomStyle($content);
        if ($newCustomStyle === false) {
            $newStyleSet = false;
        } else {
            try {
                $newStyleSet = is_array($newCustomStyle) ? $this->app->make(CustomStyleFactory::class)->create($newCustomStyle) : null;
            } catch (UserMessageException $x) {
                return $this->error($x->getMessage(), 400);
            }
            $currentStyle = $page->getAreaCustomStyle($area);
            $currentStyleSet = $currentStyle === null ? null : $currentStyle->getStyleSet();
            if ($this->describeStyleSet($newStyleSet) === $this->describeStyleSet($currentStyleSet)) {
                // a request that leaves the custom style as it found it is asked nothing
                $newStyleSet = false;
            } elseif (!(new Checker($area))->canEditAreaDesign()) {
                return $this->error(t('You do not have permission to change the custom style of this area.'), 403);
            }
        }

        if ($newStyleSet !== false) {
            $this->setAreaCustomStyle($page, $area, $stack, $newStyleSet);
        }

        return $this->transform(new ApiArea(Page::getByID($pageID, 'RECENT'), $areaHandle), new AreaTransformer());
    }

    /**
     * @OA\Post(
     *     path="/ccm/api/1.0/pages/{pageID}/{areaHandle}",
     *     tags={"areas"},
     *     operationId="addBlockToPageArea",
     *     summary="Adds a block to a page area.",
     *     security={
     *         {"authorization": {"pages:areas:add_block"}}
     *     },
     *     @OA\Parameter(
     *         name="pageID",
     *         in="path",
     *         description="ID of page",
     *         required=true,
     *         @OA\Schema(
     *             type="integer",
     *             format="int64"
     *         )
     *     ),
     *     @OA\Parameter(
     *         name="areaHandle",
     *         in="path",
     *         description="Area Name",
     *         required=true,
     *         @OA\Schema(
     *             type="string"
     *         )
     *     ),
     *     @OA\RequestBody(ref="#/components/requestBodies/NewBlock"),
     *     @OA\Response(
     *         response=200,
     *         description="Successful operation",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", ref="#/components/schemas/Block")
     *         ),
     *     ),
     * )
     */
    public function addBlock($pageID, $areaHandle)
    {
        $content = json_decode($this->request->getContent(), true);
        $body = (array) ($content['value'] ?? []);

        $page = Page::getByID($pageID);
        if ($page && $page->isError() && $page->getError() == COLLECTION_NOT_FOUND) {
            return $this->error(t('Page not found.'), 404);
        }
        $area = Area::getOrCreate($page, $areaHandle);
        $blockType = BlockType::getByHandle($content['type']);
        if (!$blockType) {
            return $this->error(t('Invalid block type handle.'), 400);
        }
        $checker = new Checker($area);
        if (!$checker->canAddBlock($blockType)) {
            return $this->error(t('You do not have permission to add this block type to this area on this page.'), 403);
        }

        // a block is added with no custom template whether the request says so or says nothing
        $newCustomTemplate = (string) $this->getRequestedCustomTemplate($content);
        if ($newCustomTemplate !== '') {
            if (!$checker->canEditAreaContents()) {
                return $this->error(t('You do not have permission to set the custom template of a block in this area.'), 403);
            }
            $theme = $page->getCollectionThemeObject();
            $catalog = $this->app->make(TemplateCatalog::class);
            if (!$catalog->isValidCustomTemplate($blockType, $theme instanceof Theme ? $theme : null, $newCustomTemplate)) {
                return $this->error(t('The block type does not have a custom template with that handle.'), 400);
            }
        }

        $newCustomStyle = $this->getRequestedCustomStyle($content);
        $newStyleSet = null;
        if (is_array($newCustomStyle)) {
            try {
                $newStyleSet = $this->app->make(CustomStyleFactory::class)->create($newCustomStyle);
            } catch (UserMessageException $x) {
                return $this->error($x->getMessage(), 400);
            }
            // a custom style in which nothing holds gives the block nothing, and is asked nothing
            if ($newStyleSet !== null && !$checker->canEditAreaContents()) {
                return $this->error(t('You do not have permission to set the custom style of a block in this area.'), 403);
            }
        }

        $beforeBlock = null;
        if (($content['beforeBlockID'] ?? null) !== null && $content['beforeBlockID'] !== '') {
            $beforeBlockID = filter_var($content['beforeBlockID'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($beforeBlockID === false) {
                return $this->error(t('Invalid block ID.'), 400);
            }
            try {
                list(, $beforeBlock) = $this->getBlockToWorkWith($page, $areaHandle, $beforeBlockID);
            } catch (AreaNotFoundException $e) {
                return $this->error(t('Area not found.'), 404);
            } catch (BlockNotFoundException $e) {
                return $this->error(t('The block to place the new block before could not be found in this area.'), 404);
            }
        }

        $controller = $blockType->getController();
        $controller->setAreaObject($area);
        // the save() method wants the arguments the form of the block type would send
        $body = $controller->getApiHandler()->getSaveArgumentsFromApiValue($body, null);
        $errors = $controller->validate($body);
        if ($errors instanceof ErrorList && $errors->has()) {
            return $errors->createResponse(JsonResponse::HTTP_BAD_REQUEST);
        }

        $command = new AddBlockToPageCommand();
        $command->setPage($page);
        $command->setArea($area);
        $command->setBlockType($blockType);
        $command->setData($body);
        $command->setBeforeBlock($beforeBlock);
        $command->setSaveMode(SaveMode::SAVE_MODE_IMPORT);

        $block = $this->app->executeCommand($command);
        if ($newCustomTemplate !== '') {
            $this->setBlockCustomTemplate($block, $newCustomTemplate);
        }
        if ($newStyleSet !== null) {
            $newStyleSet->save();
            $block->setCustomStyleSet($newStyleSet);
        }
        $block->getController()->getApiHandler()->afterApiWrite($block);

        $transformer = new BaseBlockTransformer();
        $transformer->setDefaultIncludes(['page']);
        return $this->transform($block, $transformer, Resources::RESOURCE_BLOCKS);
    }

    /**
     * @OA\Put(
     *     path="/ccm/api/1.0/pages/{pageID}/{areaHandle}/sort",
     *     tags={"areas"},
     *     operationId="sortBlocksInPageArea",
     *     summary="Sorts the blocks of a page area.",
     *     security={
     *         {"authorization": {"pages:areas:update_block"}}
     *     },
     *     @OA\Parameter(
     *         name="pageID",
     *         in="path",
     *         description="ID of page",
     *         required=true,
     *         @OA\Schema(
     *             type="integer",
     *             format="int64"
     *         )
     *     ),
     *     @OA\Parameter(
     *         name="areaHandle",
     *         in="path",
     *         description="Area Name",
     *         required=true,
     *         @OA\Schema(
     *             type="string"
     *         )
     *     ),
     *     @OA\RequestBody(ref="#/components/requestBodies/SortedAreaBlocks"),
     *     @OA\Response(
     *         response=200,
     *         description="Successful operation",
     *         @OA\JsonContent(ref="#/components/schemas/SortedAreaBlocksResponse"),
     *     ),
     *     @OA\Response(
     *         response=403,
     *         description="You do not have the proper permissions to access this resource."
     *     ),
     *     @OA\Response(
     *         response=404,
     *         description="Page, area or block not found"
     *     ),
     * )
     */
    public function sortBlocks($pageID, $areaHandle)
    {
        $page = Page::getByID($pageID, 'RECENT');
        if (!$page || ($page->isError() && $page->getError() == COLLECTION_NOT_FOUND)) {
            return $this->error(t('Page not found.'), 404);
        }
        $area = Area::get($page, $areaHandle);
        if (!is_object($area)) {
            return $this->error(t('Area not found.'), 404);
        }
        $checker = new Checker($area);
        if (!$checker->canEditAreaContents()) {
            return $this->error(t('You do not have permission to sort the blocks of this area on this page.'), 403);
        }
        $content = json_decode($this->request->getContent(), true);
        if (!is_array($content['blockIDs'] ?? null)) {
            return $this->error(t('Missing the list of the IDs of the blocks of the area.'), 400);
        }
        $blockIDs = [];
        foreach ($content['blockIDs'] as $blockID) {
            $blockID = filter_var($blockID, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if ($blockID === false) {
                return $this->error(t('Invalid block ID.'), 400);
            }
            if (in_array($blockID, $blockIDs, true)) {
                return $this->error(t('Duplicated block ID: %s', $blockID), 400);
            }
            $blockIDs[] = $blockID;
        }

        $command = new SortAreaBlocksCommand();
        $command
            ->setPage($page)
            ->setArea($area)
            ->setBlockIDs($blockIDs)
        ;

        try {
            $sortedCollection = $this->app->executeCommand($command);
        } catch (HandlerFailedException $x) {
            $error = $x->getPrevious();
            if ($error instanceof \InvalidArgumentException) {
                return $this->error($error->getMessage(), 400);
            }
            if ($error instanceof BlockNotFoundException) {
                return $this->error(t('Block not found.'), 404);
            }

            throw $x;
        }

        $transformer = new CollectionVersionTransformer();

        return new JsonResponse([
            'area' => $areaHandle,
            'object' => Resources::RESOURCE_BLOCKS,
            'blockIDs' => $blockIDs,
            'version' => $transformer->transform($sortedCollection->getVersionObject()),
        ]);
    }

    /**
     * @OA\Delete(
     *     path="/ccm/api/1.0/pages/{pageID}/{areaHandle}/{blockID}",
     *     tags={"areas"},
     *     operationId="deleteBlockFromPageArea",
     *     summary="Deletes a block from a page area.",
     *     security={
     *         {"authorization": {"pages:areas:delete_block"}}
     *     },
     *     @OA\Parameter(
     *         name="pageID",
     *         in="path",
     *         description="ID of page",
     *         required=true,
     *         @OA\Schema(
     *             type="integer",
     *             format="int64"
     *         )
     *     ),
     *     @OA\Parameter(
     *         name="areaHandle",
     *         in="path",
     *         description="Area Name",
     *         required=true,
     *         @OA\Schema(
     *             type="string"
     *         )
     *     ),
     *     @OA\Parameter(
     *         name="blockID",
     *         in="path",
     *         description="ID of block",
     *         required=true,
     *         @OA\Schema(
     *             type="integer",
     *             format="int64"
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Successful operation",
     *         @OA\JsonContent(ref="#/components/schemas/DeletedAreaBlockResponse"),
     *     ),
     * )
     */
    public function deleteBlock($pageID, $areaHandle, $blockID)
    {
        $page = Page::getByID($pageID, 'RECENT');
        if ($page && $page->isError() && $page->getError() == COLLECTION_NOT_FOUND) {
            return $this->error(t('Page not found.'), 404);
        }

        try {
            list($area, $b) = $this->getBlockToWorkWith($page, $areaHandle, $blockID);
        } catch (AreaNotFoundException $e) {
            return $this->error(t('Area not found.'), 404);
        } catch (BlockNotFoundException $e) {
            return $this->error(t('Block not found.'), 404);
        }

        $checker = new Checker($b);
        if (!$checker->canDeleteBlock()) {
            return $this->error(t('You do not have permission to delete this block on this page.'), 403);
        }

        $blockToEdit = $this->getBlockToEdit($page, $area, $areaHandle, $blockID);
        $blockToEditPage = $blockToEdit->getBlockCollectionObject();
        $command = new DeleteBlockCommand(
            $blockToEdit->getBlockID(),
            $blockToEditPage->getCollectionID(),
            $blockToEditPage->getVersionID(),
            $areaHandle
        );

        $this->app->executeCommand($command);

        $transformer = new CollectionVersionTransformer();
        $version = $transformer->transform($blockToEditPage->getVersionObject());
        return new JsonResponse([
            'id' => $blockID,
            'object' => Resources::RESOURCE_BLOCKS,
            'deleted' => true,
            'version' => $version,
        ]);

    }

    /**
     * @OA\Put(
     *     path="/ccm/api/1.0/pages/{pageID}/{areaHandle}/{blockID}",
     *     tags={"areas"},
     *     operationId="updateBlockInPageArea",
     *     summary="Updates a block within a page area.",
     *     security={
     *         {"authorization": {"pages:areas:update_block"}}
     *     },
     *     @OA\Parameter(
     *         name="pageID",
     *         in="path",
     *         description="ID of page",
     *         required=true,
     *         @OA\Schema(
     *             type="integer",
     *             format="int64"
     *         )
     *     ),
     *     @OA\Parameter(
     *         name="areaHandle",
     *         in="path",
     *         description="Area Name",
     *         required=true,
     *         @OA\Schema(
     *             type="string"
     *         )
     *     ),
     *     @OA\Parameter(
     *         name="blockID",
     *         in="path",
     *         description="ID of block",
     *         required=true,
     *         @OA\Schema(
     *             type="integer",
     *             format="int64"
     *         )
     *     ),
     *     @OA\RequestBody(ref="#/components/requestBodies/UpdatedBlock"),
     *     @OA\Response(
     *         response=200,
     *         description="Successful operation",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", ref="#/components/schemas/Block")
     *         ),
     *     ),
     * )
     */
    public function updateBlock($pageID, $areaHandle, $blockID)
    {
        $content = json_decode($this->request->getContent(), true);

        $page = Page::getByID($pageID, 'RECENT');
        if ($page && $page->isError() && $page->getError() == COLLECTION_NOT_FOUND) {
            return $this->error(t('Page not found.'), 404);
        }

        try {
            list($area, $b) = $this->getBlockToWorkWith($page, $areaHandle, $blockID);
        } catch (AreaNotFoundException $e) {
            return $this->error(t('Area not found.'), 404);
        } catch (BlockNotFoundException $e) {
            return $this->error(t('Block not found.'), 404);
        }

        $checker = new Checker($b);
        if (!$checker->canEditBlock()) {
            return $this->error(t('You do not have permission to edit this block on this page.'), 403);
        }

        $newCustomTemplate = $this->getRequestedCustomTemplate($content);
        // a request that leaves the custom template as it found it is asked nothing
        if ($newCustomTemplate === (string) $b->getBlockFilename()) {
            $newCustomTemplate = null;
        } elseif ($newCustomTemplate !== null) {
            if (!$checker->canEditBlockCustomTemplate()) {
                return $this->error(t('You do not have permission to change the custom template of this block.'), 403);
            }
            $catalog = $this->app->make(TemplateCatalog::class);
            if ($newCustomTemplate !== '' && !$catalog->isValidCustomTemplateForBlock($b, $newCustomTemplate)) {
                return $this->error(t('The block type does not have a custom template with that handle.'), 400);
            }
        }

        $newCustomStyle = $this->getRequestedCustomStyle($content);
        if ($newCustomStyle === false) {
            $newStyleSet = false;
        } else {
            try {
                $newStyleSet = is_array($newCustomStyle) ? $this->app->make(CustomStyleFactory::class)->create($newCustomStyle) : null;
            } catch (UserMessageException $x) {
                return $this->error($x->getMessage(), 400);
            }
            $currentStyle = $b->getCustomStyle();
            $currentStyleSet = $currentStyle === null ? null : $currentStyle->getStyleSet();
            if ($this->describeStyleSet($newStyleSet) === $this->describeStyleSet($currentStyleSet)) {
                // a request that leaves the custom style as it found it is asked nothing
                $newStyleSet = false;
            } elseif (!$checker->canEditBlockDesign()) {
                return $this->error(t('You do not have permission to change the custom style of this block.'), 403);
            }
        }

        $body = $b->getController()->getApiHandler()->getSaveArgumentsFromApiValue((array) $content['value'], $b);
        $r = $this->validateBlock($b, $body);
        if ($r instanceof JsonResponse) {
            return $r;
        }

        $blockToEdit = $this->getBlockToEdit($page, $area, $areaHandle, $blockID);

        $command = new UpdatePageBlockCommand();
        $command->setPage($page);
        $command->setData($body);
        $command->setBlock($blockToEdit);
        $command->setSaveMode(SaveMode::SAVE_MODE_IMPORT);

        $block = $this->app->executeCommand($command);
        if ($newCustomTemplate !== null) {
            $this->setBlockCustomTemplate($block, $newCustomTemplate);
        }
        if ($newStyleSet !== false) {
            if ($newStyleSet === null) {
                $block->resetCustomStyle();
            } else {
                $newStyleSet->save();
                $block->setCustomStyleSet($newStyleSet);
            }
        }
        $block->getController()->getApiHandler()->afterApiWrite($block);

        $transformer = new BaseBlockTransformer();
        $transformer->setDefaultIncludes(['page']);

        return $this->transform($block, $transformer, Resources::RESOURCE_BLOCKS);
    }

    /**
     * @param mixed $content what the client sent, which is an array only when it sent an object
     *
     * @return string|null the custom template the request names, NULL when it names none
     */
    private function getRequestedCustomTemplate($content): ?string
    {
        if (!is_array($content) || !array_key_exists('custom_template', $content)) {
            return null;
        }

        return is_string($content['custom_template']) ? $content['custom_template'] : '';
    }

    /**
     * @param mixed $content what the client sent
     *
     * @return array<string,mixed>|null|false FALSE where the request says nothing of the custom style, NULL where it asks for none
     */
    private function getRequestedCustomStyle($content)
    {
        if (!is_array($content) || !array_key_exists('custom_style', $content)) {
            return false;
        }

        return is_array($content['custom_style']) ? $content['custom_style'] : null;
    }

    /**
     * Two custom styles are the same when a client reads the same thing of them, which is what settles
     * a request is asking for a change at all.
     *
     * @return array<string,mixed>|null
     */
    private function describeStyleSet(?StyleSet $styleSet): ?array
    {
        if ($styleSet === null) {
            return null;
        }

        return $this->app->make(CustomStyleDescriber::class)->describe($styleSet)->jsonSerialize();
    }

    /**
     * Set on an area the custom style a request asks for, NULL to take away the one it has.
     *
     * The custom style of a global area belongs to the stack behind it, so the stack is what the core
     * writes it on: a version of the page holding the area is made all the same and tied to the one of the
     * stack, so that approving the page publishes the custom style as well.
     *
     * @see \Concrete\Controller\Dialog\Area\Design::submit()
     */
    private function setAreaCustomStyle(Page $page, Area $area, ?Stack $stack, ?StyleSet $styleSet): void
    {
        if ($stack === null) {
            $version = $page->getVersionToModify();
            $areaToStyle = $area;
        } else {
            $version = $stack->getVersionToModify();
            $page->getVersionToModify()->relateVersionEdits($version);
            $areaToStyle = Area::getOrCreate($version, STACKS_AREA_NAME);
        }
        if ($styleSet === null) {
            $version->resetAreaCustomStyle($areaToStyle);
        } else {
            $styleSet->save();
            $version->setCustomStyleSet($areaToStyle, $styleSet);
        }
    }

    /**
     * Writing the custom template of a block does not refresh the block itself, and the answer is read
     * from it.
     */
    private function setBlockCustomTemplate(Block $block, string $customTemplate): void
    {
        $block->setCustomTemplate($customTemplate);
        $block->setTempFilename($customTemplate === '' ? null : $customTemplate);
    }
}
