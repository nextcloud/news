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

use OCA\News\Db\Folder;
use OCA\News\Service\FeedServiceV2;
use OCA\News\Service\FolderServiceV2;
use OCA\News\Service\OpmlService;
use OCA\News\Service\Exceptions\ServiceNotFoundException;
use OCA\News\Service\Exceptions\ServiceValidationException;
use OCA\News\Utility\OPMLExporter;
use OCA\News\Utility\OPMLImporter;

use OCA\News\Db\Feed;

use Psr\Log\LoggerInterface;

use PHPUnit\Framework\TestCase;

class OPMLServiceTest extends TestCase
{
    /**
     * @var \PHPUnit\Framework\MockObject\MockObject|FolderServiceV2
     */
    private $folderService;

    /**
     * @var \PHPUnit\Framework\MockObject\MockObject|FeedServiceV2
     */
    private $feedService;

    /**
     * @var \PHPUnit\Framework\MockObject\MockObject|OPMLExporter
     */
    private $exporter;

    /**
     * @var \PHPUnit\Framework\MockObject\MockObject|OPMLImporter
     */
    private $importer;

    /** @var OpmlService */
    private $class;

    /**
     * @var \PHPUnit\Framework\MockObject\MockObject|LoggerInterface
     */
    private $logger;

    /**
     * @var string
     */
    private $uid;

    /**
     * @var string
     */
    private $time;

    protected function setUp(): void
    {
        $this->exporter = $this->getMockBuilder(OPMLExporter::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->importer = $this->getMockBuilder(OPMLImporter::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->folderService = $this
            ->getMockBuilder(FolderServiceV2::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->feedService = $this
            ->getMockBuilder(FeedServiceV2::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->logger = $this
            ->getMockBuilder(LoggerInterface::class)
            ->getMock();

        $this->time = 333333;

        $this->class = new OpmlService(
            $this->folderService,
            $this->feedService,
            $this->exporter,
            $this->importer,
            $this->logger,
        );
        $this->uid = 'jack';
    }

    public function testExportEmpty()
    {
        $this->feedService->expects($this->once())
            ->method('findAllForUser')
            ->will($this->returnValue([]));
        $this->folderService->expects($this->once())
            ->method('findAllForUser')
            ->will($this->returnValue([]));

        $domdoc = $this->getMockBuilder(\DOMDocument::class)
                       ->getMock();

        $this->exporter->expects($this->once())
            ->method('build')
            ->with([], [])
            ->will($this->returnValue($domdoc));

        $domdoc->expects($this->once())
            ->method('saveXML')
            ->will($this->returnValue('doc'));

        $this->assertEquals('doc', $this->class->export('jack'));
    }

    public function testExportSuccess()
    {
        $feed = Feed::fromParams(['id' => 1]);
        $folder = Folder::fromParams(['id' => 1]);
        $this->feedService->expects($this->once())
            ->method('findAllForUser')
            ->will($this->returnValue([$feed]));
        $this->folderService->expects($this->once())
            ->method('findAllForUser')
            ->will($this->returnValue([$folder]));

        $domdoc = $this->getMockBuilder(\DOMDocument::class)
                       ->getMock();

        $this->exporter->expects($this->once())
            ->method('build')
            ->with([$folder], [$feed])
            ->will($this->returnValue($domdoc));

        $domdoc->expects($this->once())
            ->method('saveXML')
            ->will($this->returnValue('doc'));

        $this->assertEquals('doc', $this->class->export('jack'));
    }

    public function testImportRecreatesDeletedFeedAndSkipsExistingFeed(): void
    {
        $deleted = 'https://example.test/deleted.xml';
        $existing = 'https://example.test/existing.xml';
        $new = 'https://example.test/new.xml';
        $feeds = [
            ['url' => $deleted, 'title' => 'Deleted feed', 'folder' => null],
            ['url' => $existing, 'title' => 'Existing feed', 'folder' => null],
            ['url' => $new, 'title' => 'New feed', 'folder' => null],
        ];
        $deletedFeed = Feed::fromParams(['url' => $deleted, 'deletedAt' => 1234]);
        $activeFeed = Feed::fromParams(['url' => $existing, 'deletedAt' => 0]);

        $this->importer->expects($this->once())
            ->method('import')
            ->with($this->uid, 'opml')
            ->willReturn([[], $feeds]);
        $this->folderService->method('findAllForUser')->with($this->uid)->willReturn([]);
        $this->feedService->expects($this->never())->method('purgeDeleted');
        $this->feedService->expects($this->exactly(3))
            ->method('findByURL')
            ->willReturnMap([
                [$this->uid, $deleted, $deletedFeed],
                [$this->uid, $existing, $activeFeed],
                [$this->uid, $new, null],
            ]);
        $created = [];
        $this->feedService->expects($this->exactly(2))
            ->method('create')
            ->willReturnCallback(function (...$args) use (&$created) {
                $created[] = array_slice($args, 0, 8);
                return new Feed();
            });

        $this->assertTrue($this->class->import($this->uid, 'opml'));
        $this->assertSame(
            [
                [$this->uid, $deleted, null, false, 'Deleted feed', null, null, false],
                [$this->uid, $new, null, false, 'New feed', null, null, false],
            ],
            $created
        );
    }

    public function testImportReportsErrorWhenRecreatingDeletedFeedFails(): void
    {
        $deleted = 'https://example.test/deleted.xml';
        $this->importer->method('import')->willReturn([[], [
            ['url' => $deleted, 'title' => 'Deleted feed', 'folder' => null],
        ]]);
        $this->folderService->method('findAllForUser')->willReturn([]);
        $this->feedService->expects($this->once())
            ->method('findByURL')
            ->with($this->uid, $deleted)
            ->willReturn(Feed::fromParams(['url' => $deleted, 'deletedAt' => 1234]));
        $this->feedService->expects($this->once())
            ->method('create')
            ->with($this->uid, $deleted, null, false, 'Deleted feed', null, null, false)
            ->willThrowException(new ServiceNotFoundException('Failed to fetch feed'));
        $this->logger->expects($this->once())
            ->method('warning')
            ->with('Could not import feed ' . $deleted);

        $this->expectException(ServiceValidationException::class);
        $this->expectExceptionMessage('Failed to import 1 feeds');
        $this->class->import($this->uid, 'opml');
    }
}
