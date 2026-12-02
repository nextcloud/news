<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\News\Event;

use OCA\News\Db\Item;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IWebhookCompatibleEvent;

/**
 * Base class for item lifecycle events.
 *
 * Items are mostly written by the feed updater, which runs in a background job
 * with no user session, so the owner is carried on the event instead of being
 * read from the session.
 *
 * @since 30.0.0
 */
abstract class AItemEvent extends Event implements IWebhookCompatibleEvent
{
    public function __construct(
        private Item $item,
        private string $userId,
    ) {
        parent::__construct();
    }

    public function getItem(): Item
    {
        return $this->item;
    }

    public function getUserId(): string
    {
        return $this->userId;
    }

    /**
     * The item body (and other free-text fields) is left out on purpose: the
     * payload is stored as a background job argument, which Nextcloud caps at
     * 32000 characters, and article bodies can exceed that. Consumers fetch the
     * full item from the API by id.
     */
    #[\Override]
    public function getWebhookSerializable(): array
    {
        $item = $this->item;
        return [
            'userId' => $this->userId,
            'item' => [
                'id' => $item->getId(),
                'feedId' => $item->getFeedId(),
                'guidHash' => $item->getGuidHash(),
                'url' => $item->getUrl(),
                'title' => $item->getTitle(),
                'pubDate' => $item->getPubDate(),
                'lastModified' => $item->getLastModified(),
                'fingerprint' => $item->getFingerprint(),
                'contentHash' => $item->getContentHash(),
                'unread' => $item->isUnread(),
                'starred' => $item->isStarred(),
            ],
        ];
    }
}
