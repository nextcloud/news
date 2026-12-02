<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\News\Event;

/**
 * Dispatched after a new item is stored, e.g. by a feed update.
 *
 * @since 30.0.0
 */
class ItemCreatedEvent extends AItemEvent
{
}
