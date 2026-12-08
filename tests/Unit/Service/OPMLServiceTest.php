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

    public function testImportPurgesDeletedFeeds()
    {
        // Re-importing a feed the user deleted must not be blocked by the
        // soft deleted row, so the import purges it like the manual feed
        // creation does.
        $feed = ['url' => 'http://example.com/feed', 'title' => 'Example', 'folder' => null];

        $this->importer->expects($this->once())
            ->method('import')
            ->will($this->returnValue([[], [$feed]]));

        $this->feedService->expects($this->once())
            ->method('purgeDeleted')
            ->with('jack', null);

        $this->folderService->expects($this->once())
            ->method('findAllForUser')
            ->will($this->returnValue([]));

        $this->feedService->expects($this->once())
            ->method('existsForUser')
            ->with('jack', $feed['url'])
            ->will($this->returnValue(false));

        $this->feedService->expects($this->once())
            ->method('create')
            ->will($this->returnValue(Feed::fromParams(['id' => 1])));

        $this->assertTrue($this->class->import('jack', 'data'));
    }
}
