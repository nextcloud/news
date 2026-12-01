<?php
declare(strict_types=1);

namespace OCA\News\Tests\Unit\Command;

use OCA\News\Command\Debug\FeedDiagnose;
use OCA\News\Db\Feed;
use OCA\News\Service\FeedServiceV2;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

class FeedDiagnoseTest extends TestCase
{
    public function testOutputsJsonWithoutUpdating(): void
    {
        $feed = new Feed();
        $feed->setId(7);
        $service = $this->createMock(FeedServiceV2::class);
        $service->expects($this->once())
            ->method('find')
            ->with('alice', 7)
            ->willReturn($feed);
        $service->expects($this->once())
            ->method('diagnose')
            ->with($feed, true)
            ->willReturn([
                'feedId' => 7,
                'url' => 'https://example.test/feed.xml',
                'status' => 'modified',
                'storedHttpLastModified' => 'Mon, 01 Dec 2026 10:00:00 GMT',
                'fetchedHttpLastModified' => 'Mon, 01 Dec 2026 10:30:00 GMT',
                'counts' => [
                    'inserted' => 1,
                    'updated' => 0,
                    'unchanged' => 0,
                    'filtered' => 0,
                ],
                'items' => [[
                    'title' => 'Old article',
                    'guid' => 'article-1',
                    'guidHash' => 'hash',
                    'url' => 'https://example.test/article-1',
                    'pubDate' => 1234,
                    'lastModified' => 1234,
                    'action' => 'inserted',
                    'previousUnread' => null,
                    'unread' => true,
                    'filtered' => false,
                    'fingerprintChanged' => true,
                    'storedFingerprint' => 'old-fingerprint',
                    'fetchedFingerprint' => 'new-fingerprint',
                    'changedFields' => [],
                ]],
            ]);

        $tester = new CommandTester(new FeedDiagnose($service));
        $exitCode = $tester->execute([
            'user-id' => 'alice',
            'feed-id' => '7',
            '--force' => true,
            '--json' => true,
        ]);

        $this->assertSame(0, $exitCode);
        $output = json_decode($tester->getDisplay(), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame('modified', $output['status']);
        $this->assertSame(1, $output['counts']['inserted']);
        $this->assertSame(0, $output['truncatedItems']);
    }

    public function testRejectsInvalidFeedId(): void
    {
        $service = $this->createMock(FeedServiceV2::class);
        $service->expects($this->never())->method('find');

        $tester = new CommandTester(new FeedDiagnose($service));
        $exitCode = $tester->execute([
            'user-id' => 'alice',
            'feed-id' => 'invalid',
        ]);

        $this->assertSame(2, $exitCode);
        $this->assertStringContainsString('positive integer', $tester->getDisplay());
    }
}
