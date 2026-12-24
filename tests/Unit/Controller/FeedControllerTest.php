<?php
/**
 * Nextcloud - News
 *
 * This file is licensed under the Affero General Public License version 3 or
 * later. See the COPYING file.
 *
 * @author    Alessandro Cosentino <cosenal@gmail.com>
 * @author    Bernhard Posselt <dev@bernhard-posselt.com>
 * @copyright 2012 Alessandro Cosentino
 * @copyright 2012-2014 Bernhard Posselt
 */

namespace OCA\News\Tests\Unit\Controller;

use OCA\News\Controller\FeedController;
use OCA\News\Db\Filter;
use OCA\News\Db\Folder;
use OCA\News\Service\FeedServiceV2;
use OCA\News\Service\FilterService;
use OCA\News\Service\FolderServiceV2;
use OCA\News\Service\ImportService;
use OCA\News\Service\ItemServiceV2;
use OCP\AppFramework\Http;

use OCA\News\Db\Feed;
use OCA\News\Db\ListType;
use OCA\News\Service\Exceptions\ServiceNotFoundException;
use OCA\News\Service\Exceptions\ServiceConflictException;
use OCA\News\Service\Exceptions\ServiceValidationException;
use OCP\IRequest;

use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class FeedControllerTest extends TestCase
{
    /**
     * @var string
     */
    private $appName;
    private $uid;

    /**
     * @var MockObject|FolderServiceV2
     */
    private $folderService;
    /**
     * @var MockObject|FeedServiceV2
     */
    private $feedService;
    /**
     * @var MockObject|ItemServiceV2
     */
    private $itemService;
    /**
     * @var MockObject|FilterService
     */
    private $filterService;

    /**
     * @var MockObject|IUser
     */
    private $user;

    /**
     * @var MockObject|IUserSession
     */
    private $userSession;

    /**
     * @var FeedController
     */
    private $class;


    /**
     * Gets run before each test
     */
    public function setUp(): void
    {
        $this->appName = 'news';
        $this->uid = 'jack';
        $this->itemService = $this
            ->getMockBuilder(ItemServiceV2::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->feedService = $this
            ->getMockBuilder(FeedServiceV2::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->folderService = $this
            ->getMockBuilder(FolderServiceV2::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->filterService = $this
            ->getMockBuilder(FilterService::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->user = $this->getMockBuilder(IUser::class)->getMock();
        $this->user->expects($this->any())
            ->method('getUID')
            ->will($this->returnValue($this->uid));
        $this->userSession = $this->getMockBuilder(IUserSession::class)
                                  ->getMock();
        $this->userSession->expects($this->any())
                          ->method('getUser')
                          ->will($this->returnValue($this->user));
        $request = $this->getMockBuilder(IRequest::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->class = new FeedController(
            $request,
            $this->folderService,
            $this->feedService,
            $this->itemService,
            $this->filterService,
            $this->userSession
        );
    }


    public function testIndex()
    {
        $result = [
            'feeds' => [
                ['a feed'],
            ],
            'starred' => 4
        ];
        $this->feedService->expects($this->once())
            ->method('findAllForUser')
            ->with($this->uid)
            ->will($this->returnValue($result['feeds']));
        $this->filterService->expects($this->once())
            ->method('populateFeedsHasFilter')
            ->with($this->uid, $result['feeds']);
        $this->itemService->expects($this->once())
            ->method('newest')
            ->with($this->uid)
            ->will($this->throwException(new ServiceNotFoundException('')));
        $this->itemService->expects($this->once())
            ->method('starred')
            ->with($this->uid)
            ->will($this->returnValue([1, 2, 3, 4]));

        $response = $this->class->index();

        $this->assertEquals($result, $response->getData());
    }


    public function testIndexHighestItemIdExists()
    {
        $result = [
            'feeds' => [
                ['a feed'],
            ],
            'starred' => 2,
            'newestItemId' => 5
        ];
        $this->feedService->expects($this->once())
            ->method('findAllForUser')
            ->with($this->uid)
            ->will($this->returnValue($result['feeds']));
        $this->filterService->expects($this->once())
            ->method('populateFeedsHasFilter')
            ->with($this->uid, $result['feeds']);
        $this->itemService->expects($this->once())
            ->method('newest')
            ->with($this->uid)
            ->will($this->returnValue(Feed::fromParams(['id' => 5])));
        $this->itemService->expects($this->once())
            ->method('starred')
            ->with($this->uid)
            ->will($this->returnValue([1, 2]));

        $response = $this->class->index();

        $this->assertEquals($result, $response->getData());
    }


    public function testCreate()
    {
        $result = [
            'feeds' => [new Feed()],
            'newestItemId' => 3
        ];

        $this->itemService->expects($this->once())
            ->method('newest')
            ->will($this->returnValue(Feed::fromParams(['id' => 3])));
        $this->feedService->expects($this->once())
            ->method('purgeDeleted')
            ->with($this->uid, false);

        $this->feedService->expects($this->once())
            ->method('fetch')
            ->with($result['feeds'][0]);
        $this->feedService->expects($this->once())
            ->method('create')
            ->with($this->uid, 'hi', 4, false, 'yo')
            ->will($this->returnValue($result['feeds'][0]));

        $response = $this->class->create('hi', 4, 'yo');

        $this->assertEquals($result, $response->getData());
    }


    public function testCreateOldFolderId()
    {
        $result = [
            'feeds' => [new Feed()],
            'newestItemId' => 3
        ];

        $this->itemService->expects($this->once())
            ->method('newest')
            ->will($this->returnValue(Feed::fromParams(['id' => 3])));
        $this->feedService->expects($this->once())
            ->method('purgeDeleted')
            ->with($this->uid, false);

        $this->feedService->expects($this->once())
            ->method('fetch')
            ->with($result['feeds'][0]);
        $this->feedService->expects($this->once())
            ->method('create')
            ->with($this->uid, 'hi', null, false, 'yo')
            ->will($this->returnValue($result['feeds'][0]));

        $response = $this->class->create('hi', 0, 'yo');

        $this->assertEquals($result, $response->getData());
    }


    public function testCreateNoItems()
    {
        $result = ['feeds' => [new Feed()]];

        $this->feedService->expects($this->once())
            ->method('purgeDeleted')
            ->with($this->uid, false);

        $this->itemService->expects($this->once())
            ->method('newest')
            ->will($this->throwException(new ServiceNotFoundException('')));

        $this->feedService->expects($this->once())
            ->method('create')
            ->with($this->uid, 'hi', 4, false, 'yo')
            ->will($this->returnValue($result['feeds'][0]));

        $this->feedService->expects($this->once())
            ->method('fetch')
            ->with($result['feeds'][0]);

        $response = $this->class->create('hi', 4, 'yo');

        $this->assertEquals($result, $response->getData());
    }


    public function testCreateReturnsErrorForInvalidCreate()
    {
        $msg = 'except';
        $ex = new ServiceNotFoundException($msg);
        $this->feedService->expects($this->once())
            ->method('purgeDeleted')
            ->with($this->uid, false);
        $this->feedService->expects($this->once())
            ->method('create')
            ->will($this->throwException($ex));

        $response = $this->class->create('hi', 4, 'test');
        $params = json_decode($response->render(), true);

        $this->assertEquals($msg, $params['message']);
        $this->assertEquals(
            $response->getStatus(),
            Http::STATUS_UNPROCESSABLE_ENTITY
        );
    }


    public function testCreateReturnsErrorForDuplicateCreate()
    {
        $msg = 'except';
        $ex = new ServiceConflictException($msg);
        $this->feedService->expects($this->once())
            ->method('purgeDeleted')
            ->with($this->uid, false);
        $this->feedService->expects($this->once())
            ->method('create')
            ->will($this->throwException($ex));

        $response = $this->class->create('hi', 4, 'test');
        $params = json_decode($response->render(), true);

        $this->assertEquals($msg, $params['message']);
        $this->assertEquals($response->getStatus(), Http::STATUS_CONFLICT);
    }


    public function testDelete()
    {
        $feed = $this->getMockBuilder(Feed::class)
                     ->getMock();
        $feed->expects($this->once())
             ->method('setDeletedAt');
        $this->feedService->expects($this->once())
            ->method('find')
            ->with('jack', 4)
            ->willReturn($feed);
        $this->feedService->expects($this->once())
            ->method('update')
            ->with('jack', $feed);

        $this->class->delete(4);
    }


    public function testDeleteDoesNotExist()
    {
        $msg = 'hehe';

        $this->feedService->expects($this->once())
            ->method('find')
            ->will($this->throwException(new ServiceNotFoundException($msg)));

        $response = $this->class->delete(4);
        $params = json_decode($response->render(), true);

        $this->assertEquals($msg, $params['message']);
        $this->assertEquals($response->getStatus(), Http::STATUS_NOT_FOUND);
    }


    public function testUpdate()
    {
        $feed = new Feed();
        $feed->setId(3);
        $feed->setUnreadCount(44);
        $result = [
            'feeds' => [
                [
                    'id' => $feed->getId(),
                    'unreadCount' => $feed->getUnreadCount()
                ]
            ]
        ];

        $this->feedService->expects($this->once())
            ->method('find')
            ->with($this->uid, 4)
            ->will($this->returnValue($feed));

        $this->feedService->expects($this->once())
            ->method('fetch')
            ->with($feed)
            ->will($this->returnValue($feed));

        $response = $this->class->update(4);

        $this->assertEquals($result, $response->getData());
    }


    public function testUpdateReturnsJSONError()
    {
        $this->feedService->expects($this->once())
            ->method('find')
            ->with($this->uid, 4)
            ->will($this->throwException(new ServiceNotFoundException('NO!')));

        $response = $this->class->update(4);
        $render = $response->render();

        $this->assertEquals('{"message":"NO!"}', $render);
        $this->assertEquals($response->getStatus(), Http::STATUS_NOT_FOUND);
    }


    public function testReadFeed()
    {
        $expected = [
            'feeds' => [
                [
                    'id' => 4,
                    'unreadCount' => 0
                ]
            ]
        ];

        $this->feedService->expects($this->once())
            ->method('read')
            ->with($this->uid, 4, 5);

        $response = $this->class->read(4, 5);
        $this->assertEquals($expected, $response->getData());
    }


    public function testRestore()
    {
        $feed = $this->getMockBuilder(Feed::class)
                     ->getMock();

        $feed->expects($this->once())
             ->method('setDeletedAt')
             ->with(null);

        $this->feedService->expects($this->once())
            ->method('find')
            ->with($this->uid, 4)
            ->willReturn($feed);

        $this->feedService->expects($this->once())
                          ->method('update')
                          ->with($this->uid, $feed);

        $this->class->restore(4);
    }


    public function testRestoreDoesNotExist()
    {
        $msg = 'hehe';

        $this->feedService->expects($this->once())
            ->method('find')
            ->with($this->uid, 4)
            ->will($this->throwException(new ServiceNotFoundException($msg)));

        $response = $this->class->restore(4);
        $params = json_decode($response->render(), true);

        $this->assertEquals($msg, $params['message']);
        $this->assertEquals($response->getStatus(), Http::STATUS_NOT_FOUND);
    }

    public function testPatch()
    {
        $feed = $this->getMockBuilder(Feed::class)
                     ->getMock();

        $feed->expects($this->never())
             ->method('setFolderId');

        $feed->expects($this->once())
             ->method('setPinned')
             ->with(true);

        $feed->expects($this->once())
             ->method('setFullTextEnabled')
             ->with(false);


        $feed->expects($this->once())
             ->method('setUpdateMode')
             ->with(1);

        $feed->expects($this->once())
             ->method('setMaxUnreadAge')
             ->with(7);


        $feed->expects($this->never())
             ->method('setOrdering')
             ->with(true);


        $feed->expects($this->never())
             ->method('setTitle')
             ->with(true);

        $feed->expects($this->never())
             ->method('setPreventUpdate')
             ->with(true);

        $this->feedService->expects($this->once())
            ->method('find')
            ->with($this->uid, 4)
            ->will($this->returnValue($feed));

        $this->feedService->expects($this->once())
            ->method('update')
            ->with($this->uid, $feed);

        $this->class->patch(4, true, false, 1, null, -1, null, null, 7);
    }

    public function testPatchFolder()
    {
        $feed = $this->getMockBuilder(Feed::class)
                     ->getMock();

        $feed->expects($this->once())
             ->method('setFolderId')
             ->with(5);

        $feed->expects($this->once())
             ->method('setPinned')
             ->with(true);

        $feed->expects($this->once())
             ->method('setFullTextEnabled')
             ->with(false);


        $feed->expects($this->once())
             ->method('setUpdateMode')
             ->with(1);


        $feed->expects($this->never())
             ->method('setOrdering')
             ->with(true);


        $feed->expects($this->never())
             ->method('setTitle')
             ->with(true);

        $feed->expects($this->never())
             ->method('setPreventUpdate')
             ->with(true);

        $this->feedService->expects($this->once())
            ->method('find')
            ->with($this->uid, 4)
            ->will($this->returnValue($feed));

        $this->feedService->expects($this->once())
            ->method('update')
            ->with($this->uid, $feed);

        $this->class->patch(4, true, false, 1, null, 5);
    }

    public function testPatchDoesNotExist()
    {
        $msg = 'hehe';

        $this->feedService->expects($this->once())
            ->method('find')
            ->with($this->uid, 4)
            ->will($this->throwException(new ServiceNotFoundException($msg)));

        $response = $this->class->patch(4, 2);
        $params = json_decode($response->render(), true);

        $this->assertEquals($msg, $params['message']);
        $this->assertEquals($response->getStatus(), Http::STATUS_NOT_FOUND);
    }

    public function testPatchDoesNotExistOnUpdate()
    {
        $feed = $this->getMockBuilder(Feed::class)
            ->getMock();

        $feed->expects($this->once())
            ->method('setFolderId')
            ->with(1);

        $feed->expects($this->once())
            ->method('setPinned')
            ->with(true);

        $feed->expects($this->once())
            ->method('setFullTextEnabled')
            ->with(false);


        $feed->expects($this->once())
            ->method('setUpdateMode')
            ->with(1);


        $feed->expects($this->once())
            ->method('setOrdering')
            ->with(1);


        $feed->expects($this->once())
            ->method('setTitle')
            ->with('title');

        $feed->expects($this->once())
            ->method('setPreventUpdate')
            ->with(1);

        $this->feedService->expects($this->once())
            ->method('find')
            ->with($this->uid, 4)
            ->will($this->returnValue($feed));

        $this->feedService->expects($this->once())
            ->method('update')
            ->with($this->uid, $feed)
            ->will($this->throwException(new ServiceNotFoundException('test')));

        $response = $this->class->patch(4, 2, false, 1, 1, 1, 'title', 1);
        $params = json_decode($response->render(), true);

        $this->assertEquals('test', $params['message']);
        $this->assertEquals($response->getStatus(), Http::STATUS_NOT_FOUND);
    }

    public function testGetFilterReturnsNotFoundForMissingFeed()
    {
        $this->feedService->expects($this->once())
            ->method('find')
            ->with($this->uid, 404)
            ->will($this->throwException(new ServiceNotFoundException('missing')));

        $response = $this->class->getFilter(404);
        $params = json_decode($response->render(), true);

        $this->assertEquals('missing', $params['message']);
        $this->assertEquals(Http::STATUS_NOT_FOUND, $response->getStatus());
    }

    public function testGetFilterReturnsDefaultForExistingFeedWithoutFilter()
    {
        $this->feedService->expects($this->once())
            ->method('find')
            ->with($this->uid, 12)
            ->will($this->returnValue(new Feed()));
        $this->filterService->expects($this->once())
            ->method('findByFeedId')
            ->with($this->uid, 12)
            ->will($this->returnValue(null));

        $response = $this->class->getFilter(12);

        $this->assertEquals(
            [
                'filter' => [
                    'feedId' => 12,
                    'titleKeywords' => '',
                    'bodyKeywords' => '',
                    'urlKeywords' => '',
                ],
            ],
            $response->getData()
        );
    }

    public function testDeleteFilterReturnsNotFoundForMissingFeed()
    {
        $this->feedService->expects($this->once())
            ->method('find')
            ->with($this->uid, 99)
            ->will($this->throwException(new ServiceNotFoundException('missing')));
        $this->filterService->expects($this->never())
            ->method('clearAndReapplyFilter');

        $response = $this->class->deleteFilter(99);
        $params = json_decode($response->render(), true);

        $this->assertEquals('missing', $params['message']);
        $this->assertEquals(Http::STATUS_NOT_FOUND, $response->getStatus());
    }

    public function testDeleteFilterChecksFeedOwnershipBeforeClear()
    {
        $filter = new Filter();
        $filter->setId(55);

        $this->feedService->expects($this->once())
            ->method('find')
            ->with($this->uid, 8)
            ->will($this->returnValue(new Feed()));
        $this->filterService->expects($this->once())
            ->method('findByFeedId')
            ->with($this->uid, 8)
            ->will($this->returnValue($filter));
        $this->filterService->expects($this->once())
            ->method('delete')
            ->with($this->uid, 55);
        $this->filterService->expects($this->once())
            ->method('clearAndReapplyFilter')
            ->with($this->uid, 8);

        $response = $this->class->deleteFilter(8);

        $this->assertEquals([], $response->getData());
    }

    public function testSaveFilterWithEmptyPayloadDeletesExistingFilter()
    {
        $filter = new Filter();
        $filter->setId(11);
        $filter->setFeedId(15);

        $this->feedService->expects($this->once())
            ->method('find')
            ->with($this->uid, 15)
            ->will($this->returnValue(new Feed()));
        $this->filterService->expects($this->once())
            ->method('findByFeedId')
            ->with($this->uid, 15)
            ->will($this->returnValue($filter));
        $this->filterService->expects($this->once())
            ->method('delete')
            ->with($this->uid, 11);
        $this->filterService->expects($this->once())
            ->method('clearAndReapplyFilter')
            ->with($this->uid, 15);
        $this->filterService->expects($this->never())
            ->method('insert');

        $response = $this->class->saveFilter(15, '', '', '');

        $this->assertEquals(
            [
                'filter' => [
                    'feedId' => 15,
                    'titleKeywords' => '',
                    'bodyKeywords' => '',
                    'urlKeywords' => '',
                ],
            ],
            $response->getData()
        );
    }

    public function testSaveFilterReturnsValidationErrorForInvalidPayload()
    {
        $this->feedService->expects($this->once())
            ->method('find')
            ->with($this->uid, 18)
            ->will($this->returnValue(new Feed()));
        $this->filterService->expects($this->once())
            ->method('sanitizeAndValidateFilterKeywords')
            ->will($this->throwException(new ServiceValidationException('invalid')));

        $response = $this->class->saveFilter(18, 'bad', null, null);
        $params = json_decode($response->render(), true);

        $this->assertEquals('invalid', $params['message']);
        $this->assertEquals(Http::STATUS_UNPROCESSABLE_ENTITY, $response->getStatus());
    }
}
