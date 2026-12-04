<?php

declare(strict_types=1);

namespace Concrete\Core\Api\Controller;

use Concrete\Core\Api\ApiController;
use Concrete\Core\Api\Fractal\Transformer\GlobalAreaTransformer;
use Concrete\Core\Api\Resources;
use Concrete\Core\Api\Traits\SupportsSiteTrait;
use Concrete\Core\Entity\Site\Site;
use Concrete\Core\Page\Stack\Stack;
use Concrete\Core\Page\Stack\StackList;
use League\Fractal\Resource\Collection;

defined('C5_EXECUTE') or die('Access Denied.');

class GlobalAreas extends ApiController
{
    use SupportsSiteTrait;

    /**
     * @OA\Get(
     *     path="/ccm/api/1.0/global_areas",
     *     tags={"global_areas"},
     *     operationId="getGlobalAreas",
     *     summary="List the global areas of the site, the areas showing the same blocks on every page that draws them",
     *     security={
     *         {"clientCredentials": {"global_areas:read"}},
     *         {"authorization": {"global_areas:read"}}
     *     },
     *     @OA\Parameter(
     *         name="include_contents",
     *         in="query",
     *         description="Whether the blocks of every global area and of its localized versions travel with them (default: false)",
     *         @OA\Schema(type="boolean")
     *     ),
     *     @OA\Parameter(
     *         name="site",
     *         in="query",
     *         description="ID of the site whose languages the localized versions are limited to, which GET /sites lists: left out, every localized version of every global area is answered, whatever language it was made for. A global area itself belongs to every site of this installation.",
     *         @OA\Schema(
     *             type="integer",
     *             format="int64"
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Successful operation",
     *         @OA\JsonContent(
     *             @OA\Property(
     *                 property="data",
     *                 type="array",
     *                 @OA\Items(ref="#/components/schemas/GlobalArea")
     *             )
     *         ),
     *     ),
     *     @OA\Response(
     *         response=400,
     *         description="This installation has no site of the ID the request names",
     *     ),
     * )
     *
     * @return \League\Fractal\Resource\Collection
     */
    public function listGlobalAreas()
    {
        $site = $this->getRequestedSite();
        $list = new StackList();
        $list
            ->setIncludeStacks(false)
            ->setIncludeFolders(false)
            ->setIncludeGlobalAreas(true)
        ;

        return new Collection($list->getResults(), $this->createTransformer($site), Resources::RESOURCE_GLOBAL_AREAS);
    }

    /**
     * @OA\Get(
     *     path="/ccm/api/1.0/global_areas/{globalAreaID}",
     *     tags={"global_areas"},
     *     operationId="getGlobalAreaById",
     *     summary="Find a global area by the ID of the page holding it",
     *     security={
     *         {"clientCredentials": {"global_areas:read"}},
     *         {"authorization": {"global_areas:read"}}
     *     },
     *     @OA\Parameter(
     *         name="globalAreaID",
     *         in="path",
     *         description="ID of the global area to return, or of one of its localized versions, which answers with the global area those belong to",
     *         required=true,
     *         @OA\Schema(
     *             type="integer",
     *             format="int64"
     *         )
     *     ),
     *     @OA\Parameter(
     *         name="include_contents",
     *         in="query",
     *         description="Whether the blocks of the global area and of its localized versions travel with it (default: false)",
     *         @OA\Schema(type="boolean")
     *     ),
     *     @OA\Parameter(
     *         name="site",
     *         in="query",
     *         description="ID of the site whose languages the localized versions are limited to, which GET /sites lists: left out, every localized version of the global area is answered, whatever language it was made for. A global area itself belongs to every site of this installation.",
     *         @OA\Schema(
     *             type="integer",
     *             format="int64"
     *         )
     *     ),
     *     @OA\Response(
     *         response=200,
     *         description="Successful operation",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", ref="#/components/schemas/GlobalArea")
     *         ),
     *     ),
     *     @OA\Response(
     *         response=400,
     *         description="This installation has no site of the ID the request names",
     *     ),
     *     @OA\Response(
     *         response=404,
     *         description="No global area of this installation has this ID",
     *     ),
     * )
     *
     * @param int|string $globalAreaID
     *
     * @return \League\Fractal\Resource\Item|\Symfony\Component\HttpFoundation\JsonResponse
     */
    public function read($globalAreaID)
    {
        $stack = Stack::getByID((int) $globalAreaID);
        if (!$stack instanceof Stack || $stack->isError()) {
            return $this->error(t('Global area not found.'), 404);
        }
        if (!$stack->isNeutralStack()) {
            // a localized version belongs to the global area it was made from, which is what a client works with
            $stack = $stack->getNeutralStack();
            if ($stack === null) {
                return $this->error(t('Global area not found.'), 404);
            }
        }
        // the stack type comes from the database as a string
        if ((int) $stack->getStackType() !== Stack::ST_TYPE_GLOBAL_AREA) {
            return $this->error(t('Global area not found.'), 404);
        }

        return $this->transform($stack, $this->createTransformer($this->getRequestedSite()), Resources::RESOURCE_GLOBAL_AREAS);
    }

    private function createTransformer(?Site $site): GlobalAreaTransformer
    {
        return new GlobalAreaTransformer($this->request->query->getBoolean('include_contents', false), $site);
    }
}
