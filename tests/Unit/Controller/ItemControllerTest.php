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

use OCA\News\Controller\ItemController;
use OCA\News\Service\FeedServiceV2;
use OCA\News\Service\ItemServiceV2;
use OCA\News\Service\ShareService;
use \OCP\AppFramework\Http;
use OCP\Config\IUserConfig;

use \OCA\News\Db\Item;
use \OCA\News\Db\Feed;
use \OCA\News\Db\ListType;
use \OCA\News\Service\Exceptions\ServiceNotFoundException;
use OCP\IRequest;

use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

class ItemControllerTest extends TestCase
{

    private $appName;
    /**
     * @var \PHPUnit\Framework\MockObject\MockObject|IUserConfig
     */
    private $userConfig;
    /**
     * @var \PHPUnit\Framework\MockObject\MockObject|ItemServiceV2
     */
    private $itemService;
    /**
     * @var \PHPUnit\Framework\MockObject\MockObject|FeedServiceV2
     */
    private $feedService;
    /**
     * @var \PHPUnit\Framework\MockObject\MockObject|ShareService
     */
    private $shareService;
    /**
     * @var \PHPUnit\Framework\MockObject\MockObject|IRequest
     */
    private $request;
    /**
     * @var \PHPUnit\Framework\MockObject\MockObject|IUser
     */
    private $user;
    /**
     * @var \PHPUnit\Framework\MockObject\MockObject|IUserSession
     */
    private $userSession;
    private $controller;
    private $newestItemId;


    /**
     * Gets run before each test
     */
    public function setUp(): void
    {
        $this->appName = 'news';
        $this->userConfig = $this->getMockBuilder(IUserConfig::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->itemService =
        $this->getMockBuilder(ItemServiceV2::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->feedService =
        $this->getMockBuilder(FeedServiceV2::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->shareService =
        $this->getMockBuilder(ShareService::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->request = $this->getMockBuilder(IRequest::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->user = $this->getMockBuilder(IUser::class)->getMock();
        $this->user->expects($this->any())
            ->method('getUID')
            ->will($this->returnValue('user'));
        $this->userSession = $this->getMockBuilder(IUserSession::class)
            ->getMock();
        $this->userSession->expects($this->any())
            ->method('getUser')
            ->will($this->returnValue($this->user));
        $this->controller = new ItemController(
            $this->request,
            $this->feedService,
            $this->itemService,
            $this->shareService,
            $this->userConfig,
            $this->userSession
        );
        $this->newestItemId = 12312;
    }


    public function testRead()
    {
        $this->itemService->expects($this->once())
            ->method('read')
            ->with('user', 4, true);

        $this->controller->read(4, true);
    }


    public function testReadDoesNotExist()
    {
        $msg = 'hi';

        $this->itemService->expects($this->once())
            ->method('read')
            ->will($this->throwException(new ServiceNotFoundException($msg)));

        $response = $this->controller->read(4);
        $params = json_decode($response->render(), true);

        $this->assertEquals(Http::STATUS_NOT_FOUND, $response->getStatus());
        $this->assertEquals($msg, $params['message']);
    }


    public function testShare()
    {
        $this->shareService->expects($this->once())
            ->method('shareItemWithUser')
            ->with('user', 4, 'test');

        $this->controller->share(4, 'test');
    }


    public function testShareDoesNotExist()
    {
        $msg = 'hi';

        $this->shareService->expects($this->once())
            ->method('shareItemWithUser')
            ->with('user', 4, 'test')
            ->will($this->throwException(new ServiceNotFoundException($msg)));

        $response = $this->controller->share(4, 'test');
        $params = json_decode($response->render(), true);

        $this->assertEquals($response->getStatus(), Http::STATUS_NOT_FOUND);
        $this->assertEquals($msg, $params['message']);
    }


    public function testReadMultiple()
    {
        $expectedCalls = [
            ['user', 2, true],
            ['user', 4, true]
        ];
        $callIndex = 0;

        $this->itemService->expects($this->exactly(2))
            ->method('read')
            ->willReturnCallback(function (...$args) use (&$expectedCalls, &$callIndex) {
                $this->assertEquals($expectedCalls[$callIndex], $args);
                $callIndex++;
                return new Item();
            });

        $this->controller->readMultiple([2, 4]);
    }


    public function testReadMultipleDontStopOnException()
    {

        $expectedCalls = [
            ['user', 2, true],
            ['user', 4, true]
        ];
        $callIndex = 0;

        $this->itemService->expects($this->exactly(2))
            ->method('read')
            ->willReturnCallback(function (...$args) use (&$expectedCalls, &$callIndex) {
                $this->assertEquals($expectedCalls[$callIndex], $args);
                $callIndex++;
                if ($callIndex === 1) {
                    throw new ServiceNotFoundException('yo');
                }
                return new Item();
            });
        $this->controller->readMultiple([2, 4]);
    }


    public function testStar()
    {
        $this->itemService->expects($this->once())
            ->method('starByGuid')
            ->with('user', 4, 'test', true);

        $this->controller->star(4, 'test', true);
    }


    public function testStarDoesNotExist()
    {
        $msg = 'ho';

        $this->itemService->expects($this->once())
            ->method('starByGuid')
            ->will($this->throwException(new ServiceNotFoundException($msg)));

        $response = $this->controller->star(4, 'test', false);
        $params = json_decode($response->render(), true);

        $this->assertEquals(Http::STATUS_NOT_FOUND, $response->getStatus());
        $this->assertEquals($msg, $params['message']);
    }


    public function testReadAll()
    {
        $feed = new Feed();

        $expected = ['feeds' => [$feed]];

        $this->itemService->expects($this->once())
            ->method('readAll')
            ->with('user', 5);
        $this->feedService->expects($this->once())
            ->method('findAllForUser')
            ->with('user')
            ->will($this->returnValue([$feed]));

        $response = $this->controller->readAll(5);
        $this->assertEquals($expected, $response->getData());
    }

    /**
     * Setup expectations for userConfig
     *
     * @param        $id
     * @param        $type
     * @param string $oldestFirst
     */
    private function itemsApiExpects($id, $type, $oldestFirst = '1'): void
    {
        $getUserValueCalls = [
            ['user', $this->appName, 'showAll', '', false],
            ['user', $this->appName, 'oldestFirst', '', false]
        ];
        $getUserValueReturns = ['1', $oldestFirst];
        $getUserValueIndex = 0;

        $this->userConfig->expects($this->exactly(2))
            ->method('getValueString')
            ->willReturnCallback(function (...$args) use (&$getUserValueCalls, &$getUserValueReturns, &$getUserValueIndex) {
                $this->assertEquals($getUserValueCalls[$getUserValueIndex], $args);
                return $getUserValueReturns[$getUserValueIndex++];
            });

        $setUserValueCalls = [
            ['user', $this->appName, 'lastViewedFeedId', $id, false, 0],
            ['user', $this->appName, 'lastViewedFeedType', $type, false, 0]
        ];
        $setUserValueIndex = 0;

        $this->userConfig->expects($this->exactly(2))
            ->method('setValueInt')
            ->willReturnCallback(function (...$args) use (&$setUserValueCalls, &$setUserValueIndex) {
                $this->assertEquals($setUserValueCalls[$setUserValueIndex], $args);
                $setUserValueIndex++;
                return true;
            });
    }


    public function testIndexForFeed()
    {
        $feeds = [new Feed()];
        $result = [
            'items' => [new Item()],
            'feeds' => $feeds,
            'newestItemId' => $this->newestItemId,
            'starred' => 3
        ];

        $this->itemsApiExpects(2, ListType::FEED, '0');

        $this->feedService->expects($this->once())
            ->method('findAllForUser')
            ->with('user')
            ->will($this->returnValue($feeds));

        $this->itemService->expects($this->once())
            ->method('newest')
            ->with('user')
            ->will($this->returnValue(Item::fromParams(['id' => $this->newestItemId])));

        $this->itemService->expects($this->once())
            ->method('starred')
            ->with('user')
            ->will($this->returnValue([1, 2, 3]));

        $this->itemService->expects($this->once())
            ->method('findAllInFeedWithFilters')
            ->with('user', 2, 3, 0, false, false, [])
            ->will($this->returnValue($result['items']));

        $this->shareService->expects($this->once())
            ->method('mapSharedByDisplayNames')
            ->with($result['items'])
            ->will($this->returnValue($result['items']));

        $response = $this->controller->index(ListType::FEED, 2, 3);
        $this->assertEquals($result, $response->getData());
    }


    public function testIndexForFolder()
    {
        $feeds = [new Feed()];
        $result = [
            'items' => [new Item()],
            'feeds' => $feeds,
            'newestItemId' => $this->newestItemId,
            'starred' => 3
        ];

        $this->itemsApiExpects(2, ListType::FOLDER, '0');

        $this->feedService->expects($this->once())
            ->method('findAllForUser')
            ->with('user')
            ->will($this->returnValue($feeds));

        $this->itemService->expects($this->once())
            ->method('newest')
            ->with('user')
            ->will($this->returnValue(Item::fromParams(['id' => $this->newestItemId])));

        $this->itemService->expects($this->once())
            ->method('starred')
            ->with('user')
            ->will($this->returnValue([1, 2, 3]));

        $this->itemService->expects($this->once())
            ->method('findAllInFolderWithFilters')
            ->with('user', 2, 3, 0, false, false, [])
            ->will($this->returnValue($result['items']));

        $this->shareService->expects($this->once())
            ->method('mapSharedByDisplayNames')
            ->with($result['items'])
            ->will($this->returnValue($result['items']));

        $response = $this->controller->index(ListType::FOLDER, 2, 3);
        $this->assertEquals($result, $response->getData());
    }


    public function testIndexForOther()
    {
        $feeds = [new Feed()];
        $result = [
            'items' => [new Item()],
            'feeds' => $feeds,
            'newestItemId' => $this->newestItemId,
            'starred' => 3
        ];

        $this->itemsApiExpects(2, ListType::STARRED, '0');

        $this->feedService->expects($this->once())
            ->method('findAllForUser')
            ->with('user')
            ->will($this->returnValue($feeds));

        $this->itemService->expects($this->once())
            ->method('newest')
            ->with('user')
            ->will($this->returnValue(Item::fromParams(['id' => $this->newestItemId])));

        $this->itemService->expects($this->once())
            ->method('starred')
            ->with('user')
            ->will($this->returnValue([1, 2, 3]));

        $this->itemService->expects($this->once())
            ->method('findAllWithFilters')
            ->with('user', 2, 3, 0, false, [])
            ->will($this->returnValue($result['items']));

        $this->shareService->expects($this->once())
            ->method('mapSharedByDisplayNames')
            ->with($result['items'])
            ->will($this->returnValue($result['items']));

        $response = $this->controller->index(ListType::STARRED, 2, 3);
        $this->assertEquals($result, $response->getData());
    }


    public function testIndexSearchFeed()
    {
        $feeds = [new Feed()];
        $result = [
            'items' => [new Item()],
            'feeds' => $feeds,
            'newestItemId' => $this->newestItemId,
            'starred' => 3
        ];

        $this->itemsApiExpects(2, ListType::FEED, '0');

        $this->feedService->expects($this->once())
            ->method('findAllForUser')
            ->with('user')
            ->will($this->returnValue($feeds));

        $this->itemService->expects($this->once())
            ->method('newest')
            ->with('user')
            ->will($this->returnValue(Item::fromParams(['id' => $this->newestItemId])));

        $this->itemService->expects($this->once())
            ->method('starred')
            ->with('user')
            ->will($this->returnValue([1, 2, 3]));

        $this->itemService->expects($this->once())
            ->method('findAllInFeedWithFilters')
            ->with('user', 2, 3, 0, false, false, ['test', 'search'])
            ->will($this->returnValue($result['items']));

        $this->shareService->expects($this->once())
            ->method('mapSharedByDisplayNames')
            ->with($result['items'])
            ->will($this->returnValue($result['items']));

        $response = $this->controller->index(ListType::FEED, 2, 3, 0, null, null, 'test%20%20search%20');
        $this->assertEquals($result, $response->getData());
    }


    public function testItemsOffsetNotZero()
    {
        $result = ['items' => [new Item()]];

        $this->itemsApiExpects(2, ListType::FEED);

        $this->itemService->expects($this->once())
            ->method('findAllInFeedWithFilters')
            ->with('user', 2, 3, 10, false, true)
            ->will($this->returnValue($result['items']));

        $this->shareService->expects($this->once())
            ->method('mapSharedByDisplayNames')
            ->with($result['items'])
            ->will($this->returnValue($result['items']));

        $this->feedService->expects($this->never())
            ->method('findAllForUser');

        $response = $this->controller->index(ListType::FEED, 2, 3, 10);
        $this->assertEquals($result, $response->getData());
    }


    public function testGetItemsNoNewestItemsId()
    {
        $result = [
            'items' => [],
            'feeds' => [],
            'newestItemId' => null,
            'starred' => 0
        ];

        $this->itemsApiExpects(2, ListType::FEED);

        $this->itemService->expects($this->once())
            ->method('newest')
            ->with('user')
            ->will($this->throwException(new ServiceNotFoundException('')));

        $response = $this->controller->index(ListType::FEED, 2, 3);
        $this->assertEquals($result, $response->getData());
    }


    public function testNewItemsFeed()
    {
        $feeds = [new Feed()];
        $result = [
            'items' => [new Item()],
            'feeds' => $feeds,
            'newestItemId' => $this->newestItemId,
            'starred' => 3
        ];

        $this->userConfig->expects($this->once())
            ->method('getValueString')
            ->with('user', $this->appName, 'showAll')
            ->will($this->returnValue('1'));

        $this->feedService->expects($this->once())
            ->method('findAllForUser')
            ->with('user')
            ->will($this->returnValue($feeds));

        $this->itemService->expects($this->once())
            ->method('newest')
            ->with('user')
            ->will($this->returnValue(Item::fromParams(['id' => $this->newestItemId])));

        $this->itemService->expects($this->once())
            ->method('starred')
            ->with('user')
            ->will($this->returnValue([1, 2, 3]));

        $this->itemService->expects($this->once())
            ->method('findAllInFeedAfter')
            ->with('user', 2, 3, false)
            ->will($this->returnValue($result['items']));

        $this->shareService->expects($this->once())
            ->method('mapSharedByDisplayNames')
            ->with($result['items'])
            ->will($this->returnValue($result['items']));

        $response = $this->controller->newItems(ListType::FEED, 2, 3);
        $this->assertEquals($result, $response->getData());
    }


    public function testNewItemsFolder()
    {
        $feeds = [new Feed()];
        $result = [
            'items' => [new Item()],
            'feeds' => $feeds,
            'newestItemId' => $this->newestItemId,
            'starred' => 3
        ];

        $this->userConfig->expects($this->once())
            ->method('getValueString')
            ->with('user', $this->appName, 'showAll')
            ->will($this->returnValue('1'));

        $this->feedService->expects($this->once())
            ->method('findAllForUser')
            ->with('user')
            ->will($this->returnValue($feeds));

        $this->itemService->expects($this->once())
            ->method('newest')
            ->with('user')
            ->will($this->returnValue(Item::fromParams(['id' => $this->newestItemId])));

        $this->itemService->expects($this->once())
            ->method('starred')
            ->with('user')
            ->will($this->returnValue([1, 2, 3]));

        $this->itemService->expects($this->once())
            ->method('findAllInFolderAfter')
            ->with('user', 2, 3, false)
            ->will($this->returnValue($result['items']));

        $this->shareService->expects($this->once())
            ->method('mapSharedByDisplayNames')
            ->with($result['items'])
            ->will($this->returnValue($result['items']));

        $response = $this->controller->newItems(ListType::FOLDER, 2, 3);
        $this->assertEquals($result, $response->getData());
    }


    public function testNewItemsOther()
    {
        $feeds = [new Feed()];
        $result = [
            'items' => [new Item()],
            'feeds' => $feeds,
            'newestItemId' => $this->newestItemId,
            'starred' => 3
        ];

        $this->userConfig->expects($this->once())
            ->method('getValueString')
            ->with('user', $this->appName, 'showAll')
            ->will($this->returnValue('1'));

        $this->feedService->expects($this->once())
            ->method('findAllForUser')
            ->with('user')
            ->will($this->returnValue($feeds));

        $this->itemService->expects($this->once())
            ->method('newest')
            ->with('user')
            ->will($this->returnValue(Item::fromParams(['id' => $this->newestItemId])));

        $this->itemService->expects($this->once())
            ->method('starred')
            ->with('user')
            ->will($this->returnValue([1, 2, 3]));

        $this->itemService->expects($this->once())
            ->method('findAllAfter')
            ->with('user', 6, 3)
            ->will($this->returnValue($result['items']));

        $this->shareService->expects($this->once())
            ->method('mapSharedByDisplayNames')
            ->with($result['items'])
            ->will($this->returnValue($result['items']));

        $response = $this->controller->newItems(ListType::UNREAD, 2, 3);
        $this->assertEquals($result, $response->getData());
    }


    public function testGetNewItemsNoNewestItemsId()
    {
        $this->userConfig->expects($this->once())
            ->method('getValueString')
            ->with('user', $this->appName, 'showAll')
            ->will($this->returnValue('1'));

        $this->itemService->expects($this->once())
            ->method('newest')
            ->with('user')
            ->will($this->throwException(new ServiceNotFoundException('')));

        $response = $this->controller->newItems(ListType::FEED, 2, 3);
        $this->assertEquals([], $response->getData());
    }


    public function testFulltextSuccess()
    {
        $item = new Item();
        $this->itemService->expects($this->once())
            ->method('fetchFulltext')
            ->with('user', 10)
            ->willReturn($item);

        $response = $this->controller->fulltext(10);
        $this->assertEquals([$item], $response->getData());
    }


    public function testFulltextNotFound()
    {
        $msg = 'not found';
        $this->itemService->expects($this->once())
            ->method('fetchFulltext')
            ->with('user', 10)
            ->will($this->throwException(new ServiceNotFoundException($msg)));

        $response = $this->controller->fulltext(10);
        $params = json_decode($response->render(), true);

        $this->assertEquals(Http::STATUS_NOT_FOUND, $response->getStatus());
        $this->assertEquals($msg, $params['message']);
    }


    public function testUpdateBodySuccess()
    {
        $item = new Item();
        $this->itemService->expects($this->once())
            ->method('updateBodyText')
            ->with('user', 10, 'content')
            ->willReturn($item);

        $response = $this->controller->body(10, 'content');
        $this->assertEquals([], $response->getData());
    }


    public function testUpdateBodyNotFound()
    {
        $msg = 'not found';
        $this->itemService->expects($this->once())
            ->method('updateBodyText')
            ->with('user', 10, 'content')
            ->will($this->throwException(new ServiceNotFoundException($msg)));

        $response = $this->controller->body(10, 'content');
        $params = json_decode($response->render(), true);

        $this->assertEquals(Http::STATUS_NOT_FOUND, $response->getStatus());
        $this->assertEquals($msg, $params['message']);
    }
}
