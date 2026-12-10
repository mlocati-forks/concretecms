<?php
namespace Concrete\Core\Api\Fractal\Transformer;

use Concrete\Core\Api\Resources;
use Concrete\Core\Page\Collection\Version\Version;
use Concrete\Core\User\UserInfoRepository;
use League\Fractal\Resource\Item;
use League\Fractal\TransformerAbstract;

class CollectionVersionTransformer extends TransformerAbstract
{

    protected $availableIncludes = [
        'author',
        'approver',
    ];

    public function transform(Version $version)
    {
        $data = [];
        $data['id'] = $version->getVersionID();
        $data['is_approved'] = $version->isApproved();
        $data['is_new'] = $version->isNew();
        $data['comments'] = $version->getVersionComments(false);
        $data['date_created'] = $version->getVersionDateCreated();
        $data['date_approved'] = $version->getVersionDateApproved();
        $data['publish_end_date'] = $version->getPublishEndDate();
        return $data;
    }

    public function includeAuthor(Version $version): ?Item
    {
        return $this->includeUser($version->getVersionAuthorUserID());
    }

    public function includeApprover(Version $version): ?Item
    {
        return $this->includeUser($version->getVersionApproverUserID());
    }

    /**
     * @param int|string|null $userID as the database gives it
     *
     * @return \League\Fractal\Resource\Item|null NULL where the version names no user, or one that is no more
     */
    private function includeUser($userID): ?Item
    {
        $userID = (int) $userID;
        $user = $userID > 0 ? app(UserInfoRepository::class)->getByID($userID) : null;

        return $user === null ? null : new Item($user, new UserTransformer(), Resources::RESOURCE_USERS);
    }

}
