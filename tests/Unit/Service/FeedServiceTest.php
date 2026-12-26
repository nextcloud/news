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


namespace OCA\News\Tests\Unit\Service;

use OCA\News\Vendor\FeedIo\Explorer;
use OCA\News\Vendor\FeedIo\Reader\ReadErrorException;

use OCA\News\Db\FeedMapperV2;
use OCA\News\Fetcher\FeedFetcher;
use OCA\News\Service\Exceptions\ServiceConflictException;
use OCA\News\Service\Exceptions\ServiceNotFoundException;
use OCA\News\Service\FeedServiceV2;
use OCA\News\Service\FilterService;
use OCA\News\Service\ItemServiceV2;
use OCA\News\Utility\AppData;
use OCA\News\Utility\Time;
use OCA\News\Utility\HtmlSanitizer;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use OCA\News\Activity\ActivityManager;

use OCA\News\Db\Feed;
use OCA\News\Db\Item;

use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

class FeedServiceTest extends TestCase
{

    /**
     * @var \PHPUnit\Framework\MockObject\MockObject|FeedMapperV2
     */
    private $mapper;

    /**
     * @var \PHPUnit\Framework\MockObject\MockObject|ItemServiceV2
     */
    private $itemService;

    /** @var FeedServiceV2 */
    private $class;

    /**
     * @var string
     */
    private $uid;

    /**
     * @var \PHPUnit\Framework\MockObject\MockObject|FeedFetcher
     */
    private $fetcher;

    /**
     * @var int
     */
    private $time;

    /**
     * @var \PHPUnit\Framework\MockObject\MockObject|HtmlSanitizer
     */
    private $purifier;

    /**
     * @var \PHPUnit\Framework\MockObject\MockObject|LoggerInterface
     */
    private $logger;

    /**
     * @var \PHPUnit\Framework\MockObject\MockObject|Explorer
     */
    private $explorer;

    /**
     * @var \PHPUnit\Framework\MockObject\MockObject|IAppConfig
     */
    private $config;

    /**
     * @var AppData
     */
    protected $appData;

    /**
     * @var \PHPUnit\Framework\MockObject\MockObject|FilterService
     */
    private $filterService;
    /**
     * @var MockObject|ActivityManager
     */
    private $activityManager;

    private $response;

    protected function setUp(): void
    {
        $this->logger = $this->getMockBuilder(LoggerInterface::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->time = 222;
        $timeFactory = $this->getMockBuilder(Time::class)
            ->disableOriginalConstructor()
            ->getMock();
        $timeFactory->expects($this->any())
            ->method('getTime')
            ->will($this->returnValue($this->time));

        $this->mapper = $this
            ->getMockBuilder(FeedMapperV2::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->fetcher = $this
            ->getMockBuilder(FeedFetcher::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->explorer = $this
            ->getMockBuilder(Explorer::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->itemService = $this
            ->getMockBuilder(ItemServiceV2::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->purifier = $this
            ->getMockBuilder(HtmlSanitizer::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->config = $this
            ->getMockBuilder(IAppConfig::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->appData = $this
            ->getMockBuilder(AppData::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->filterService = $this
            ->getMockBuilder(FilterService::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->activityManager = $this
            ->getMockBuilder(ActivityManager::class)
            ->disableOriginalConstructor()
            ->getMock();
        
        $this->class = new FeedServiceV2(
            $this->mapper,
            $this->fetcher,
            $this->itemService,
            $this->explorer,
            $this->purifier,
            $this->logger,
            $this->config,
            $this->appData,
            $this->filterService,
            $this->activityManager
        );
        $this->uid = 'jack';
    }

    /**
     * @covers \OCA\News\Service\FeedServiceV2::findAll
     */
    public function testFindAll()
    {
        $this->response = [];
        $this->mapper->expects($this->once())
            ->method('findAllFromUser')
            ->with($this->uid)
            ->will($this->returnValue([]));

        $result = $this->class->findAllForUser($this->uid);
        $this->assertEquals([], $result);
    }


    public function testCreateDoesNotFindFeed()
    {
        $url = 'test';

        $this->fetcher->expects($this->exactly(2))
            ->method('fetch')
            ->with($url)
            ->will($this->throwException(new ReadErrorException('There is no feed')));

        $this->expectException(ServiceNotFoundException::class);
        $this->class->create($this->uid, $url, 1);
    }

    public function testCreate()
    {
        $url = 'http://test';
        $folderId = 10;
        $createdFeed = new Feed();
        $createdFeed->setUrl($url);
        $createdFeed->setUrlHash('hsssi');
        $createdFeed->setLink($url);
        $createdFeed->setTitle('hehoy');
        $createdFeed->setBasicAuthUser('user');
        $createdFeed->setBasicAuthPassword('pass');
        $item1 = new Item();
        $item1->setFeedId(4);
        $item1->setGuidHash('hi');
        $item2 = new Item();
        $item2->setFeedId(4);
        $item2->setGuidHash('yo');
        $return = [
            $createdFeed,
            [$item1, $item2]
        ];

        $this->mapper->expects($this->once())
            ->method('findByURL')
            ->with($this->uid, $url)
            ->will($this->throwException(new DoesNotExistException('no')));
        $this->explorer->expects($this->never())
            ->method('discover')
            ->with($url)
            ->will($this->returnValue([]));
        $this->fetcher->expects($this->once())
            ->method('fetch')
            ->with($url)
            ->will($this->returnValue($return));


        $this->mapper->expects($this->once())
            ->method('insert')
            ->with($createdFeed)
            ->will(
                $this->returnCallback(
                    function () use ($createdFeed) {
                        $createdFeed->setId(4);
                        return $createdFeed;
                    }
                )
            );
        $this->activityManager->expects($this->once())
            ->method('feedAdded')
            ->with($this->uid, $createdFeed);

        $feed = $this->class->create(
            $this->uid,
            $url,
            $folderId,
            false,
            null,
            'user',
            'pass'
        );

        $this->assertEquals($feed->getFolderId(), $folderId);
        $this->assertEquals($feed->getUrl(), $url);
        $this->assertEquals($feed->getArticlesPerUpdate(), 2);
        $this->assertEquals($feed->getBasicAuthUser(), 'user');
        $this->assertEquals($feed->getBasicAuthPassword(), 'pass');
    }

    public function testDiagnoseDoesNotPersistFetchedItems(): void
    {
        $feed = new Feed();
        $feed->setId(7);
        $feed->setUserId($this->uid);
        $feed->setUrl('https://example.test/feed.xml');
        $feed->setLocation('https://example.test/feed.xml');
        $feed->setFullTextEnabled(false);
        $feed->setUpdateMode(Feed::UPDATE_MODE_SILENT);
        $feed->setMaxUnreadAge(7);

        $fetchedFeed = new Feed();
        $fetchedFeed->setLocation($feed->getUrl());
        $fetchedFeed->setNextUpdateTime(1000);

        $item = new Item();
        $item->setTitle('Old article');
        $item->setGuid('article-guid');
        $item->setGuidHash(md5('article-guid'));
        $item->setUrl('https://example.test/old');
        $item->setBody('<p>Body</p>');
        $item->setPubDate(1234);

        $this->fetcher->expects($this->once())
            ->method('fetch')
            ->with($feed->getUrl(), false, null, null, null, null)
            ->willReturn([$fetchedFeed, [$item]]);
        $this->purifier->expects($this->once())
            ->method('purify')
            ->with('<p>Body</p>')
            ->willReturn('<p>Body</p>');
        $this->filterService->expects($this->once())
            ->method('findByFeedId')
            ->with($this->uid, 7)
            ->willReturn(null);
        $this->filterService->expects($this->once())
            ->method('compileFilterMatcher')
            ->with(null)
            ->willReturn(null);
        $this->itemService->expects($this->once())
            ->method('diagnoseItem')
            ->with($item, Feed::UPDATE_MODE_SILENT, 7)
            ->willReturn([
                'action' => 'inserted',
                'previousUnread' => null,
                'fetchedUnread' => true,
                'unread' => true,
                'fingerprintChanged' => true,
                'storedFingerprint' => null,
                'fetchedFingerprint' => 'new-fingerprint',
                'changedFields' => [],
            ]);
        $this->itemService->expects($this->never())->method('insertOrUpdate');
        $this->mapper->expects($this->never())->method('update');

        $result = $this->class->diagnose($feed, true);

        $this->assertSame('modified', $result['status']);
        $this->assertNull($result['storedHttpLastModified']);
        $this->assertNull($result['fetchedHttpLastModified']);
        $this->assertSame(1, $result['counts']['inserted']);
        $this->assertSame('Old article', $result['items'][0]['title']);
        $this->assertNull($result['items'][0]['previousUnread']);
        $this->assertTrue($result['items'][0]['fetchedUnread']);
        $this->assertSame([], $result['items'][0]['changedFields']);
    }

    public function testDiagnoseReportsNotModifiedResponse(): void
    {
        $feed = new Feed();
        $feed->setId(7);
        $feed->setUserId($this->uid);
        $feed->setUrl('https://example.test/feed.xml');
        $feed->setLocation('https://example.test/feed.xml');
        $feed->setHttpLastModified('Tue, 01 Dec 2026 10:09:04 GMT');
        $feed->setFullTextEnabled(false);

        $this->fetcher->expects($this->once())
            ->method('fetch')
            ->with(
                $feed->getUrl(),
                false,
                null,
                null,
                $feed->getHttpLastModified(),
                null
            )
            ->willReturn([null, []]);
        $this->filterService->expects($this->never())->method('findByFeedId');
        $this->itemService->expects($this->never())->method('diagnoseItem');

        $result = $this->class->diagnose($feed);

        $this->assertSame('not-modified', $result['status']);
        $this->assertSame($feed->getHttpLastModified(), $result['storedHttpLastModified']);
        $this->assertNull($result['fetchedHttpLastModified']);
        $this->assertSame([], $result['items']);
    }

    public function testDiagnoseFullTextFeedFetchesAllItemsForComparison(): void
    {
        $feed = Feed::fromParams([
            'id' => 7,
            'userId' => $this->uid,
            'url' => 'https://example.test/feed.xml',
            'location' => 'https://example.test/feed.xml',
            'fullTextEnabled' => true,
        ]);
        $this->fetcher->expects($this->once())
            ->method('fetch')
            ->with(
                $feed->getLocation(),
                true,
                null,
                null,
                null,
                []
            )
            ->willReturn([null, []]);
        $this->mapper->expects($this->never())
            ->method('findItemGuidHashesByFeedId');

        $result = $this->class->diagnose($feed, true);

        $this->assertSame('not-modified', $result['status']);
    }

    public function testCreateSetsTitle()
    {
        $url = 'http://test';
        $folderId = 10;
        $createdFeed = new Feed();
        $createdFeed->setUrl($url);
        $createdFeed->setUrlHash('hsssi');
        $createdFeed->setLink($url);
        $createdFeed->setTitle('hehoy');
        $createdFeed->setBasicAuthUser('user');
        $createdFeed->setBasicAuthPassword('pass');
        $item1 = new Item();
        $item1->setFeedId(4);
        $item1->setGuidHash('hi');
        $item2 = new Item();
        $item2->setFeedId(4);
        $item2->setGuidHash('yo');
        $return = [
            $createdFeed,
            [$item1, $item2]
        ];

        $this->mapper->expects($this->once())
            ->method('findByURL')
            ->with($this->uid, $url)
            ->will($this->throwException(new DoesNotExistException('no')));
        $this->explorer->expects($this->never())
                       ->method('discover')
                       ->with($url)
                       ->will($this->returnValue([]));
        $this->fetcher->expects($this->once())
            ->method('fetch')
            ->with($url)
            ->will($this->returnValue($return));

        $this->mapper->expects($this->once())
            ->method('insert')
            ->with($createdFeed)
            ->will(
                $this->returnCallback(
                    function () use ($createdFeed) {
                        $createdFeed->setId(4);
                        return $createdFeed;
                    }
                )
            );

        $feed = $this->class->create(
            $this->uid,
            $url,
            $folderId,
            false,
            'title',
            'user',
            'pass'
        );

        $this->assertEquals($feed->getFolderId(), $folderId);
        $this->assertEquals($feed->getUrl(), $url);
        $this->assertEquals($feed->getArticlesPerUpdate(), 2);
        $this->assertEquals($feed->getTitle(), 'title');
        $this->assertEquals($feed->getBasicAuthUser(), 'user');
        $this->assertEquals($feed->getBasicAuthPassword(), 'pass');
    }

    public function testCreateDiscovers()
    {
        $url = 'http://test';
        $folderId = 10;
        $createdFeed = new Feed();
        $createdFeed->setUrl($url);
        $createdFeed->setUrlHash('hsssi');
        $createdFeed->setLink($url);
        $createdFeed->setTitle('hehoy');
        $createdFeed->setBasicAuthUser('user');
        $createdFeed->setBasicAuthPassword('pass');
        $item1 = new Item();
        $item1->setFeedId(4);
        $item1->setGuidHash('hi');
        $item2 = new Item();
        $item2->setFeedId(4);
        $item2->setGuidHash('yo');
        $return = [
            $createdFeed,
            [$item1, $item2]
        ];

        $this->mapper->expects($this->once())
            ->method('findByURL')
            ->with($this->uid, 'http://discover.test')
            ->will($this->throwException(new DoesNotExistException('no')));
        $this->explorer->expects($this->once())
                       ->method('discover')
                       ->with($url)
                       ->will($this->returnValue(['http://discover.test']));

        $expectedCalls = [
            ['http://test', false, 'user', 'pass', null, null],
            ['http://discover.test', false, 'user', 'pass', null, null]
        ];
        $callIndex = 0;

        $this->fetcher->expects($this->exactly(2))
            ->method('fetch')
            ->willReturnCallback(function (...$args) use (&$expectedCalls, &$callIndex, $return) {
                $this->assertEquals($expectedCalls[$callIndex], $args);
                if ($callIndex === 0) {
                    $callIndex++;
                    throw new ReadErrorException('There is no feed');
                }
                $callIndex++;
                return $return;
            });

        $this->mapper->expects($this->once())
            ->method('insert')
            ->with($createdFeed)
            ->will(
                $this->returnCallback(
                    function () use ($createdFeed) {
                        $createdFeed->setId(4);
                        return $createdFeed;
                    }
                )
            );

        $feed = $this->class->create(
            $this->uid,
            $url,
            $folderId,
            false,
            null,
            'user',
            'pass'
        );

        $this->assertEquals($feed->getFolderId(), $folderId);
        $this->assertEquals($feed->getUrl(), $url);
        $this->assertEquals($feed->getArticlesPerUpdate(), 2);
        $this->assertEquals($feed->getBasicAuthUser(), 'user');
        $this->assertEquals($feed->getBasicAuthPassword(), 'pass');
    }


    public function testCreateItemGuidExistsAlready()
    {
        $url = 'http://test';
        $folderId = 10;
        $ex = new DoesNotExistException('yo');
        $createdFeed = new Feed();
        $createdFeed->setUrl($url);
        $createdFeed->setUrlHash($url);
        $createdFeed->setLink($url);
        $item1 = new Item();
        $item1->setFeedId(5);
        $item1->setGuidHash('hi');
        $item2 = new Item();
        $item2->setFeedId(5);
        $item2->setGuidHash('yo');
        $return = [
            $createdFeed,
            [$item1, $item2]
        ];

        $this->mapper->expects($this->once())
            ->method('findByURL')
            ->with($this->uid, $url)
            ->will($this->throwException($ex));
        $this->fetcher->expects($this->once())
            ->method('fetch')
            ->with($this->equalTo($url))
            ->will($this->returnValue($return));
        $this->mapper->expects($this->once())
            ->method('insert')
            ->with($this->equalTo($createdFeed))
            ->will(
                $this->returnCallback(
                    function () use ($createdFeed) {
                        $createdFeed->setId(5);
                        return $createdFeed;
                    }
                )
            );

        $feed = $this->class->create($this->uid, $url, $folderId);

        $this->assertEquals($feed->getFolderId(), $folderId);
        $this->assertEquals($feed->getUrl(), $url);
    }

    public function testCreateUnableToFetchFeed()
    {
        $url = 'http://test';
        $folderId = 10;

        $this->fetcher->expects($this->once())
            ->method('fetch')
            ->with($url)
            ->willReturn([null, []]);

        // Nothing may be purged unless a replacement feed is certain
        $this->mapper->expects($this->never())
            ->method('purgeDeletedByUrl');
        $this->mapper->expects($this->never())
            ->method('findByURL');
        $this->mapper->expects($this->never())
            ->method('insert');

        $this->expectException(ServiceNotFoundException::class);
        $this->expectExceptionMessage('Failed to fetch feed');

        $this->class->create($this->uid, $url, $folderId);
    }

    public function testCreateUnableToParseFeed()
    {
        $url = 'http://test';
        $folderId = 10;

        $this->fetcher->expects($this->exactly(2))
            ->method('fetch')
            ->with($url)
            ->will($this->throwException(new ReadErrorException('ERROR')));

        $this->mapper->expects($this->never())
            ->method('findByURL')
            ->with($this->uid, $url)
            ->will($this->throwException(new DoesNotExistException('no')));

        $this->expectException(ServiceNotFoundException::class);
        $this->expectExceptionMessage('ERROR');

        $this->class->create($this->uid, $url, $folderId);
    }

    public function testCreateConflictsWithExistingFeed()
    {
        $url = 'http://test';
        $createdFeed = new Feed();
        $createdFeed->setUrl($url);

        $this->fetcher->expects($this->once())
            ->method('fetch')
            ->with($url)
            ->willReturn([$createdFeed, []]);
        $this->mapper->expects($this->once())
            ->method('findByURL')
            ->with($this->uid, $url)
            ->willReturn(Feed::fromRow(['id' => 3, 'pinned' => false]));
        $this->mapper->expects($this->once())
            ->method('purgeDeletedByUrl')
            ->with($this->uid, $url)
            ->willReturn(false);
        $this->mapper->expects($this->never())
            ->method('insert');

        $this->expectException(ServiceConflictException::class);
        $this->expectExceptionMessage('Feed with this URL exists');

        $this->class->create($this->uid, $url, 10);
    }

    public function testCreateReAddsFeedMarkedAsDeleted()
    {
        $url = 'http://test';
        $folderId = 10;
        $createdFeed = new Feed();
        $createdFeed->setUrl($url);
        $createdFeed->setTitle('title');

        $this->fetcher->expects($this->once())
            ->method('fetch')
            ->with($url)
            ->willReturn([$createdFeed, []]);
        // The feed marked as deleted is only "gone" once it has been purged,
        // so this fails if the purge does not happen before the existence check.
        $purged = false;
        $this->mapper->expects($this->once())
            ->method('purgeDeletedByUrl')
            ->with($this->uid, $url)
            ->willReturnCallback(function () use (&$purged) {
                $purged = true;
                return true;
            });
        $this->mapper->expects($this->once())
            ->method('findByURL')
            ->with($this->uid, $url)
            ->willReturnCallback(function () use (&$purged) {
                if (!$purged) {
                    return Feed::fromParams(['id' => 3, 'deletedAt' => 1234]);
                }
                throw new DoesNotExistException('purged');
            });
        $this->mapper->expects($this->once())
            ->method('insert')
            ->with($createdFeed)
            ->willReturnCallback(function () use ($createdFeed) {
                $createdFeed->setId(4);
                return $createdFeed;
            });

        $feed = $this->class->create($this->uid, $url, $folderId);

        $this->assertSame(4, $feed->getId());
        $this->assertSame($folderId, $feed->getFolderId());
    }

    public function testFetchReturnsOnBlock()
    {
        $feed = $this->getMockBuilder(Feed::class)
                     ->disableOriginalConstructor()
                     ->getMock();

        $feed->expects($this->once())
             ->method('getPreventUpdate')
             ->will($this->returnValue(true));

        $this->assertSame($feed, $this->class->fetch($feed));
    }

    public function testFetchAllReturnsOnAllBlock()
    {
        $feed = $this->getMockBuilder(Feed::class)
                     ->disableOriginalConstructor()
                     ->getMock();

        $this->mapper->expects($this->once())
                     ->method('findAll')
                     ->will($this->returnValue([$feed, $feed]));

        $feed->expects($this->exactly(2))
             ->method('getPreventUpdate')
             ->will($this->returnValue(true));

        $this->class->fetchAll();
    }

    public function testFetchReturnsOnReadError()
    {
        $feed = $this->getMockBuilder(Feed::class)
                     ->disableOriginalConstructor()
                     ->getMock();

        $feed->expects($this->once())
             ->method('getPreventUpdate')
             ->will($this->returnValue(false));

        $feed->expects($this->once())
             ->method('getLocation')
             ->will($this->returnValue('location'));

        $this->fetcher->expects($this->once())
                      ->method('fetch')
                      ->will($this->throwException(new ReadErrorException('FAIL')));

        $feed->expects($this->once())
            ->method('getUpdateErrorCount')
            ->will($this->returnValue(1));

        $feed->expects($this->once())
            ->method('setUpdateErrorCount')
            ->with(2);

        $feed->expects($this->once())
            ->method('setLastUpdateError')
            ->with('FAIL');

        $this->mapper->expects($this->once())
            ->method('update')
            ->with($feed);

        $this->class->fetch($feed);
    }

    public function testFetchReturnsNoUpdate()
    {
        $feed = Feed::fromParams([
            'id' => 1,
            'location' => 'location',
            'updateErrorCount' => 2,
            'lastUpdateError' => 'previous failure',
            'maxUnreadAge' => 7,
        ]);

        $this->fetcher->expects($this->once())
                      ->method('fetch')
                      ->will($this->returnValue([null, []]));
        $this->itemService->expects($this->once())
            ->method('markOldUnreadAsRead')
            ->with(1, 7)
            ->willReturn(3);

        $this->mapper->expects($this->once())
            ->method('update')
            ->with($feed)
            ->willReturn($feed);

        $result = $this->class->fetch($feed);

        $this->assertSame($feed, $result);
        $this->assertSame(0, $feed->getUpdateErrorCount());
        $this->assertNull($feed->getLastUpdateError());
        $this->assertSame(3, $feed->getUnreadCount());
    }

    public function testFetchSucceedsEmptyItems()
    {
           $feed = Feed::fromParams([
              'id' => 1,
              'userId' => 'jack',
              'location' => 'location',
              'updateMode' => FEED::UPDATE_MODE_NORMAL,
           ]);

        $new_feed = $this->getMockBuilder(Feed::class)
            ->disableOriginalConstructor()
            ->getMock();

        $this->fetcher->expects($this->once())
                      ->method('fetch')
                      ->will($this->returnValue([$new_feed, []]));

        $this->mapper->expects($this->exactly(1))
            ->method('update')
            ->with($feed)
            ->will($this->returnValue($feed));

        $this->assertEquals($feed, $this->class->fetch($feed));
        $this->assertEquals(0, $feed->getUnreadCount());
    }

    public function testFetchMarksExistingOldUnreadItemsRead()
    {
        $feed = Feed::fromParams([
            'id' => 1,
            'userId' => $this->uid,
            'location' => 'url.com',
            'updateMode' => FEED::UPDATE_MODE_NORMAL,
            'maxUnreadAge' => 7,
        ]);

        $newFeed = $this->getMockBuilder(Feed::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->fetcher->expects($this->once())
            ->method('fetch')
            ->willReturn([$newFeed, []]);

        $this->itemService->expects($this->once())
            ->method('markOldUnreadAsRead')
            ->with(1, 7)
            ->willReturn(3);
        $this->itemService->expects($this->never())->method('findAllInFeed');
        $this->itemService->expects($this->never())->method('read');
        $this->mapper->expects($this->once())
            ->method('update')
            ->with($feed)
            ->willReturn($feed);

        $this->assertSame($feed, $this->class->fetch($feed));
        $this->assertEquals(3, $feed->getUnreadCount());
    }

    public function testFetchSucceedsFullItems()
    {
        $feed = Feed::fromParams([
            'id'         => 1,
            'location'   => 'url.com',
            'updateMode' => FEED::UPDATE_MODE_NORMAL,
        ]);

        $new_feed = $this->getMockBuilder(Feed::class)
            ->disableOriginalConstructor()
            ->getMock();

        $item1 = Item::fromParams(['id' => 1, 'body' => '1', 'unread' => true]);
        $item2 = Item::fromParams(['id' => 2, 'body' => '2', 'unread' => true]);
        $this->fetcher->expects($this->once())
                      ->method('fetch')
                      ->will($this->returnValue([$new_feed, [$item1, $item2]]));

        $this->mapper->expects($this->exactly(1))
            ->method('update')
            ->with($feed)
            ->will($this->returnValue($feed));

        $purifyCalls = [['2'], ['1']];
        $purifyIndex = 0;

        $this->purifier->expects($this->exactly(2))
            ->method('purify')
            ->willReturnCallback(function (...$args) use (&$purifyCalls, &$purifyIndex) {
                $this->assertEquals($purifyCalls[$purifyIndex], $args);
                $purifyIndex++;
                return $args[0]; // returnArgument(0)
            });

        $insertOrUpdateCalls = [
            [$item2, FEED::UPDATE_MODE_NORMAL, 0, $feed->getUserId()],
            [$item1, FEED::UPDATE_MODE_NORMAL, 0, $feed->getUserId()],
        ];
        $insertOrUpdateIndex = 0;

        $this->itemService->expects($this->exactly(2))
            ->method('insertOrUpdate')
            ->willReturnCallback(function (...$args) use (&$insertOrUpdateCalls, &$insertOrUpdateIndex, $feed) {
                $this->assertEquals($insertOrUpdateCalls[$insertOrUpdateIndex], $args);
                $insertOrUpdateIndex++;
                return $feed;
            });

        $this->assertSame($feed, $this->class->fetch($feed));
        $this->assertEquals(2, $feed->getUnreadCount());
    }

    public function testFetchSucceedsSanitizesMediaDescription()
    {
        $feed = Feed::fromParams([
            'id'         => 1,
            'location'   => 'url.com',
            'updateMode' => 1,
        ]);

        $new_feed = $this->getMockBuilder(Feed::class)
            ->disableOriginalConstructor()
            ->getMock();

        $item1 = Item::fromParams([
            'id' => 1, 
            'body' => '<p>body content</p>',
            'unread' => true,
            'mediaDescription' => '<p>media desc with <script>alert("xss")</script></p>'
        ]);
        
        $this->fetcher->expects($this->once())
                      ->method('fetch')
                      ->will($this->returnValue([$new_feed, [$item1]]));

        $this->mapper->expects($this->exactly(1))
            ->method('update')
            ->with($feed)
            ->will($this->returnValue($feed));

        // Purifier should be called twice: once for body, once for media description
        $purifyCallIndex = 0;
        $expectedPurifyCalls = [
            '<p>body content</p>',
            '<p>media desc with <script>alert("xss")</script></p>'
        ];

        $this->purifier->expects($this->exactly(2))
            ->method('purify')
            ->willReturnCallback(function ($input) use (&$purifyCallIndex, $expectedPurifyCalls) {
                $this->assertEquals($expectedPurifyCalls[$purifyCallIndex], $input);
                $purifyCallIndex++;
                // Simulate sanitizer removing script tags
                return str_replace(['<script>', '</script>'], '', $input);
            });

        $this->itemService->expects($this->once())
            ->method('insertOrUpdate')
            ->willReturn($item1);

        $this->assertSame($feed, $this->class->fetch($feed));
        $this->assertEquals(1, $feed->getUnreadCount());
    }

    public function testFetchSkipsPurifyForItemWithoutBody()
    {
        $feed = Feed::fromParams([
            'id'         => 1,
            'location'   => 'url.com',
            'updateMode' => FEED::UPDATE_MODE_NORMAL,
        ]);

        $new_feed = $this->getMockBuilder(Feed::class)
            ->disableOriginalConstructor()
            ->getMock();

        // metadata-only items carry no body; the stored body is kept instead
        $item = Item::fromParams(['id' => 1, 'unread' => true]);
        $this->assertNull($item->getBody());

        $this->fetcher->expects($this->once())
                      ->method('fetch')
                      ->will($this->returnValue([$new_feed, [$item]]));

        $this->mapper->expects($this->exactly(1))
            ->method('update')
            ->with($feed)
            ->will($this->returnValue($feed));

        $this->purifier->expects($this->never())
            ->method('purify');

        $this->itemService->expects($this->once())
            ->method('insertOrUpdate')
            ->willReturn($item);

        $this->assertSame($feed, $this->class->fetch($feed));
        $this->assertNull($item->getBody());
        $this->assertEquals(1, $feed->getUnreadCount());
    }

    public function testDiagnoseSkipsPurifyForItemWithoutBody(): void
    {
        $feed = new Feed();
        $feed->setId(7);
        $feed->setUserId($this->uid);
        $feed->setUrl('https://example.test/feed.xml');
        $feed->setLocation('https://example.test/feed.xml');
        $feed->setFullTextEnabled(false);
        $feed->setUpdateMode(Feed::UPDATE_MODE_SILENT);
        $feed->setMaxUnreadAge(7);

        $fetchedFeed = new Feed();
        $fetchedFeed->setLocation($feed->getUrl());
        $fetchedFeed->setNextUpdateTime(1000);

        $item = new Item();
        $item->setTitle('Bodyless article');
        $item->setGuid('article-guid');
        $item->setGuidHash(md5('article-guid'));
        $item->setUrl('https://example.test/old');
        $item->setPubDate(1234);

        $this->fetcher->expects($this->once())
            ->method('fetch')
            ->willReturn([$fetchedFeed, [$item]]);
        $this->purifier->expects($this->never())
            ->method('purify');
        $this->filterService->expects($this->once())
            ->method('findByFeedId')
            ->with($this->uid, 7)
            ->willReturn(null);
        $this->filterService->expects($this->once())
            ->method('compileFilterMatcher')
            ->with(null)
            ->willReturn(null);
        $this->itemService->expects($this->once())
            ->method('diagnoseItem')
            ->willReturn([
                'action' => 'inserted',
                'previousUnread' => null,
                'fetchedUnread' => true,
                'unread' => true,
                'fingerprintChanged' => true,
                'storedFingerprint' => null,
                'fetchedFingerprint' => 'new-fingerprint',
                'changedFields' => [],
            ]);

        $result = $this->class->diagnose($feed, true);

        $this->assertSame('modified', $result['status']);
        $this->assertSame(1, $result['counts']['inserted']);
        $this->assertNull($item->getBody());
    }

    public function testMarkDeleted()
    {
        $feed = Feed::fromParams(['id' => 3]);
        $feed2 = Feed::fromParams(['id' => 3]);
        $feed2->setDeletedAt($this->time);

        $this->mapper->expects($this->once())
            ->method('findFromUser')
            ->with($this->uid, 3)
            ->will($this->returnValue($feed));
        $this->mapper->expects($this->once())
            ->method('update')
            ->with($feed);

        $this->class->update($this->uid, $feed);
    }


    public function testDeletePublishesDeletedActivity()
    {
        $feed = Feed::fromParams([
            'id' => 3,
            'title' => 'Example Feed',
            'folderId' => 10,
        ]);

        $this->mapper->expects($this->once())
            ->method('findFromUser')
            ->with($this->uid, 3)
            ->willReturn($feed);
        $this->mapper->expects($this->once())
            ->method('delete')
            ->with($feed)
            ->willReturn($feed);
        $this->activityManager->expects($this->once())
            ->method('feedDeleted')
            ->with($this->uid, $feed);

        $this->assertSame($feed, $this->class->delete($this->uid, 3));
    }

    public function testUpdatePublishesMovedActivity()
    {
        $oldFeed = Feed::fromParams([
            'id' => 3,
            'title' => 'Example Feed',
            'folderId' => 10,
        ]);
        $updatedFeed = Feed::fromParams([
            'id' => 3,
            'title' => 'Example Feed',
            'folderId' => 10,
        ]);
        $updatedFeed->resetUpdatedFields();
        $updatedFeed->setFolderId(20);

        $this->mapper->expects($this->once())
            ->method('findFromUser')
            ->with($this->uid, 3)
            ->willReturn($oldFeed);
        $this->mapper->expects($this->once())
            ->method('update')
            ->with($updatedFeed)
            ->willReturn($updatedFeed);
        $this->activityManager->expects($this->once())
            ->method('feedMoved')
            ->with($this->uid, $updatedFeed, 10, 20);
        $this->activityManager->expects($this->never())
            ->method('feedDeleted');

        $this->assertSame($updatedFeed, $this->class->update($this->uid, $updatedFeed));
    }

    public function testUpdatePublishesDeletedActivity()
    {
        $oldFeed = Feed::fromParams([
            'id' => 3,
            'title' => 'Example Feed',
            'folderId' => 10,
        ]);
        $updatedFeed = Feed::fromParams([
            'id' => 3,
            'title' => 'Example Feed',
            'folderId' => 10,
        ]);
        $updatedFeed->resetUpdatedFields();
        $updatedFeed->setDeletedAt($this->time);

        $this->mapper->expects($this->once())
            ->method('findFromUser')
            ->with($this->uid, 3)
            ->willReturn($oldFeed);
        $this->mapper->expects($this->once())
            ->method('update')
            ->with($updatedFeed)
            ->willReturn($updatedFeed);
        $this->activityManager->expects($this->once())
            ->method('feedDeleted')
            ->with($this->uid, $updatedFeed);
        $this->activityManager->expects($this->never())
            ->method('feedMoved');

        $this->assertSame($updatedFeed, $this->class->update($this->uid, $updatedFeed));
    }


    public function testUnmarkDeleted()
    {
        $feed = Feed::fromParams(['id' => 3]);
        $feed2 = Feed::fromParams(['id' => 3]);
        $feed2->setDeletedAt(0);

        $this->mapper->expects($this->once())
            ->method('findFromUser')
            ->with($this->uid, 3)
            ->will($this->returnValue($feed));
        $this->mapper->expects($this->once())
            ->method('update')
            ->with($feed2);

        $this->class->update($this->uid, $feed);
    }


    public function testPurgeDeleted()
    {
        $feed1 = new Feed();
        $feed1->setId(3);
        $feed2 = new Feed();
        $feed2->setId(5);
        $feeds = [$feed1, $feed2];


        $this->mapper->expects($this->exactly(1))
            ->method('purgeDeleted')
            ->with($this->uid, 1);

        $this->class->purgeDeleted($this->uid, 1);
    }


    public function testPurgeDeletedWithoutInterval()
    {
        $this->mapper->expects($this->exactly(1))
            ->method('purgeDeleted')
            ->with($this->uid, false);

        $this->class->purgeDeleted($this->uid, false);
    }


    public function testfindAllFromAllUsers()
    {
        $expected = ['hi'];
        $this->mapper->expects($this->once())
            ->method('findAll')
            ->will($this->returnValue($expected));
        $result = $this->class->findAll();
        $this->assertEquals($expected, $result);
    }


    public function testOrdering()
    {
        $feed = Feed::fromRow(['id' => 3]);
        $this->mapper->expects($this->once())
            ->method('findFromUser')
            ->with($this->uid, $feed->getId())
            ->will($this->returnValue($feed));

        $feed->setOrdering(2);
        $this->mapper->expects($this->once())
            ->method('update')
            ->with($feed);

        $this->class->update($this->uid, $feed);
    }


    public function testPatchEnableFullText()
    {
        $feed = Feed::fromRow(
            [
                'id' => 3,
                'http_last_modified' => 1,
                'full_text_enabled' => false
            ]
        );
        $feed2 = Feed::fromRow(['id' => 3]);
        $this->mapper->expects($this->exactly(1))
            ->method('findFromUser')
            ->with($this->uid, $feed->getId())
            ->willReturnOnConsecutiveCalls($this->returnValue($feed));

        $feed2->setFullTextEnabled(false);
        $feed2->setHttpLastModified('1');
        $feed2->resetUpdatedFields();

        $this->mapper->expects($this->exactly(1))
            ->method('update')
            ->with($feed2);

        $this->class->update($this->uid, $feed);
    }

    public function testPatchDoesNotExist()
    {
        $this->expectException('OCA\News\Service\Exceptions\ServiceNotFoundException');
        $feed = Feed::fromRow(['id' => 3]);
        $this->mapper->expects($this->once())
            ->method('findFromUser')
            ->will($this->throwException(new DoesNotExistException('')));

        $this->class->update($this->uid, $feed);
    }


    public function testSetPinned()
    {
        $feed = Feed::fromRow(['id' => 3, 'pinned' => false]);
        $this->mapper->expects($this->once())
            ->method('findFromUser')
            ->with($this->uid, $feed->getId())
            ->will($this->returnValue($feed));

        $feed->setPinned(true);
        $this->mapper->expects($this->once())
            ->method('update')
            ->with($feed);

        $this->class->update($this->uid, $feed);
    }


    public function testExistsForUser()
    {
        $feed = Feed::fromRow(['id' => 3, 'pinned' => false]);
        $this->mapper->expects($this->once())
            ->method('findByURL')
            ->with($this->uid, 'url')
            ->will($this->returnValue($feed));

        $this->assertTrue($this->class->existsForUser($this->uid, 'url'));
    }

    public function testDoesNotExistsForUser()
    {
        $this->mapper->expects($this->once())
            ->method('findByURL')
            ->with($this->uid, 'url')
            ->will($this->throwException(new DoesNotExistException('no!')));

        $this->assertFalse($this->class->existsForUser($this->uid, 'url'));
    }

    public function testFindAllFromUser()
    {
        $this->mapper->expects($this->once())
            ->method('findAllFromUser')
            ->with($this->uid, [])
            ->will($this->returnValue([]));

        $this->assertEquals([], $this->class->findAllForUser($this->uid, []));
    }

    public function testFindAllFromFolder()
    {
        $this->mapper->expects($this->once())
            ->method('findAllFromFolder')
            ->with(null)
            ->will($this->returnValue([]));

        $this->assertEquals([], $this->class->findAllFromFolder(null));
    }

    public function testFindAllFromUserRecursive()
    {
        $feed1 = new Feed();
        $feed1->setId(1);

        $feed2 = new Feed();
        $feed2->setId(2);

        $this->mapper->expects($this->once())
            ->method('findAllFromUser')
            ->with($this->uid)
            ->will($this->returnValue([$feed1, $feed2]));

        $findAllInFeedCalls = [['jack', 1], ['jack', 2]];
        $findAllInFeedIndex = 0;

        $this->itemService->expects($this->exactly(2))
                          ->method('findAllInFeed')
                          ->willReturnCallback(function (...$args) use (&$findAllInFeedCalls, &$findAllInFeedIndex) {
                              $this->assertEquals($findAllInFeedCalls[$findAllInFeedIndex], $args);
                              $findAllInFeedIndex++;
                              return ['a'];
                          });

        $feeds = $this->class->findAllForUserRecursive($this->uid);
        $this->assertEquals(['a'], $feeds[0]->items);
        $this->assertEquals(['a'], $feeds[1]->items);
    }

    public function testRead()
    {
        $feed1 = new Feed();
        $feed1->setId(1);

        $this->mapper->expects($this->once())
            ->method('findFromUser')
            ->with($this->uid, 1)
            ->will($this->returnValue($feed1));

        $this->mapper->expects($this->exactly(1))
                     ->method('read')
                     ->with('jack', 1, null);

        $this->class->read($this->uid, 1);
    }
}
