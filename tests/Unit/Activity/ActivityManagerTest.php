<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\News\Tests\Unit\Activity;

use OCA\News\Activity\ActivityManager;
use OCA\News\Activity\Provider;
use OCA\News\Db\Feed;
use OCA\News\Db\Folder;
use OCA\News\Db\FolderMapperV2;
use OCP\Activity\IEvent;
use OCP\Activity\IManager;
use OCP\AppFramework\Db\DoesNotExistException;
use PHPUnit\Framework\TestCase;

class ActivityManagerTest extends TestCase
{
    private IManager $activityManager;
    private FolderMapperV2 $folderMapper;
    private ActivityManager $manager;
    private IEvent $event;

    protected function setUp(): void
    {
        $this->activityManager = $this->createMock(IManager::class);
        $this->folderMapper = $this->createMock(FolderMapperV2::class);
        $this->event = $this->createMock(IEvent::class);
        $this->activityManager->method('generateEvent')->willReturn($this->event);
        $this->manager = new ActivityManager($this->activityManager, $this->folderMapper);
    }

    public function testFeedAddedUsesTitleAndPublishes(): void
    {
        $feed = Feed::fromParams(['id' => 42, 'title' => 'Example Feed', 'url' => 'https://example.test/feed']);

        $this->expectCommonEventSetup();
        $this->event->expects($this->once())
            ->method('setSubject')
            ->with(Provider::FEED_ADDED, ['feedName' => 'Example Feed'])
            ->willReturnSelf();
        $this->activityManager->expects($this->once())
            ->method('publish')
            ->with($this->event);

        $this->manager->feedAdded('alice', $feed);
    }

    public function testFeedDeletedFallsBackToUrl(): void
    {
        $feed = new Feed();
        $feed->setId(42);
        $feed->setUrl('https://example.test/feed');

        $this->expectCommonEventSetup();
        $this->event->expects($this->once())
            ->method('setSubject')
            ->with(Provider::FEED_DELETED, ['feedName' => 'https://example.test/feed'])
            ->willReturnSelf();
        $this->activityManager->expects($this->once())
            ->method('publish')
            ->with($this->event);

        $this->manager->feedDeleted('alice', $feed);
    }

    public function testFeedMovedIncludesFolderNames(): void
    {
        $feed = Feed::fromParams(['id' => 42, 'title' => 'Example Feed', 'url' => 'https://example.test/feed']);
        $from = Folder::fromParams(['id' => 12, 'name' => 'Technology']);
        $to = Folder::fromParams(['id' => 34, 'name' => 'News']);

        $this->folderMapper->expects($this->exactly(2))
            ->method('findFromUser')
            ->willReturnMap([
                ['alice', 12, $from],
                ['alice', 34, $to],
            ]);
        $this->expectCommonEventSetup();
        $this->event->expects($this->once())
            ->method('setSubject')
            ->with(Provider::FEED_MOVED, [
                'feedName' => 'Example Feed',
                'fromFolder' => 12,
                'fromFolderName' => 'Technology',
                'toFolder' => 34,
                'toFolderName' => 'News',
            ])
            ->willReturnSelf();
        $this->activityManager->expects($this->once())
            ->method('publish')
            ->with($this->event);

        $this->manager->feedMoved('alice', $feed, 12, 34);
    }

    public function testFeedMovedHandlesMissingFoldersAndRoot(): void
    {
        $feed = Feed::fromParams(['id' => 42, 'title' => 'Example Feed', 'url' => 'https://example.test/feed']);
        $this->folderMapper->expects($this->once())
            ->method('findFromUser')
            ->with('alice', 12)
            ->willThrowException(new DoesNotExistException('missing'));
        $this->expectCommonEventSetup();
        $this->event->expects($this->once())
            ->method('setSubject')
            ->with(Provider::FEED_MOVED, [
                'feedName' => 'Example Feed',
                'fromFolder' => 12,
                'fromFolderName' => null,
                'toFolder' => null,
                'toFolderName' => null,
            ])
            ->willReturnSelf();

        $this->manager->feedMoved('alice', $feed, 12, null);
    }

    private function expectCommonEventSetup(): void
    {
        $this->event->expects($this->once())
            ->method('setApp')
            ->with('news')
            ->willReturnSelf();
        $this->event->expects($this->once())
            ->method('setType')
            ->with('news')
            ->willReturnSelf();
        $this->event->expects($this->once())
            ->method('setAffectedUser')
            ->with('alice')
            ->willReturnSelf();
        $this->event->expects($this->once())
            ->method('setAuthor')
            ->with('alice')
            ->willReturnSelf();
        $this->event->expects($this->once())
            ->method('setObject')
            ->with('news_feed', 42, $this->anything())
            ->willReturnSelf();
    }
}
