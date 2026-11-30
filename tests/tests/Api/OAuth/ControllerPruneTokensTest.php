<?php

declare(strict_types=1);

namespace Concrete\Tests\Api\OAuth;

use Concrete\Core\Api\OAuth\Controller;
use Concrete\Core\Config\Repository\Repository;
use Concrete\Core\Entity\OAuth\AccessToken;
use Concrete\Core\Entity\OAuth\AuthCode;
use Concrete\Core\Entity\OAuth\Client;
use Concrete\Core\Entity\OAuth\RefreshToken;
use Concrete\Core\Entity\OAuth\Scope;
use Concrete\Core\Validation\CSRF\Token;
use Concrete\TestHelpers\Database\ConcreteDatabaseTestCase;
use Doctrine\ORM\EntityManagerInterface;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use League\OAuth2\Server\AuthorizationServer;
use Mockery as M;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;

defined('C5_EXECUTE') or die('Access Denied.');

/**
 * The old tokens are deleted whenever a token is issued, to anybody.
 *
 * An access token lives much less than its refresh token: deleting the refresh tokens of the expired
 * access tokens took the authorization away from every client that was not asking for a token at that time.
 *
 * @covers \Concrete\Core\Api\OAuth\Controller
 */
class ControllerPruneTokensTest extends ConcreteDatabaseTestCase
{
    /**
     * @var \Concrete\Core\Entity\OAuth\Client|null
     */
    private $client;

    /**
     * {@inheritdoc}
     *
     * @see \Concrete\TestHelpers\Database\ConcreteDatabaseTestCase::getEntityClassNames()
     */
    protected function getEntityClassNames(): array
    {
        return [
            Scope::class,
            Client::class,
            AccessToken::class,
            RefreshToken::class,
            AuthCode::class,
        ];
    }

    public function testAnExpiredAccessTokenIsKeptWhileItsRefreshTokenIsValid(): void
    {
        [$accessTokenID, $refreshTokenID] = $this->createTokens('-2 hours', '+1 month');

        $this->issueAToken();

        static::assertTrue($this->exists(AccessToken::class, $accessTokenID));
        static::assertTrue($this->exists(RefreshToken::class, $refreshTokenID));
    }

    public function testAnExpiredAccessTokenIsDeletedWithItsExpiredRefreshToken(): void
    {
        [$accessTokenID, $refreshTokenID] = $this->createTokens('-2 months', '-1 month');

        $this->issueAToken();

        static::assertFalse($this->exists(AccessToken::class, $accessTokenID));
        static::assertFalse($this->exists(RefreshToken::class, $refreshTokenID));
    }

    public function testAnExpiredAccessTokenWithoutARefreshTokenIsDeleted(): void
    {
        [$accessTokenID] = $this->createTokens('-2 hours', null);

        $this->issueAToken();

        static::assertFalse($this->exists(AccessToken::class, $accessTokenID));
    }

    public function testAValidAccessTokenIsKept(): void
    {
        [$accessTokenID, $refreshTokenID] = $this->createTokens('+1 hour', '+1 month');
        [$accessTokenWithoutRefreshID] = $this->createTokens('+1 hour', null);

        $this->issueAToken();

        static::assertTrue($this->exists(AccessToken::class, $accessTokenID));
        static::assertTrue($this->exists(RefreshToken::class, $refreshTokenID));
        static::assertTrue($this->exists(AccessToken::class, $accessTokenWithoutRefreshID));
    }

    /**
     * @param string $accessTokenExpiry when the access token expires, relative to now
     * @param string|null $refreshTokenExpiry when its refresh token expires, or NULL for an access token without one
     *
     * @return array the ID of the access token, and the one of the refresh token (or NULL)
     */
    private function createTokens(string $accessTokenExpiry, ?string $refreshTokenExpiry): array
    {
        $entityManager = $this->entityManager();
        $accessToken = new AccessToken();
        $accessToken->setClient($this->getClient());
        $accessToken->setUserIdentifier(1);
        $accessToken->setExpiryDateTime(new \DateTimeImmutable($accessTokenExpiry));
        $entityManager->persist($accessToken);
        $refreshToken = null;
        if ($refreshTokenExpiry !== null) {
            $refreshToken = new RefreshToken();
            $refreshToken->setAccessToken($accessToken);
            $refreshToken->setExpiryDateTime(new \DateTimeImmutable($refreshTokenExpiry));
            $entityManager->persist($refreshToken);
        }
        $entityManager->flush();

        return [$accessToken->getIdentifier(), $refreshToken === null ? null : $refreshToken->getIdentifier()];
    }

    private function getClient(): Client
    {
        if ($this->client === null) {
            $client = new Client();
            $client->setName('Test client');
            // The rows of a test are still there when the next test runs
            $client->setClientKey('client-key-' . bin2hex(random_bytes(8)));
            $client->setClientSecret('client-secret');
            $client->setRedirectUri('https://client.example.com/callback');
            $this->entityManager()->persist($client);
            $this->entityManager()->flush();
            $this->client = $client;
        }

        return $this->client;
    }

    /**
     * Call the token endpoint, as any client asking for (or renewing) a token does.
     */
    private function issueAToken(): void
    {
        $oauthServer = M::mock(AuthorizationServer::class);
        $oauthServer->shouldReceive('respondToAccessTokenRequest')->once()->andReturn(new Response());
        $controller = new Controller(
            $oauthServer,
            $this->entityManager(),
            new ServerRequest('POST', 'https://example.com/oauth/2.0/token'),
            new Session(new MockArraySessionStorage()),
            M::mock(Token::class),
            M::mock(Repository::class)
        );

        $controller->token();

        $this->entityManager()->clear();
        $this->client = null;
    }

    private function exists(string $className, string $identifier): bool
    {
        return $this->entityManager()->find($className, $identifier) !== null;
    }

    private function entityManager(): EntityManagerInterface
    {
        return app(EntityManagerInterface::class);
    }
}
