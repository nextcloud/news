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

use OCA\News\Db\ItemMapperV2;
use OCA\News\Event\ItemCreatedEvent;
use OCA\News\Event\ItemUpdatedEvent;
use OCA\News\Scraper\Scraper;
use OCA\News\Utility\HtmlSanitizer;
use OCA\News\Service\Exceptions\ServiceConflictException;
use OCA\News\Service\Exceptions\ServiceValidationException;
use OCA\News\Service\Exceptions\ServiceNotFoundException;
use OCA\News\Service\ItemServiceV2;
use \OCP\AppFramework\Db\DoesNotExistException;

use \OCA\News\Db\Feed;
use \OCA\News\Db\Item;
use \OCA\News\Db\ListType;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Class ItemServiceTest
 *
 * @package OCA\News\Tests\Unit\Service
 */
class ItemServiceTest extends TestCase
{

    /**
     * @var MockObject|ItemMapperV2
     */
    private $mapper;
    /**
     * @var  ItemServiceV2
     */
    private $class;

    /**
     * @var MockObject|IAppConfig
     */
    private $config;

    /**
     * @var MockObject|LoggerInterface
     */
    private $logger;

    /**
     * @var MockObject|Scraper
     */
    private $scraper;

    /**
     * @var MockObject|HtmlSanitizer
     */
    private $purifier;

    /**
     * @var MockObject|IEventDispatcher
     */
    private $dispatcher;

    /**
     * @var int
     */
    private $newestItemId;
    /**
     * @var string
     */
    private $user;
    /**
     * @var string
     */
    private $offset;
    private $limit;
    private $showAll;
    private $updatedSince;
    private $id;


    protected function setUp(): void
    {
        $this->mapper = $this->getMockBuilder(ItemMapperV2::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->config = $this->getMockBuilder(IAppConfig::class)
            ->disableOriginalConstructor()
            ->getMock();

        $this->logger = $this->getMockBuilder(LoggerInterface::class)
            ->disableOriginalConstructor()
            ->getMock();

        $this->scraper = $this->getMockBuilder(Scraper::class)
            ->disableOriginalConstructor()
            ->getMock();

        $this->purifier = $this->getMockBuilder(HtmlSanitizer::class)
            ->disableOriginalConstructor()
            ->getMock();

        $this->dispatcher = $this->getMockBuilder(IEventDispatcher::class)
            ->getMock();

        $this->class = new ItemServiceV2(
            $this->mapper,
            $this->logger,
            $this->config,
            $this->scraper,
            $this->purifier,
            $this->dispatcher
        );
        $this->user = 'jack';
        $this->id = 3;
        $this->updatedSince = 20333;
        $this->showAll = true;
        $this->offset = 5;
        $this->limit = 20;
        $this->newestItemId = 4;
    }

    public function testFindAllNewFeed()
    {
        $this->mapper->expects($this->once())
            ->method('findAllInFeedAfter')
            ->with('jack', 2, 20333, true)
            ->will($this->returnValue([]));

        $result = $this->class->findAllInFeedAfter($this->user, 2, 20333, true);
        $this->assertEquals([], $result);
    }

    public function testFindAllNewFolder()
    {
        $this->mapper->expects($this->once())
            ->method('findAllInFolderAfter')
            ->with('jack', 2, 20333, true)
            ->will($this->returnValue([]));

        $result = $this->class->findAllInFolderAfter($this->user, 2, 20333, true);
        $this->assertEquals([], $result);
    }

    public function testFindAllNewItem()
    {
        $this->mapper->expects($this->once())
            ->method('findAllAfter')
            ->with('jack', 2, 20333)
            ->will($this->returnValue([]));

        $result = $this->class->findAllAfter($this->user, 2, 20333);
        $this->assertEquals([], $result);
    }

    public function testFindAllNewItemWrongType()
    {
        $this->expectException(ServiceValidationException::class);
        $this->expectExceptionMessage('Trying to find in unknown type');

        $this->mapper->expects($this->never())
            ->method('findAllAfter');

        $result = $this->class->findAllAfter($this->user, 5, 20333);
        $this->assertEquals([], $result);
    }

    public function testFindAllFeed()
    {
        $this->mapper->expects($this->once())
            ->method('findAllFeed')
            ->with('jack', 3, 20, 5, true, false, [])
            ->will($this->returnValue(['val']));

        $result = $this->class->findAllInFeedWithFilters(
            'jack',
            3,
            20,
            5,
            true,
            false
        );
        $this->assertEquals(['val'], $result);
    }

    public function testFindAllFolder()
    {
        $this->mapper->expects($this->once())
            ->method('findAllFolder')
            ->with('jack', 3, 20, 5, true, true, [])
            ->will($this->returnValue(['val']));

        $result = $this->class->findAllInFolderWithFilters(
            'jack',
            3,
            20,
            5,
            true,
            true,
            []
        );
        $this->assertEquals(['val'], $result);
    }

    public function testFindAllItems()
    {
        $type = ListType::STARRED;
        $this->mapper->expects($this->once())
            ->method('findAllItems')
            ->with(0, 'jack', $type, 20, 5, true, [])
            ->will($this->returnValue(['val']));

        $result = $this->class->findAllWithFilters('jack', $type, 20, 5, true);
        $this->assertEquals(['val'], $result);
    }

    public function testFindAllSearch()
    {
        $type = ListType::STARRED;
        $search = ['test'];


        $this->mapper->expects($this->once())
            ->method('findAllItems')
            ->with(0, 'jack', $type, 20, 5, true, $search)
            ->will($this->returnValue(['val']));

        $result = $this->class->findAllWithFilters('jack', $type, 20, 5, true, $search);
        $this->assertEquals(['val'], $result);
    }

    public function testFindAll()
    {
        $this->mapper->expects($this->once())
            ->method('findAll')
            ->will($this->returnValue(['val']));

        $result = $this->class->findAll();
        $this->assertEquals(['val'], $result);
    }

    public function testStarByGuid()
    {
        $itemId = 3;
        $feedId = 5;
        $guidHash = md5('hihi');

        $item = new Item();
        $item->setId($itemId);
        $item->setStarred(false);

        $expectedItem = new Item();
        $expectedItem->setStarred(true);
        $expectedItem->setId($itemId);

        $this->mapper->expects($this->once())
            ->method('findForUserByGuidHash')
            ->with('jack', $feedId, $guidHash)
            ->will($this->returnValue($item));

        $this->mapper->expects($this->once())
            ->method('update')
            ->with($this->equalTo($expectedItem));

        $this->class->starByGuid('jack', $feedId, $guidHash, true);

        $this->assertTrue($item->isStarred());
    }

    public function testUnstar()
    {
        $itemId = 3;
        $feedId = 5;
        $guidHash = md5('hihi');

        $item = new Item();
        $item->setId($itemId);
        $item->setStarred(true);

        $expectedItem = new Item();
        $expectedItem->setStarred(true); //workaround to set starred as updated field
        $expectedItem->setStarred(false);
        $expectedItem->setId($itemId);

        $this->mapper->expects($this->once())
            ->method('findForUserByGuidHash')
            ->with('jack', $feedId, $guidHash)
            ->will($this->returnValue($item));

        $this->mapper->expects($this->once())
            ->method('update')
            ->with($this->equalTo($expectedItem));

        $this->class->starByGuid('jack', $feedId, $guidHash, false);

        $this->assertFalse($item->isStarred());
    }

    public function testRead()
    {
        $item = $this->getMockBuilder(Item::class)
                     ->getMock();

        $item->expects($this->once())
             ->method('setUnread')
             ->with(false);

        $this->mapper->expects($this->once())
            ->method('findFromUser')
            ->with('jack', 3)
            ->will($this->returnValue($item));

        $this->mapper->expects($this->once())
            ->method('update')
            ->with($item)
            ->will($this->returnValue($item));

        $this->class->read('jack', 3, true);
    }

    public function testStar()
    {
        $item = $this->getMockBuilder(Item::class)
                     ->getMock();

        $item->expects($this->once())
             ->method('setStarred')
             ->with(true);

        $this->mapper->expects($this->once())
            ->method('findFromUser')
            ->with('jack', 3)
            ->will($this->returnValue($item));

        $this->mapper->expects($this->once())
            ->method('update')
            ->with($item)
            ->will($this->returnValue($item));

        $this->class->star('jack', 3, true);
    }

    public function testStarByGuidDoesNotExist()
    {

        $this->expectException(ServiceNotFoundException::class);
        $this->mapper->expects($this->once())
            ->method('findForUserByGuidHash')
            ->will($this->throwException(new DoesNotExistException('')));

        $this->class->starByGuid('jack', 1, 'hash', true);
    }

    public function testStarByGuidDuplicate()
    {

        $this->expectException(ServiceConflictException::class);
        $this->mapper->expects($this->once())
            ->method('findForUserByGuidHash')
            ->will($this->throwException(new MultipleObjectsReturnedException('')));

        $this->class->starByGuid('jack', 1, 'hash', true);
    }

    public function testReadAll()
    {
        $highestItemId = 6;

        $this->mapper->expects($this->once())
            ->method('readAll')
            ->with('jack', $highestItemId);

        $this->class->readAll('jack', $highestItemId);
    }

    public function testGetNewestItemId()
    {
        $this->mapper->expects($this->once())
            ->method('newest')
            ->with($this->equalTo('jack'))
            ->will($this->returnValue(Item::fromParams(['id' => 12])));

        $result = $this->class->newest('jack');
        $this->assertEquals(12, $result->getId());
    }

    public function testGetNewestItemIdDoesNotExist()
    {
        $this->mapper->expects($this->once())
            ->method('newest')
            ->with($this->equalTo('jack'))
            ->will(
                $this->throwException(
                    new DoesNotExistException('There are no items')
                )
            );

        $this->expectException(ServiceNotFoundException::class);
        $this->class->newest('jack');
    }

    public function testGetNewestItemDuplicate()
    {
        $this->mapper->expects($this->once())
            ->method('newest')
            ->with($this->equalTo('jack'))
            ->will(
                $this->throwException(
                    new MultipleObjectsReturnedException('There are no items')
                )
            );

        $this->expectException(ServiceConflictException::class);
        $this->class->newest('jack');
    }

    public function testStarredCount()
    {
        $this->mapper->expects($this->once())
            ->method('findAllFromUser')
            ->with('jack', ['starred' => 1])
            ->will($this->returnValue([new Item(), new Item()]));

        $result = $this->class->starred('jack');

        $this->assertEquals(2, count($result));
    }

    public function testInsertOrUpdateInserts()
    {
        $item = $this->getMockBuilder(Item::class)
                     ->getMock();

        $item->expects($this->once())
             ->method('getFeedId')
             ->will($this->returnValue(1));

        $item->expects($this->once())
             ->method('getGuidHash')
             ->will($this->returnValue('hash'));

        $this->mapper->expects($this->once())
            ->method('findByGuidHash')
            ->with(1, 'hash')
            ->will($this->throwException(new DoesNotExistException('exception')));

        $this->mapper->expects($this->once())
            ->method('insert')
            ->with($item)
            ->will($this->returnValue($item));

        $result = $this->class->insertOrUpdate($item, FEED::UPDATE_MODE_SILENT);

        $this->assertEquals($item, $result);
    }

    public function testInsertOrUpdateMarksDuplicateFromOtherFeedRead()
    {
        $item = new Item();
        $item->setUnread(true);
        $item->setFeedId(2);
        $item->setGuidHash('dup');
        $item->setUrl('https://example.com/a');

        $this->mapper->expects($this->once())
            ->method('findByGuidHash')
            ->with(2, 'dup')
            ->will($this->throwException(new DoesNotExistException('exception')));

        $this->mapper->expects($this->once())
            ->method('existsInOtherFeed')
            ->with('jack', 2, 'dup', 'https://example.com/a', null)
            ->will($this->returnValue(true));

        $this->mapper->expects($this->once())
            ->method('insert')
            ->will($this->returnArgument(0));

        $result = $this->class->insertOrUpdate($item, FEED::UPDATE_MODE_NORMAL, 0, 'jack');

        $this->assertFalse($result->isUnread());
    }

    public function testInsertOrUpdateKeepsItemUnreadWithoutDuplicate()
    {
        $item = new Item();
        $item->setUnread(true);
        $item->setFeedId(2);
        $item->setGuidHash('dup');

        $this->mapper->expects($this->once())
            ->method('findByGuidHash')
            ->will($this->throwException(new DoesNotExistException('exception')));

        $this->mapper->expects($this->once())
            ->method('existsInOtherFeed')
            ->will($this->returnValue(false));

        $this->mapper->expects($this->once())
            ->method('insert')
            ->will($this->returnArgument(0));

        $result = $this->class->insertOrUpdate($item, FEED::UPDATE_MODE_NORMAL, 0, 'jack');

        $this->assertTrue($result->isUnread());
    }

    public function testUnreadAgeClassification()
    {
        $oldItem = new Item();
        $oldItem->setPubDate(time() - (8 * 86400));
        $recentItem = new Item();
        $recentItem->setPubDate(time() - (2 * 86400));
        $missingDateItem = new Item();
        $missingDateItem->setPubDate(0);

        $this->assertTrue($this->class->isOlderThanUnreadAge($oldItem, 7));
        $this->assertFalse($this->class->isOlderThanUnreadAge($recentItem, 7));
        $this->assertFalse($this->class->isOlderThanUnreadAge($missingDateItem, 7));
        $this->assertFalse($this->class->isOlderThanUnreadAge($oldItem, 0));
    }

    public function testMarkOldUnreadAsReadUsesAgeCutoff()
    {
        $before = time() - (7 * 86400);
        $this->mapper->expects($this->once())
            ->method('markOldUnreadAsRead')
            ->with(1, $this->callback(function (int $cutoff) use ($before): bool {
                return $cutoff >= $before && $cutoff <= time() - (7 * 86400);
            }))
            ->willReturn(3);

        $this->assertSame(3, $this->class->markOldUnreadAsRead(1, 7));
    }

    public function testInsertOrUpdateMarksOldItemRead()
    {
        $item = new Item();
        $item->setUnread(true);
        $item->setPubDate(time() - (8 * 86400));
        $item->setFeedId(1);
        $item->setGuidHash('old');

        $this->mapper->expects($this->once())
            ->method('findByGuidHash')
            ->with(1, 'old')
            ->will($this->throwException(new DoesNotExistException('exception')));
        $this->mapper->expects($this->once())
            ->method('insert')
            ->with($item)
            ->will($this->returnValue($item));

        $result = $this->class->insertOrUpdate($item, FEED::UPDATE_MODE_NORMAL, 7);

        $this->assertFalse($result->isUnread());
    }

    public function testInsertOrUpdateKeepsRecentAndMissingDateUnread()
    {
        $recentItem = new Item();
        $recentItem->setUnread(true);
        $recentItem->setPubDate(time() - (2 * 86400));
        $recentItem->setFeedId(1);
        $recentItem->setGuidHash('recent');

        $missingDateItem = new Item();
        $missingDateItem->setUnread(true);
        $missingDateItem->setPubDate(0);
        $missingDateItem->setFeedId(1);
        $missingDateItem->setGuidHash('missing');

        $this->mapper->expects($this->exactly(2))
            ->method('findByGuidHash')
            ->will($this->throwException(new DoesNotExistException('exception')));
        $this->mapper->expects($this->exactly(2))
            ->method('insert')
            ->willReturnArgument(0);

        $this->assertTrue(
            $this->class->insertOrUpdate($recentItem, FEED::UPDATE_MODE_NORMAL, 7)->isUnread()
        );
        $this->assertTrue(
            $this->class->insertOrUpdate($missingDateItem, FEED::UPDATE_MODE_NORMAL, 7)->isUnread()
        );
    }

    public function testInsertOrUpdateKeepsOldItemUnreadWhenDisabled()
    {
        $item = new Item();
        $item->setUnread(true);
        $item->setPubDate(time() - (8 * 86400));
        $item->setFeedId(1);
        $item->setGuidHash('disabled');

        $this->mapper->expects($this->once())
            ->method('findByGuidHash')
            ->with(1, 'disabled')
            ->will($this->throwException(new DoesNotExistException('exception')));
        $this->mapper->expects($this->once())
            ->method('insert')
            ->with($item)
            ->will($this->returnValue($item));

        $result = $this->class->insertOrUpdate($item, FEED::UPDATE_MODE_NORMAL, 0);

        $this->assertTrue($result->isUnread());
    }

    public function testInsertOrUpdateKeepsStarredOldItemUnread()
    {
        $item = Item::fromParams([
            'feedId' => 1,
            'guidHash' => 'starred',
            'unread' => true,
            'pubDate' => time() - (8 * 86400),
        ]);
        $storedItem = Item::fromParams([
            'id' => 1,
            'starred' => true,
            'unread' => true,
        ]);

        $this->mapper->expects($this->once())
            ->method('findByGuidHash')
            ->with(1, 'starred')
            ->willReturn($storedItem);
        $this->mapper->expects($this->once())
            ->method('update')
            ->with($item)
            ->willReturn($item);

        $result = $this->class->insertOrUpdate($item, FEED::UPDATE_MODE_SILENT, 7);

        $this->assertTrue($result->isStarred());
        $this->assertTrue($result->isUnread());
    }

    public function testInsertOrUpdateUpdates()
    {
        $item = $this->getMockBuilder(Item::class)
                     ->getMock();
        $db_item = $this->getMockBuilder(Item::class)
                     ->getMock();

        $item->expects($this->once())
             ->method('getFeedId')
             ->will($this->returnValue(1));

        $item->expects($this->once())
             ->method('getGuidHash')
             ->will($this->returnValue('hash'));

        $item->expects($this->once())
             ->method('setUnread')
             ->with(true)
             ->will($this->returnSelf());

        $db_item->expects($this->once())
                ->method('isUnread')
                ->will($this->returnValue(true));

        $item->expects($this->once())
             ->method('setStarred')
             ->with(true)
            ->will($this->returnSelf());

        $db_item->expects($this->once())
                ->method('isStarred')
                ->will($this->returnValue(true));

        $item->expects($this->once())
            ->method('generateSearchIndex')
            ->will($this->returnSelf());

        $item->expects($this->once())
            ->method('getFingerprint')
            ->will($this->returnValue('fingerA'));

        $db_item->expects($this->once())
            ->method('getFingerprint')
            ->will($this->returnValue('fingerB'));

        $item->expects($this->never())
            ->method('resetUpdatedFields');

        $this->mapper->expects($this->once())
            ->method('findByGuidHash')
            ->with(1, 'hash')
            ->will($this->returnValue($db_item));

        $this->mapper->expects($this->once())
            ->method('update')
            ->with($item)
            ->will($this->returnValue($item));

        $result = $this->class->insertOrUpdate($item, FEED::UPDATE_MODE_SILENT);

        $this->assertEquals($item, $result);
    }

    public function testInsertOrUpdateSkipsSame()
    {
        $item = $this->getMockBuilder(Item::class)
                     ->getMock();
        $db_item = $this->getMockBuilder(Item::class)
                     ->getMock();

        $item->expects($this->once())
             ->method('getFeedId')
             ->will($this->returnValue(1));

        $item->expects($this->once())
             ->method('getGuidHash')
             ->will($this->returnValue('hash'));

        $item->expects($this->once())
             ->method('setUnread')
             ->with(true)
             ->will($this->returnSelf());

        $db_item->expects($this->once())
                ->method('isUnread')
                ->will($this->returnValue(true));

        $item->expects($this->once())
             ->method('setStarred')
             ->with(true)
            ->will($this->returnSelf());

        $db_item->expects($this->once())
                ->method('isStarred')
                ->will($this->returnValue(true));

        $item->expects($this->once())
            ->method('generateSearchIndex')
            ->will($this->returnSelf());

        $item->expects($this->once())
            ->method('getFingerprint')
            ->will($this->returnValue('fingerA'));

        $db_item->expects($this->once())
            ->method('getFingerprint')
            ->will($this->returnValue('fingerA'));

        $item->expects($this->once())
            ->method('resetUpdatedFields');

        $this->mapper->expects($this->once())
            ->method('findByGuidHash')
            ->with(1, 'hash')
            ->will($this->returnValue($db_item));

        $this->mapper->expects($this->once())
            ->method('update')
            ->with($item)
            ->will($this->returnValue($item));

        $result = $this->class->insertOrUpdate($item, FEED::UPDATE_MODE_SILENT);

        $this->assertEquals($item, $result);
    }

    public function testInsertOrUpdateRefreshesOnlyAuthorMetadataForUnchangedContent(): void
    {
        $stored = Item::fromParams([
            'id' => 1, 'feedId' => 1, 'guidHash' => 'hash', 'title' => 'Article',
            'url' => 'https://example.org', 'body' => 'Text', 'author' => 'Bob',
            'unread' => false, 'starred' => true,
        ]);
        $stored->generateSearchIndex();
        $stored->resetUpdatedFields();
        $oldContentHash = $stored->getContentHash();
        $incoming = Item::fromParams([
            'feedId' => 1, 'guidHash' => 'hash', 'title' => 'Article',
            'url' => 'https://example.org', 'body' => 'Text', 'author' => 'Alice, Bob',
            'unread' => true, 'starred' => false,
        ]);
        $this->mapper->method('findByGuidHash')->with(1, 'hash')->willReturn($stored);
        $this->mapper->expects($this->once())->method('update')->willReturnCallback(
            function (Item $updated) use ($stored, $oldContentHash) {
                $this->assertSame($stored, $updated);
                $this->assertSame('Alice, Bob', $updated->getAuthor());
                $this->assertFalse($updated->isUnread());
                $this->assertTrue($updated->isStarred());
                $this->assertStringContainsString('alice, bob', $updated->getSearchIndex());
                $this->assertNotSame($oldContentHash, $updated->getContentHash());
                $this->assertArrayHasKey('author', $updated->getUpdatedFields());
                $this->assertArrayNotHasKey('unread', $updated->getUpdatedFields());
                $this->assertArrayNotHasKey('starred', $updated->getUpdatedFields());
                return $updated;
            }
        );

        $this->class->insertOrUpdate($incoming, FEED::UPDATE_MODE_NORMAL);
    }

    public function testInsertOrUpdatePreservesUnread()
    {
        $item = Item::fromParams(['id' => 1, 'feedId' => '1', 'guidHash' => 'hash', 'unread' => true]);
        $db_item = Item::fromParams(['id' => 1, 'feedId' => '1', 'guidHash' => 'hash', 'unread' => false]);

        $this->mapper->expects($this->once())
            ->method('findByGuidHash')
            ->with(1, 'hash')
            ->will($this->returnValue($db_item));

        $this->mapper->expects($this->once())
            ->method('update')
            ->with($item)
            ->will($this->returnValue($item));

        $result = $this->class->insertOrUpdate($item, FEED::UPDATE_MODE_SILENT);

        $this->assertFalse($result->isUnread());
    }

    public function testInsertOrUpdatePreservesReadStateInNormalMode()
    {
        $item = Item::fromParams(['id' => 1, 'feedId' => '1', 'guidHash' => 'hash', 'unread' => true]);
        $db_item = Item::fromParams(['id' => 1, 'feedId' => '1', 'guidHash' => 'hash', 'unread' => false]);

        $this->mapper->expects($this->once())
            ->method('findByGuidHash')
            ->with(1, 'hash')
            ->will($this->returnValue($db_item));

        $this->mapper->expects($this->once())
            ->method('update')
            ->with($item)
            ->will($this->returnValue($item));

        $result = $this->class->insertOrUpdate($item, FEED::UPDATE_MODE_NORMAL);

        $this->assertFalse($result->isUnread());
    }

    public function testDiagnoseItemClassifiesNewItem(): void
    {
        $item = Item::fromParams([
            'feedId' => 1,
            'guidHash' => 'new-hash',
            'unread' => true,
        ]);
        $item->generateSearchIndex();

        $this->mapper->expects($this->once())
            ->method('findByGuidHash')
            ->with(1, 'new-hash')
            ->willThrowException(new DoesNotExistException('missing'));

        $result = $this->class->diagnoseItem($item, FEED::UPDATE_MODE_SILENT);

        $this->assertSame('inserted', $result['action']);
        $this->assertNull($result['previousUnread']);
        $this->assertTrue($result['fetchedUnread']);
        $this->assertTrue($result['unread']);
        $this->assertTrue($result['fingerprintChanged']);
        $this->assertNull($result['storedFingerprint']);
        $this->assertNotNull($result['fetchedFingerprint']);
        $this->assertSame($item->getFingerprint(), $result['fetchedFingerprint']);
        $this->assertSame([], $result['changedFields']);
    }

    public function testDiagnoseItemRecomputesFingerprintAfterBodySanitization(): void
    {
        $item = Item::fromParams([
            'feedId' => 1,
            'guidHash' => 'new-hash',
            'title' => 'Title',
            'body' => '<p class="unsafe">Body</p>',
            'url' => 'https://example.test/item',
        ]);
        $item->generateSearchIndex();
        $unsanitizedFingerprint = $item->getFingerprint();
        $item->setBody('<p>Body</p>');

        $this->mapper->expects($this->once())
            ->method('findByGuidHash')
            ->with(1, 'new-hash')
            ->willThrowException(new DoesNotExistException('missing'));

        $result = $this->class->diagnoseItem($item, FEED::UPDATE_MODE_SILENT);

        $this->assertNotSame($unsanitizedFingerprint, $result['fetchedFingerprint']);
        $this->assertSame($item->getFingerprint(), $result['fetchedFingerprint']);
    }

    public function testDiagnoseItemClassifiesUnchangedItem(): void
    {
        $item = Item::fromParams([
            'feedId' => 1,
            'guidHash' => 'same-hash',
            'title' => 'Same title',
            'body' => 'Same body',
            'url' => 'https://example.test/item',
            'unread' => true,
        ]);
        $storedItem = Item::fromParams([
            'id' => 42,
            'feedId' => 1,
            'guidHash' => 'same-hash',
            'title' => 'Same title',
            'body' => 'Same body',
            'url' => 'https://example.test/item',
            'unread' => false,
            'starred' => true,
        ]);
        $storedItem->generateSearchIndex();

        $this->mapper->expects($this->once())
            ->method('findByGuidHash')
            ->with(1, 'same-hash')
            ->willReturn($storedItem);

        $result = $this->class->diagnoseItem($item, FEED::UPDATE_MODE_SILENT);

        $this->assertSame('unchanged', $result['action']);
        $this->assertFalse($result['unread']);
        $this->assertFalse($result['fingerprintChanged']);
        $this->assertSame($item->getFingerprint(), $result['storedFingerprint']);
        $this->assertSame($item->getFingerprint(), $result['fetchedFingerprint']);
        $this->assertSame([], $result['changedFields']);
        $this->assertSame(42, $item->getId());
        $this->assertTrue($item->isStarred());
    }

    public function testDiagnoseItemReportsFetchedUnreadStateForUnchangedItem(): void
    {
        $item = Item::fromParams([
            'feedId' => 1,
            'guidHash' => 'same-hash',
            'title' => 'Same title',
            'body' => 'Same body',
            'url' => 'https://example.test/item',
            'unread' => true,
        ]);
        $storedItem = Item::fromParams([
            'feedId' => 1,
            'guidHash' => 'same-hash',
            'title' => 'Same title',
            'body' => 'Same body',
            'url' => 'https://example.test/item',
            'unread' => false,
        ]);
        $storedItem->generateSearchIndex();

        $this->mapper->expects($this->once())
            ->method('findByGuidHash')
            ->with(1, 'same-hash')
            ->willReturn($storedItem);

        $result = $this->class->diagnoseItem($item, FEED::UPDATE_MODE_NORMAL);

        $this->assertSame('unchanged', $result['action']);
        $this->assertFalse($result['previousUnread']);
        $this->assertTrue($result['fetchedUnread']);
        $this->assertFalse($result['unread']);
    }

    public function testDiagnoseNewItemKeepsFetchedUnreadBeforeAgePolicy(): void
    {
        $item = Item::fromParams([
            'feedId' => 1,
            'guidHash' => 'old-new-item',
            'pubDate' => time() - (8 * 86400),
            'unread' => true,
        ]);

        $this->mapper->expects($this->once())
            ->method('findByGuidHash')
            ->with(1, 'old-new-item')
            ->willThrowException(new DoesNotExistException('missing'));

        $result = $this->class->diagnoseItem($item, FEED::UPDATE_MODE_NORMAL, 7);

        $this->assertTrue($result['fetchedUnread']);
        $this->assertFalse($result['unread']);
    }

    public function testDiagnoseUnchangedItemUsesStoredPublicationDateForAgePolicy(): void
    {
        $item = Item::fromParams([
            'feedId' => 1,
            'guidHash' => 'same-hash',
            'title' => 'Same title',
            'body' => 'Same body',
            'pubDate' => time() - (10 * 86400),
            'unread' => true,
        ]);
        $storedItem = Item::fromParams([
            'feedId' => 1,
            'guidHash' => 'same-hash',
            'title' => 'Same title',
            'body' => 'Same body',
            'pubDate' => time() - (1 * 86400),
            'unread' => true,
        ]);
        $storedItem->generateSearchIndex();

        $this->mapper->expects($this->once())
            ->method('findByGuidHash')
            ->with(1, 'same-hash')
            ->willReturn($storedItem);

        $result = $this->class->diagnoseItem($item, FEED::UPDATE_MODE_NORMAL, 7);

        $this->assertSame('unchanged', $result['action']);
        $this->assertTrue($result['fetchedUnread']);
        $this->assertTrue($result['unread']);
    }

    public function testDiagnoseItemClassifiesUpdatedItem(): void
    {
        $item = Item::fromParams([
            'feedId' => 1,
            'guidHash' => 'changed-hash',
            'title' => 'New title',
            'body' => 'Same body',
            'unread' => true,
        ]);
        $storedItem = Item::fromParams([
            'feedId' => 1,
            'guidHash' => 'changed-hash',
            'title' => 'Old title',
            'body' => 'Same body',
            'unread' => false,
        ]);
        $storedItem->generateSearchIndex();

        $this->mapper->expects($this->once())
            ->method('findByGuidHash')
            ->with(1, 'changed-hash')
            ->willReturn($storedItem);

        $result = $this->class->diagnoseItem($item, FEED::UPDATE_MODE_NORMAL);

        $this->assertSame('updated', $result['action']);
        $this->assertFalse($result['previousUnread']);
        $this->assertFalse($result['unread']);
        $this->assertTrue($result['fingerprintChanged']);
        $this->assertNotSame($result['storedFingerprint'], $result['fetchedFingerprint']);
        $this->assertSame(['title'], $result['changedFields']);
    }

    public function testDiagnoseItemClassifiesStaleStoredFingerprint(): void
    {
        $item = Item::fromParams([
            'feedId' => 1,
            'guidHash' => 'hash',
            'title' => 'Same title',
            'body' => 'Same body',
            'url' => 'https://example.test/item',
        ]);
        $storedItem = Item::fromParams([
            'feedId' => 1,
            'guidHash' => 'hash',
            'title' => 'Same title',
            'body' => 'Same body',
            'url' => 'https://example.test/item',
            'fingerprint' => 'stale-value',
        ]);

        $this->mapper->expects($this->once())
            ->method('findByGuidHash')
            ->with(1, 'hash')
            ->willReturn($storedItem);

        $result = $this->class->diagnoseItem($item, FEED::UPDATE_MODE_SILENT);

        $this->assertSame('updated', $result['action']);
        $this->assertSame(['stored-fingerprint-stale'], $result['changedFields']);
        $this->assertSame('stale-value', $result['storedFingerprint']);
        $this->assertNotSame('stale-value', $result['fetchedFingerprint']);
    }

    public function testFindByGuidHash()
    {
        $item = $this->getMockBuilder(Item::class)
                     ->getMock();

        $this->mapper->expects($this->once())
            ->method('findByGuidHash')
            ->with(1, 'a')
            ->will($this->returnValue($item));

        $result = $this->class->findByGuidHash(1, 'a');

        $this->assertEquals($item, $result);
    }

    public function testFindAllInFeed()
    {
        $items = [new Item(), new Item()];

        $this->mapper->expects($this->once())
            ->method('findAllInFeedAfter')
            ->with('jack', 1, PHP_INT_MIN, false)
            ->will($this->returnValue($items));

        $result = $this->class->findAllInFeed('jack', 1);

        $this->assertEquals($items, $result);
    }

    public function testPurgeOverThreshold()
    {
        $this->mapper->expects($this->once())
            ->method('deleteOverThreshold')
            ->with(1, true)
            ->will($this->returnValue(1));

        $result = $this->class->purgeOverThreshold(1, true);

        $this->assertEquals(1, $result);
    }

    public function testPurgeOverThresholdWithNegative()
    {
        $this->mapper->expects($this->never())
            ->method('deleteOverThreshold');

        $result = $this->class->purgeOverThreshold(-1, true);

        $this->assertEquals(null, $result);
    }

    public function testPurgeOverThresholdNull()
    {
        $this->config->expects($this->exactly(1))
                     ->method('getValueInt')
                     ->with('news', 'autoPurgeCount', 200)
                     ->willReturn(200);

        $this->config->expects($this->exactly(1))
                     ->method('getValueBool')
                     ->with('news', 'purgeUnread', false)
                     ->willReturn(false);

        $this->mapper->expects($this->once())
             ->method('deleteOverThreshold')
             ->with(200, false);

        $this->class->purgeOverThreshold();
    }

    public function testPurgeOverThresholdSet()
    {
        $this->config->expects($this->exactly(1))
                     ->method('getValueBool')
                     ->with('news', 'purgeUnread', false)
                     ->willReturn(false);

        $this->mapper->expects($this->once())
             ->method('deleteOverThreshold')
             ->with(5);

        $this->class->purgeOverThreshold(5);
    }

    public function testFetchFulltextSuccess()
    {
        $item = $this->getMockBuilder(Item::class)
            ->disableOriginalConstructor()
            ->getMock();

        $item->expects($this->once())
             ->method('getUrl')
             ->willReturn('http://example.com');

        $this->mapper->expects($this->once())
            ->method('findFromUser')
            ->with('jack', 3)
            ->willReturn($item);

        $this->scraper->expects($this->once())
            ->method('scrape')
            ->with('http://example.com')
            ->willReturn(true);

        $htmlBody = '<p>content</p>';
        $this->scraper->expects($this->once())
            ->method('getContent')
            ->willReturn($htmlBody);

        $purifiedBody = 'content';
        $this->purifier->expects($this->once())
            ->method('purify')
            ->with($htmlBody)
            ->willReturn($purifiedBody);

        $item->expects($this->once())
            ->method('setBody')
            ->with($purifiedBody);

        $item->expects($this->once())
            ->method('generateSearchIndex');

        $this->mapper->expects($this->once())
            ->method('update')
            ->with($item)
            ->willReturn($item);

        $this->dispatcher->expects($this->once())
            ->method('dispatchTyped')
            ->with($this->callback(
                fn ($event) => $event instanceof ItemUpdatedEvent
                    && $event->getItem() === $item
                    && $event->getUserId() === 'jack'
            ));

        $result = $this->class->fetchFulltext('jack', 3);

        $this->assertNotNull($result);
    }

    public function testFetchFulltextScrapeFails()
    {
        $item = $this->getMockBuilder(Item::class)
            ->disableOriginalConstructor()
            ->getMock();

        $item->expects($this->once())
             ->method('getUrl')
             ->will($this->returnValue('http://example.com'));

        $this->mapper->expects($this->once())
            ->method('findFromUser')
            ->with('jack', 3)
            ->will($this->returnValue($item));

        $this->scraper->expects($this->once())
            ->method('scrape')
            ->with('http://example.com')
            ->willReturn(false);

        $this->mapper->expects($this->never())
            ->method('update');
        $this->dispatcher->expects($this->never())
            ->method('dispatchTyped');

        $result = $this->class->fetchFulltext('jack', 3);

        $this->assertNull($result);
    }

    public function testFetchFulltextEmptyContent()
    {
        $item = $this->getMockBuilder(Item::class)
            ->disableOriginalConstructor()
            ->getMock();

        $item->expects($this->once())
             ->method('getUrl')
             ->will($this->returnValue('http://example.com'));

        $this->mapper->expects($this->once())
            ->method('findFromUser')
            ->with('jack', 3)
            ->will($this->returnValue($item));

        $this->scraper->expects($this->once())
            ->method('scrape')
            ->with('http://example.com')
            ->willReturn(true);

        $this->scraper->expects($this->once())
            ->method('getContent')
            ->willReturn('');

        $this->mapper->expects($this->never())
            ->method('update');

        $result = $this->class->fetchFulltext('jack', 3);

        $this->assertNull($result);
    }

    public function testUpdateBody()
    {
        $item = $this->getMockBuilder(Item::class)
            ->disableOriginalConstructor()
            ->getMock();

        $this->mapper->expects($this->once())
            ->method('findFromUser')
            ->with('jack', 3)
            ->will($this->returnValue($item));

        $body = 'content';
        $this->purifier->expects($this->once())
            ->method('purify')
            ->with($body)
            ->willReturn($body);

        $item->expects($this->once())
            ->method('setBody')
            ->with($body);

        $item->expects($this->once())
            ->method('generateSearchIndex');

        $this->mapper->expects($this->once())
            ->method('update')
            ->willReturn($item);

        $this->dispatcher->expects($this->once())
            ->method('dispatchTyped')
            ->with($this->callback(
                fn ($event) => $event instanceof ItemUpdatedEvent
                    && $event->getItem() === $item
                    && $event->getUserId() === 'jack'
            ));

        $result = $this->class->updateBodyText('jack', 3, 'content');

        $this->assertNotNull($result);
    }

    public function testInsertOrUpdateDispatchesCreatedEvent()
    {
        $item = Item::fromParams(['feedId' => 1, 'guidHash' => 'hash', 'title' => 'new']);

        $this->mapper->expects($this->once())
            ->method('findByGuidHash')
            ->with(1, 'hash')
            ->will($this->throwException(new DoesNotExistException('exception')));
        $this->mapper->expects($this->once())
            ->method('insert')
            ->willReturnArgument(0);

        $this->dispatcher->expects($this->once())
            ->method('dispatchTyped')
            ->with($this->callback(
                fn ($event) => $event instanceof ItemCreatedEvent
                    && $event->getItem() === $item
                    && $event->getUserId() === 'jack'
            ));

        $this->class->insertOrUpdate($item, FEED::UPDATE_MODE_NORMAL, 0, 'jack');
    }

    public function testInsertOrUpdateDispatchesUpdatedEventWhenContentChanged()
    {
        $item = Item::fromParams(['feedId' => 1, 'guidHash' => 'hash', 'body' => 'new body']);
        $db_item = Item::fromParams(['id' => 7, 'feedId' => 1, 'guidHash' => 'hash', 'fingerprint' => 'old']);

        $this->mapper->expects($this->once())
            ->method('findByGuidHash')
            ->will($this->returnValue($db_item));
        $this->mapper->expects($this->once())
            ->method('update')
            ->willReturnArgument(0);

        $this->dispatcher->expects($this->once())
            ->method('dispatchTyped')
            ->with($this->callback(
                fn ($event) => $event instanceof ItemUpdatedEvent
                    && $event->getItem()->getId() === 7
                    && $event->getUserId() === 'jack'
            ));

        $this->class->insertOrUpdate($item, FEED::UPDATE_MODE_NORMAL, 0, 'jack');
    }

    public function testInsertOrUpdateDoesNotDispatchWhenContentUnchanged()
    {
        $item = Item::fromParams(['feedId' => 1, 'guidHash' => 'hash', 'body' => 'same body']);
        $probe = clone $item;
        $probe->generateSearchIndex();
        $db_item = Item::fromParams(
            ['id' => 7, 'feedId' => 1, 'guidHash' => 'hash', 'fingerprint' => $probe->getFingerprint()]
        );

        $this->mapper->expects($this->once())
            ->method('findByGuidHash')
            ->will($this->returnValue($db_item));
        $this->mapper->expects($this->once())
            ->method('update')
            ->willReturnArgument(0);

        $this->dispatcher->expects($this->never())
            ->method('dispatchTyped');

        $this->class->insertOrUpdate($item, FEED::UPDATE_MODE_NORMAL, 0, 'jack');
    }

    public function testInsertOrUpdateDoesNotDispatchWithoutOwner()
    {
        $item = Item::fromParams(['feedId' => 1, 'guidHash' => 'hash']);

        $this->mapper->expects($this->once())
            ->method('findByGuidHash')
            ->will($this->throwException(new DoesNotExistException('exception')));
        $this->mapper->expects($this->once())
            ->method('insert')
            ->willReturnArgument(0);

        $this->dispatcher->expects($this->never())
            ->method('dispatchTyped');

        $this->class->insertOrUpdate($item, FEED::UPDATE_MODE_NORMAL);
    }
}
