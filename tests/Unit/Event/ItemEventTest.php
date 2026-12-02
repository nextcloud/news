<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\News\Tests\Unit\Event;

use OCA\News\Db\Item;
use OCA\News\Event\ItemCreatedEvent;
use OCA\News\Event\ItemUpdatedEvent;
use OCP\EventDispatcher\IWebhookCompatibleEvent;
use PHPUnit\Framework\TestCase;

class ItemEventTest extends TestCase
{
    public function testWebhookPayloadCarriesOwnerAndMetadataButNoBody(): void
    {
        $item = Item::fromParams([
            'id' => 42,
            'feedId' => 3,
            'guidHash' => 'hash',
            'url' => 'https://example.com/a',
            'title' => 'Title',
            'body' => str_repeat('x', 40000),
            'unread' => true,
            'starred' => false,
        ]);
        $item->generateSearchIndex();

        foreach ([new ItemCreatedEvent($item, 'jack'), new ItemUpdatedEvent($item, 'jack')] as $event) {
            $this->assertInstanceOf(IWebhookCompatibleEvent::class, $event);
            $payload = $event->getWebhookSerializable();

            $this->assertSame('jack', $payload['userId']);
            $this->assertSame(42, $payload['item']['id']);
            $this->assertSame(3, $payload['item']['feedId']);
            $this->assertSame($item->getFingerprint(), $payload['item']['fingerprint']);
            $this->assertArrayNotHasKey('body', $payload['item']);
            // Must fit a background job argument (32000 chars) even for a huge body.
            $this->assertLessThan(32000, strlen(json_encode($payload)));
        }
    }
}
