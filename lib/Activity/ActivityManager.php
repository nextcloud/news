<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\News\Activity;

use OCA\News\Db\Feed;
use OCA\News\Db\Folder;
use OCA\News\Db\FolderMapperV2;
use OCP\Activity\IManager;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;

class ActivityManager
{
    public function __construct(
        private IManager $activityManager,
        private FolderMapperV2 $folderMapper,
    ) {
    }

    public function feedAdded(string $userId, Feed $feed): void
    {
        $this->publishFeedEvent(
            $userId,
            Provider::FEED_ADDED,
            $feed,
            ['feedName' => $feed->getTitle() ?? $feed->getUrl()]
        );
    }

    public function feedDeleted(string $userId, Feed $feed): void
    {
        $this->publishFeedEvent(
            $userId,
            Provider::FEED_DELETED,
            $feed,
            ['feedName' => $feed->getTitle() ?? $feed->getUrl()]
        );
    }

    public function feedMoved(
        string $userId,
        Feed $feed,
        ?int $fromFolderId,
        ?int $toFolderId
    ): void {
        $this->publishFeedEvent(
            $userId,
            Provider::FEED_MOVED,
            $feed,
            [
                'feedName' => $feed->getTitle() ?? $feed->getUrl(),
                'fromFolder' => $fromFolderId,
                'fromFolderName' => $this->getFolderName($userId, $fromFolderId),
                'toFolder' => $toFolderId,
                'toFolderName' => $this->getFolderName($userId, $toFolderId),
            ]
        );
    }

    private function publishFeedEvent(
        string $userId,
        string $subject,
        Feed $feed,
        array $subjectParameters
    ): void {
        $event = $this->activityManager->generateEvent();
        $event->setApp('news')
            ->setType('news')
            ->setAffectedUser($userId)
            ->setAuthor($userId)
            ->setObject('news_feed', (int) $feed->getId(), $feed->getTitle() ?? $feed->getUrl())
            ->setSubject($subject, $subjectParameters);

        $this->activityManager->publish($event);
    }

    private function getFolderName(string $userId, ?int $folderId): ?string
    {
        if ($folderId === null) {
            return null;
        }

        try {
            /** @var Folder $folder */
            $folder = $this->folderMapper->findFromUser($userId, $folderId);
            return $folder->getName();
        } catch (DoesNotExistException | MultipleObjectsReturnedException) {
            return null;
        }
    }
}
