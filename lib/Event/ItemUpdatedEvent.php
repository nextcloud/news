<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\News\Event;

/**
 * Dispatched after an existing item's content changed: a feed update fetched a
 * new version of it, or its body was replaced (full-text fetch).
 *
 * Not dispatched for read/unread or star/unstar changes.
 *
 * @since 30.0.0
 */
class ItemUpdatedEvent extends AItemEvent
{
}
