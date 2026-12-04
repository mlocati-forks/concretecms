<?php

namespace Concrete\Core\Api\Controller;

use Concrete\Core\Api\ApiController;
use Concrete\Core\Api\ReferenceCatalog;
use Concrete\Core\Api\Fractal\Transformer\ReferenceKindTransformer;
use Concrete\Core\Api\Guide\GuideGenerator;
use Concrete\Core\Api\OpenApi\SpecGenerator;
use Concrete\Core\Api\Resources;
use Concrete\Core\Cache\Command\ClearCacheCommand;
use Concrete\Core\Http\Request;
use Concrete\Core\Page\Page;
use Concrete\Core\Permission\Checker;
use Concrete\Core\System\Info;
use Concrete\Core\System\InfoTransformer;
use Concrete\Core\User\User;
use League\Fractal\Resource\Collection;
use League\Fractal\Resource\Item;
use Symfony\Component\HttpFoundation\Response;

class System extends ApiController
{

    /**
     * @var \Concrete\Core\Api\Guide\GuideGenerator
     */
    protected $guideGenerator;

    /**
     * @var \Concrete\Core\Api\OpenApi\SpecGenerator
     */
    protected $specGenerator;

    public function __construct(Request $request, GuideGenerator $guideGenerator, SpecGenerator $specGenerator)
    {
        parent::__construct($request);
        $this->guideGenerator = $guideGenerator;
        $this->specGenerator = $specGenerator;
    }

    /**
     * @OA\Get(
     *     path="/ccm/api/1.0/system/info",
     *     tags={"system"},
     *     operationId="getSystemInfo",
     *     summary="Describe this installation: the version it runs, the packages it holds, the PHP it is served by",
     *     security={
     *         {"clientCredentials": {"system:info:read"}},
     *         {"authorization": {"system:info:read"}}
     *     },
     *     @OA\Response(
     *         response=200,
     *         description="Successful operation",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", ref="#/components/schemas/SystemInfo")
     *         ),
     *     ),
     * )
     */
    public function info()
    {
        return new Item(new Info(), new InfoTransformer());
    }

    /**
     * @OA\Get(
     *     path="/ccm/api/1.0/system/openapi",
     *     tags={"system"},
     *     operationId="getOpenApiSpecification",
     *     summary="Get the OpenAPI specification of this installation",
     *     security={
     *         {"clientCredentials": {"system:openapi:read"}},
     *         {"authorization": {"system:openapi:read"}}
     *     },
     *     @OA\Parameter(
     *         name="format",
     *         in="query",
     *         description="The format of the specification (default: json)",
     *         @OA\Schema(
     *             type="string",
     *             enum={"json", "yaml"}
     *         )
     *     ),
     *     @OA\Response(response="200", description="The OpenAPI specification of this installation")
     * )
     *
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function openapi()
    {
        $spec = $this->specGenerator->getSpec();
        if (strtolower((string) $this->request->query->get('format', 'json')) === 'yaml') {
            return new Response($spec->toYaml(), Response::HTTP_OK, ['Content-Type' => 'application/yaml']);
        }

        return new Response($spec->toJson(), Response::HTTP_OK, ['Content-Type' => 'application/json']);
    }

    /**
     * @OA\Get(
     *     path="/ccm/api/1.0/system/references",
     *     tags={"system"},
     *     operationId="getReferenceKinds",
     *     summary="List the kinds of thing that a field of a value names, the ones x-concrete-reference carries",
     *     security={
     *         {"clientCredentials": {"definitions:read"}},
     *         {"authorization": {"definitions:read"}}
     *     },
     *     @OA\Response(
     *         response=200,
     *         description="Successful operation",
     *         @OA\JsonContent(
     *             @OA\Property(
     *                 property="data",
     *                 type="array",
     *                 @OA\Items(ref="#/components/schemas/ReferenceKind")
     *             )
     *         ),
     *     ),
     * )
     *
     * @return \League\Fractal\Resource\Collection
     */
    public function references()
    {
        $catalog = $this->app->make(ReferenceCatalog::class);

        return new Collection($catalog->getList(), new ReferenceKindTransformer(), Resources::RESOURCE_REFERENCE_KINDS);
    }

    /**
     * @OA\Get(
     *     path="/ccm/api/1.0/system/guide",
     *     tags={"system"},
     *     operationId="getSystemGuide",
     *     summary="Get the guide that tells how this installation expects its API to be used",
     *     security={
     *         {"clientCredentials": {"definitions:read"}},
     *         {"authorization": {"definitions:read"}}
     *     },
     *     @OA\Response(
     *         response="200",
     *         description="The guide of the API, in markdown format",
     *         @OA\MediaType(
     *             mediaType="text/markdown",
     *             @OA\Schema(type="string")
     *         )
     *     )
     * )
     *
     * @return \Symfony\Component\HttpFoundation\Response
     */
    public function guide()
    {
        return new Response(
            $this->guideGenerator->getGuide(),
            Response::HTTP_OK,
            ['Content-Type' => 'text/markdown; charset=' . APP_CHARSET]
        );
    }

    /**
     * @OA\Delete(
     *     path="/ccm/api/1.0/system/cache",
     *     tags={"system"},
     *     operationId="clearCache",
     *     summary="Clear the cache of this installation, as the Clear Cache page of the dashboard does",
     *     description="Clear the cache of this installation, as the Clear Cache page of the dashboard does. Call it once after a set of changes that pages other than the changed ones show, like the blocks of a stack or of a global area, where the site caches its pages: every page is drawn again afterwards, which is heavy on a busy site.",
     *     security={
     *         {"authorization": {"system:cache:clear"}}
     *     },
     *     @OA\Parameter(
     *         name="empty_global_areas",
     *         in="query",
     *         description="Whether the global areas that never held a block are deleted as well, which the dashboard always does (default: false)",
     *         @OA\Schema(type="boolean")
     *     ),
     *     @OA\Parameter(
     *         name="thumbnails",
     *         in="query",
     *         description="Whether the thumbnails of the files are deleted as well, to be made again as they are asked for (default: false, whatever the dashboard is set to)",
     *         @OA\Schema(type="boolean")
     *     ),
     *     @OA\Response(
     *         response=204,
     *         description="The cache was cleared",
     *     ),
     *     @OA\Response(
     *         response=403,
     *         description="The request carries no user, as a token of the client credentials flow does, or that user may not open the Clear Cache page of the dashboard",
     *     ),
     * )
     */
    public function clearCache(): Response
    {
        if (!$this->canClearCache()) {
            return $this->error(t('You do not have permission to clear the cache.'), 403);
        }
        // the command reads this from the configuration: it is set for this request only, where the dashboard saves it
        $this->app->make('config')->set('concrete.cache.clear.thumbnails', $this->request->query->getBoolean('thumbnails', false));
        $command = new ClearCacheCommand();
        $command->setLogCacheClear(true);
        // left alone unless asked for: an empty global area may be one a client is about to fill
        $command->setClearGlobalAreas($this->request->query->getBoolean('empty_global_areas', false));
        $this->app->executeCommand($command);

        return new Response('', Response::HTTP_NO_CONTENT);
    }

    protected function canClearCache(): bool
    {
        if (!$this->app->make(User::class)->isRegistered()) {
            return false;
        }
        $page = Page::getByPath('/dashboard/system/optimization/clearcache');

        // the checker answers through its magic call, which gives an integer
        return $page instanceof Page && !$page->isError() && (bool) (new Checker($page))->canViewPage();
    }

}
