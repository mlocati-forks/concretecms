<?php
namespace Concrete\Controller\Api;

use Concrete\Core\Api\OpenApi\SpecGenerator;
use Concrete\Core\Application\Application;
use Concrete\Core\Error\UserMessageHttpException;
use Concrete\Core\Permission\Checker;
use League\OAuth2\Server\Repositories\ClientRepositoryInterface;
use Symfony\Component\HttpFoundation\Response;

class OpenApi
{

    /**
     * @var SpecGenerator
     */
    protected $specGenerator;

    /**
     * @var Application
     */
    protected $app;

    public function __construct(SpecGenerator $specGenerator, ?Application $app = null)
    {
        $this->specGenerator = $specGenerator;
        $this->app = $app ?? app();
    }

    public function generate()
    {
        $checker = new Checker();
        if (!$checker->canAccessApi()) {
            throw new UserMessageHttpException(t('Access Denied.'), 403);
        }
        $r = $this->specGenerator->getSpec();
        
        return new Response($r->toYaml());
    }

    /**
     * @param string $clientId
     */
    public function generateForClient($clientId)
    {
        $checker = new Checker();
        if (!$checker->canAccessApi()) {
            throw new UserMessageHttpException(t('Access Denied.'), 403);
        }
        $client = $this->app->make(ClientRepositoryInterface::class)->findOneByIdentifier($clientId);
        if (!$client) {
            throw new UserMessageHttpException(t('Invalid API client.'), 404);
        }

        return new Response($this->specGenerator->getSpecForClient($client)->toYaml());
    }

}
