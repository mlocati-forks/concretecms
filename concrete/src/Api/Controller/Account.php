<?php

namespace Concrete\Core\Api\Controller;

use Concrete\Core\Application\ApplicationAwareInterface;
use Concrete\Core\Application\ApplicationAwareTrait;
use Concrete\Core\Error\ErrorList\ErrorList;
use Concrete\Core\User\User;
use Concrete\Core\Api\Fractal\Transformer\UserTransformer;
use Concrete\Core\Api\Resources;
use League\Fractal\Resource\Item;

class Account implements ApplicationAwareInterface
{

    use ApplicationAwareTrait;

    /**
     * @var User
     */
    protected $user;

    public function __construct(User $user)
    {
        $this->user = $user;
    }

    /**
     * @OA\Get(
     *     path="/ccm/api/1.0/account",
     *     operationId="getAccount",
     *     tags={"account"},
     *     security={
     *         {"authorization": {"account:read"}}
     *     },
     *     @OA\Response(
     *         response=200,
     *         description="The currently logged in User",
     *         @OA\JsonContent(
     *             @OA\Property(property="data", ref="#/components/schemas/User")
     *         ),
     *     ),
     *     @OA\Response(
     *         response=403,
     *         description="The request carries no user, as a token of the client credentials flow does",
     *     ),
     * )
     */
    public function read()
    {
        if ($this->user->isRegistered()) {
            $info = $this->user->getUserInfoObject();
            return new Item($info, $this->app->make(UserTransformer::class), Resources::RESOURCE_USERS);
        } else {
            $errors = new ErrorList();
            $errors->add(t('There is no user associated with this request.'));

            return $errors->createResponse(403);
        }

    }

}
