<?php

declare(strict_types=1);

namespace Concrete\Tests\Api\Page;

use Concrete\Core\Api\Fractal\Transformer\CollectionVersionTransformer;
use Concrete\Core\Api\Fractal\Transformer\PageTransformer;
use Concrete\Core\Api\Fractal\Transformer\UserTransformer;
use Concrete\Core\Api\TokenScopes;
use Concrete\Core\Page\Collection\Version\Version;
use Concrete\Core\Page\Page;
use Concrete\Core\User\User;
use Concrete\Core\User\UserInfo;
use Concrete\Core\User\UserInfoRepository;
use Concrete\Tests\TestCase;
use League\Fractal\Manager;
use League\Fractal\Resource\Item;
use League\Fractal\Serializer\DataArraySerializer;

defined('C5_EXECUTE') or die('Access Denied.');

/**
 * Who wrote a version of a page, and who approved it.
 *
 * @see \Concrete\Core\Api\Fractal\Transformer\CollectionVersionTransformer
 */
class CollectionVersionTransformerTest extends TestCase
{
    /**
     * {@inheritdoc}
     *
     * @see \PHPUnit\Framework\TestCase::tearDown()
     */
    public function tearDown(): void
    {
        app()->forgetInstance(UserInfoRepository::class);
        app()->forgetInstance(TokenScopes::class);
        app()->forgetInstance(User::class);
        parent::tearDown();
    }

    public function testTheAuthorAndTheApproverAreHandedOverAsUsers(): void
    {
        $author = $this->createMock(UserInfo::class);
        $approver = $this->createMock(UserInfo::class);
        $this->giveTheUsers([7 => $author, 9 => $approver]);
        $transformer = new CollectionVersionTransformer();
        // the database gives the IDs as strings
        $version = $this->createVersion('7', '9');

        $included = $transformer->includeAuthor($version);
        static::assertInstanceOf(Item::class, $included);
        static::assertSame($author, $included->getData());
        static::assertInstanceOf(UserTransformer::class, $included->getTransformer());
        $included = $transformer->includeApprover($version);
        static::assertInstanceOf(Item::class, $included);
        static::assertSame($approver, $included->getData());
    }

    public function testAVersionNobodyApprovedHasNoApprover(): void
    {
        $this->giveTheUsers([7 => $this->createMock(UserInfo::class)]);
        $transformer = new CollectionVersionTransformer();

        static::assertNull($transformer->includeApprover($this->createVersion('7', null)));
        static::assertNull($transformer->includeApprover($this->createVersion('7', '0')));
    }

    public function testAUserThatIsNoMoreIsLeftOut(): void
    {
        $this->giveTheUsers([]);

        static::assertNull((new CollectionVersionTransformer())->includeAuthor($this->createVersion('7', null)));
    }

    public function testTheUsersAreHandedOverOnlyWhenAskedFor(): void
    {
        $transformer = new CollectionVersionTransformer();

        static::assertSame([], $transformer->getDefaultIncludes());
        static::assertSame(['author', 'approver'], $transformer->getAvailableIncludes());
    }

    /**
     * A page always comes with its version, so the users of that version are asked for through it.
     */
    public function testAPageHandsOverTheUsersOfItsVersion(): void
    {
        $author = $this->createMock(UserInfo::class);
        $author->method('getUserID')->willReturn(7);
        $this->giveTheUsers([7 => $author]);
        // a token that may not read the users is told who they are and nothing else
        $scopes = $this->createMock(TokenScopes::class);
        $scopes->method('has')->willReturn(false);
        app()->instance(TokenScopes::class, $scopes);
        app()->instance(User::class, $this->createMock(User::class));
        $page = $this->createMock(Page::class);
        $page->method('getVersionObject')->willReturn($this->createVersion('7', null));
        $pageTransformer = $this->getMockBuilder(PageTransformer::class)->disableOriginalConstructor()->onlyMethods(['transform'])->getMock();
        $pageTransformer->method('transform')->willReturn(['id' => 123]);

        $manager = new Manager();
        $manager->setSerializer(new DataArraySerializer());
        $manager->parseIncludes('version.author,version.approver');
        $answer = $manager->createData(new Item($page, $pageTransformer))->toArray();

        static::assertSame(['data' => ['id' => 7]], $answer['data']['version']['data']['author']);
        static::assertArrayNotHasKey('approver', $answer['data']['version']['data']);
    }

    /**
     * @param string|null $authorID
     * @param string|null $approverID
     */
    private function createVersion($authorID, $approverID): Version
    {
        $version = $this->createMock(Version::class);
        $version->method('getVersionAuthorUserID')->willReturn($authorID);
        $version->method('getVersionApproverUserID')->willReturn($approverID);

        return $version;
    }

    /**
     * @param array<int,\Concrete\Core\User\UserInfo> $users by their ID
     */
    private function giveTheUsers(array $users): void
    {
        $repository = $this->createMock(UserInfoRepository::class);
        $repository->method('getByID')->willReturnCallback(static function ($userID) use ($users) {
            return $users[$userID] ?? null;
        });
        app()->instance(UserInfoRepository::class, $repository);
    }
}
