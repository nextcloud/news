<?php
/**
 * Nextcloud - News
 *
 * This file is licensed under the Affero General Public License version 3 or
 * later. See the COPYING file.
 *
 * @author    Alessandro Cosentino <cosenal@gmail.com>
 * @author    Bernhard Posselt <dev@bernhard-posselt.com>
 * @copyright 2020 Sean Molenaar
 */

namespace OCA\News\Service;

use OCA\News\AppInfo\Application;
use OCA\News\Db\Feed;
use OCA\News\Db\ListType;
use OCA\News\Db\Item;
use OCA\News\Db\ItemMapperV2;
use OCA\News\Event\ItemCreatedEvent;
use OCA\News\Event\ItemUpdatedEvent;
use OCA\News\Scraper\Scraper;
use OCA\News\Service\Exceptions\ServiceConflictException;
use OCA\News\Service\Exceptions\ServiceNotFoundException;
use OCA\News\Service\Exceptions\ServiceValidationException;
use OCA\News\Utility\HtmlSanitizer;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Class ItemService
 *
 * @package OCA\News\Service
 */
class ItemServiceV2 extends Service
{

    /**
     * ItemService constructor.
     *
     * @param ItemMapperV2    $mapper
     * @param IAppConfig      $config
     * @param LoggerInterface $logger
     * @param Scraper         $scraper
     * @param HtmlSanitizer   $purifier
     * @param IEventDispatcher $dispatcher
     */
    public function __construct(
        ItemMapperV2 $mapper,
        LoggerInterface $logger,
        protected IAppConfig $config,
        protected Scraper $scraper,
        protected HtmlSanitizer $purifier,
        protected IEventDispatcher $dispatcher
    ) {
        parent::__construct($mapper, $logger);
    }

    /**
     * Finds all items of a user
     *
     * @param string $userId The ID/name of the user
     * @param array  $params Filter parameters
     *
     *
     * @return Item[]
     */
    public function findAllForUser(string $userId, array $params = []): array
    {
        return $this->mapper->findAllFromUser($userId, $params);
    }

    /**
     * Find all items
     *
     * @return Item[]
     */
    public function findAll(): array
    {
        return $this->mapper->findAll();
    }

    /**
     * Insert an item or update.
     */
    public function isOlderThanUnreadAge(Item $item, int $maxUnreadAge): bool
    {
        $pubDate = $item->getPubDate();
        if ($maxUnreadAge <= 0 || $pubDate === null || $pubDate <= 0) {
            return false;
        }

        return $pubDate < time() - ($maxUnreadAge * 86400);
    }

    public function markOldUnreadAsRead(int $feedId, int $maxUnreadAge): int
    {
        return $this->mapper->markOldUnreadAsRead($feedId, time() - ($maxUnreadAge * 86400));
    }

    /**
     * Insert an item or update.
     *
     * Dispatches ItemCreatedEvent for a new item and ItemUpdatedEvent when an
     * existing item's fingerprint changed, if the owner is known.
     *
     * @param Item        $item
     * @param int         $updateMode
     * @param int         $maxUnreadAge
     * @param string|null $userId Owner of the item's feed, for the dispatched events
     *
     * @return Entity|Item The updated/inserted item
     */
    public function insertOrUpdate(
        Item $item,
        int $updateMode,
        int $maxUnreadAge = 0,
        ?string $userId = null
    ): Entity {
        $diagnosis = $this->diagnoseItem($item, $updateMode, $maxUnreadAge);
        $this->logger->debug(
            'Feed item {action}: {title} (feed {feedId}, guid hash {guidHash}, '
                . 'published {pubDate}, unread {unread}, previous unread {previousUnread})',
            [
                'action' => $diagnosis['action'],
                'title' => $item->getTitle(),
                'feedId' => $diagnosis['feedId'],
                'guidHash' => $diagnosis['guidHash'],
                'pubDate' => $item->getPubDate(),
                'unread' => $diagnosis['unread'],
                'previousUnread' => $diagnosis['previousUnread'],
            ]
        );

        if ($userId !== null && $diagnosis['action'] !== 'unchanged' && $item->isUnread()
            && $this->isDuplicateInOtherFeed($item, $userId)
        ) {
            $item->setUnread(false);
        }

        if ($diagnosis['action'] !== 'inserted') {
            if ($diagnosis['action'] === 'unchanged') {
                $item->resetUpdatedFields();
            }

            if (isset($diagnosis['storedItem'])) {
                return $this->mapper->update($diagnosis['storedItem']);
            }

            /** @var Item $updated */
            $updated = $this->mapper->update($item);
            if ($diagnosis['action'] === 'updated' && $userId !== null) {
                $this->dispatcher->dispatchTyped(new ItemUpdatedEvent($updated, $userId));
            }
            return $updated;
        }

        /** @var Item $inserted */
        $inserted = $this->mapper->insert($item);
        if ($userId !== null) {
            $this->dispatcher->dispatchTyped(new ItemCreatedEvent($inserted, $userId));
        }
        return $inserted;
    }

    /**
     * Whether the user already got this article through another feed.
     *
     * The copy that was stored first stays untouched, so exactly one copy of
     * an article that is published in several feeds is presented as unread.
     */
    private function isDuplicateInOtherFeed(Item $item, string $userId): bool
    {
        if ($item->getGuidHash() === null) {
            return false;
        }

        return $this->mapper->existsInOtherFeed(
            $userId,
            $item->getFeedId(),
            $item->getGuidHash(),
            $item->getUrl(),
            $item->getId()
        );
    }

    /**
     * Compare a fetched item with the stored item and prepare it for an update.
     *
     * This method mutates the fetched item but never writes to the database.
     *
     * @return array{
     *     action: string,
     *     feedId: int,
     *     guidHash: string,
     *     previousUnread: bool|null,
     *     fetchedUnread: bool,
     *     unread: bool,
     *     fingerprintChanged: bool,
     *     storedFingerprint: string|null,
     *     fetchedFingerprint: string|null,
     *     changedFields: string[],
     *     storedItem?: Item
     * }
     */
    public function diagnoseItem(Item $item, int $updateMode, int $maxUnreadAge = 0): array
    {
        $feedId = $item->getFeedId();
        $guidHash = $item->getGuidHash();

        try {
            /** @var Item $storedItem */
            $storedItem = $this->findByGuidHash($feedId, $guidHash);
        } catch (DoesNotExistException) {
            $fetchedUnread = $item->isUnread();
            if ($maxUnreadAge > 0 && $this->isOlderThanUnreadAge($item, $maxUnreadAge)) {
                $item->setUnread(false);
            }
            // The feed service sanitizes bodies after the fetcher first builds
            // them. Recompute here so the stored fingerprint matches the
            // persisted representation.
            $item->generateSearchIndex();
            return [
                'action' => 'inserted',
                'feedId' => $feedId,
                'guidHash' => $guidHash,
                'previousUnread' => null,
                'fetchedUnread' => $fetchedUnread,
                'unread' => $item->isUnread(),
                'fingerprintChanged' => true,
                'storedFingerprint' => null,
                'fetchedFingerprint' => $item->getFingerprint(),
                'changedFields' => [],
            ];
        }

        $previousUnread = $storedItem->isUnread();
        $fetchedUnread = $item->isUnread();
        if ($updateMode === FEED::UPDATE_MODE_SILENT) {
            $item->setUnread($previousUnread);
        }
        if ($maxUnreadAge > 0 && !$storedItem->isStarred() && !$storedItem->isFiltered()
            && $this->isOlderThanUnreadAge($item, $maxUnreadAge)
        ) {
            $item->setUnread(false);
        }

        $item->setStarred($storedItem->isStarred())
             ->setId($storedItem->getId());
        if ($item->isMetadataOnly()) {
            $item->setBody($storedItem->getBody());
        }
        $item->generateSearchIndex();
        $storedFingerprint = $storedItem->getFingerprint();
        $fetchedFingerprint = $item->getFingerprint();
        $fingerprintChanged = $storedFingerprint !== $fetchedFingerprint;
        $unread = $item->isUnread();
        if (!$fingerprintChanged) {
            $unread = $previousUnread;
            if ($maxUnreadAge > 0 && !$storedItem->isStarred() && !$storedItem->isFiltered()
                && $this->isOlderThanUnreadAge($storedItem, $maxUnreadAge)
            ) {
                $unread = false;
            }
            if ($storedItem->getAuthor() !== $item->getAuthor()) {
                $storedItem->setAuthor($item->getAuthor());
                $storedItem->generateSearchIndex();
                return [
                    'action' => 'unchanged',
                    'feedId' => $feedId,
                    'guidHash' => $guidHash,
                    'previousUnread' => $previousUnread,
                    'fetchedUnread' => $fetchedUnread,
                    'unread' => $unread,
                    'fingerprintChanged' => false,
                    'storedFingerprint' => $storedFingerprint,
                    'fetchedFingerprint' => $fetchedFingerprint,
                    'changedFields' => ['author'],
                    'storedItem' => $storedItem,
                ];
            }
        }
        $changedFields = [];
        if ($fingerprintChanged) {
            $fields = [
                'title' => [$storedItem->getTitle(), $item->getTitle()],
                'url' => [$storedItem->getUrl(), $item->getUrl()],
                'body' => [$storedItem->getBody(), $item->getBody()],
                'enclosure' => [$storedItem->getEnclosureLink(), $item->getEnclosureLink()],
            ];
            foreach ($fields as $field => [$storedValue, $fetchedValue]) {
                if ($storedValue !== $fetchedValue) {
                    $changedFields[] = $field;
                }
            }
            if ($storedFingerprint === null) {
                $changedFields[] = 'stored-fingerprint-missing';
            } elseif ($changedFields === []) {
                $changedFields[] = 'stored-fingerprint-stale';
            }
        }

        return [
            'action' => $fingerprintChanged ? 'updated' : 'unchanged',
            'feedId' => $feedId,
            'guidHash' => $guidHash,
            'previousUnread' => $previousUnread,
            'fetchedUnread' => $fetchedUnread,
            'unread' => $unread,
            'fingerprintChanged' => $fingerprintChanged,
            'storedFingerprint' => $storedFingerprint,
            'fetchedFingerprint' => $fetchedFingerprint,
            'changedFields' => $changedFields,
        ];
    }

    /**
     * Return all starred items
     *
     * @param string $userId
     *
     * @return Item[]
     */
    public function starred(string $userId): array
    {
        return $this->findAllForUser($userId, ['starred' => 1]);
    }

    /**
     * Mark an item as read
     *
     * @param string $userId Item owner
     * @param int    $id     Item ID
     * @param bool   $read
     *
     * @return Item
     * @throws ServiceNotFoundException
     * @throws ServiceConflictException
     */
    public function read(string $userId, int $id, bool $read): Entity
    {
        /** @var Item $item */
        $item = $this->find($userId, $id);

        $item->setUnread(!$read);

        return $this->mapper->update($item);
    }

    /**
     * @param int|null  $threshold
     * @param bool|null $purgeUnread
     *
     * @return int|null Amount of deleted items or null if not applicable
     */
    public function purgeOverThreshold(?int $threshold = null, ?bool $purgeUnread = null): ?int
    {
        $threshold = $threshold ?? $this->config->getValueInt(
            Application::NAME,
            'autoPurgeCount',
            Application::DEFAULT_SETTINGS['autoPurgeCount']
        );

        $purgeUnread = $purgeUnread ?? $this->config->getValueBool(
            Application::NAME,
            'purgeUnread',
            Application::DEFAULT_SETTINGS['purgeUnread']
        );

        if ($threshold <= 0) {
            return null;
        }

        return $this->mapper->deleteOverThreshold($threshold, $purgeUnread);
    }
    /**
     * Mark an item as starred
     *
     * @param string $userId Item owner
     * @param int    $id     Item ID
     * @param bool   $starred
     *
     * @return Item
     * @throws ServiceNotFoundException|ServiceConflictException
     */
    public function star(string $userId, int $id, bool $starred): Entity
    {
        /** @var Item $item */
        $item = $this->find($userId, $id);

        $item->setStarred($starred);

        return $this->mapper->update($item);
    }

    /**
     * Mark an item as starred by GUID hash
     *
     * @param string $userId Item owner
     * @param int    $feedId Item ID
     * @param string $guidHash
     * @param bool   $starred
     *
     * @return Item
     * @throws ServiceConflictException
     * @throws ServiceNotFoundException
     */
    public function starByGuid(string $userId, int $feedId, string $guidHash, bool $starred): Entity
    {
        try {
            $item = $this->mapper->findForUserByGuidHash($userId, $feedId, $guidHash);
        } catch (DoesNotExistException $ex) {
            throw ServiceNotFoundException::from($ex);
        } catch (MultipleObjectsReturnedException $ex) {
            throw ServiceConflictException::from($ex);
        }

        $item->setStarred($starred);

        return $this->mapper->update($item);
    }

    /**
     * Mark all items as read
     *
     * @param string $userId Item owner
     * @param int    $maxItemId
     *
     * @return int
     */
    public function readAll(string $userId, int $maxItemId): int
    {
        return $this->mapper->readAll($userId, $maxItemId);
    }

    /**
     * @param string $userId
     *
     * @return Item
     */
    public function newest(string $userId): Entity
    {
        try {
            return $this->mapper->newest($userId);
        } catch (DoesNotExistException $e) {
            throw ServiceNotFoundException::from($e);
        } catch (MultipleObjectsReturnedException $e) {
            throw ServiceConflictException::from($e);
        }
    }

    /**
     * @param int    $feedId
     * @param string $guidHash
     *
     * @return Item
     *
     * @throws DoesNotExistException
     * @throws MultipleObjectsReturnedException
     */
    public function findByGuidHash(int $feedId, string $guidHash): Entity
    {
        return $this->mapper->findByGuidHash($feedId, $guidHash);
    }

    /**
     * Convenience method to find all items in a feed.
     *
     * @param string $userId
     * @param int    $feedId
     *
     * @return array
     */
    public function findAllInFeed(string $userId, int $feedId): array
    {
        return $this->findAllInFeedAfter($userId, $feedId, PHP_INT_MIN, false);
    }

    /**
     * Returns all new items in a feed
     * @param string  $userId       the name of the user
     * @param int     $feedId       the id of the feed
     * @param int     $updatedSince a timestamp with the minimal modification date
     * @param boolean $hideRead     if unread items should also be returned
     *
     * @return array of items
     */
    public function findAllInFeedAfter(string $userId, int $feedId, int $updatedSince, bool $hideRead): array
    {
        return $this->mapper->findAllInFeedAfter($userId, $feedId, $updatedSince, $hideRead);
    }

    /**
     * Returns all new items in a folder
     * @param string   $userId       the name of the user
     * @param int|null $folderId     the id of the folder
     * @param int      $updatedSince a timestamp with the minimal modification date
     * @param boolean  $hideRead     if unread items should also be returned
     *
     * @return array of items
     */
    public function findAllInFolderAfter(string $userId, ?int $folderId, int $updatedSince, bool $hideRead): array
    {
        return $this->mapper->findAllInFolderAfter($userId, $folderId, $updatedSince, $hideRead);
    }

    /**
     * Returns all new items of a type
     *
     * @param string $userId       the name of the user
     * @param int    $feedType     the type of feed items to fetch. (starred || unread)
     * @param int    $updatedSince a timestamp with the minimal modification date
     *
     * @return array of items
     *
     * @throws ServiceValidationException
     */
    public function findAllAfter(string $userId, int $feedType, int $updatedSince): array
    {
        if (!in_array($feedType, [ListType::STARRED, ListType::UNREAD, ListType::ALL_ITEMS], true)) {
            throw new ServiceValidationException('Trying to find in unknown type');
        }

        return $this->mapper->findAllAfter($userId, $feedType, $updatedSince);
    }


    /**
     * Returns all items
     *
     * @param int $feedId            the id of the feed
     * @param int      $limit        how many items should be returned
     * @param int      $offset       the offset
     * @param boolean  $hideRead      if unread items should also be returned
     * @param boolean  $oldestFirst  if it should be ordered by oldest first
     * @param string   $userId       the name of the user
     * @param string[] $search       an array of keywords that the result should
     *                               contain in either the author, title, link
     *                               or body
     *
     * @return array of items
     */
    public function findAllInFeedWithFilters(
        string $userId,
        int $feedId,
        int $limit,
        int $offset,
        bool $hideRead,
        bool $oldestFirst,
        array $search = []
    ): array {
        return $this->mapper->findAllFeed($userId, $feedId, $limit, $offset, $hideRead, $oldestFirst, $search);
    }
    /**
     * Returns all items
     *
     * @param int|null $folderId     the id of the folder
     * @param int      $limit        how many items should be returned
     * @param int      $offset       the offset
     * @param boolean  $hideRead      if unread items should also be returned
     * @param boolean  $oldestFirst  if it should be ordered by oldest first
     * @param string   $userId       the name of the user
     * @param string[] $search       an array of keywords that the result should
     *                               contain in either the author, title, link
     *                               or body
     *
     * @return array of items
     */
    public function findAllInFolderWithFilters(
        string $userId,
        ?int $folderId,
        int $limit,
        int $offset,
        bool $hideRead,
        bool $oldestFirst,
        array $search = []
    ): array {
        return $this->mapper->findAllFolder($userId, $folderId, $limit, $offset, $hideRead, $oldestFirst, $search);
    }
    /**
     * Returns all items
     *
     * @param int      $type         the type of the feed
     * @param int      $limit        how many items should be returned
     * @param int      $offset       the offset
     * @param boolean  $oldestFirst  if it should be ordered by oldest first
     * @param string   $userId       the name of the user
     * @param string[] $search       an array of keywords that the result should
     *                               contain in either the author, title, link
     *                               or body
     *
     * @return array of items
     */
    public function findAllWithFilters(
        string $userId,
        int $type,
        int $limit,
        int $offset,
        bool $oldestFirst,
        array $search = [],
        int $id = 0
    ): array {
        return $this->mapper->findAllItems($id, $userId, $type, $limit, $offset, $oldestFirst, $search);
    }

    /**
     * Update item body with fetched content from item link
     *
     * @param string $userId
     * @param int $id
     *
     * @return Entity|null
     */
    public function fetchFulltext(string $userId, int $id): Entity | null
    {
        /*
         * limit execution time when fetching single item on demand
         * to prevent a blocked request from running indefinitely
         */
        set_time_limit(6);

        $body = null;
        $item = $this->find($userId, $id);

        $itemLink = $item->getUrl();
        if ($itemLink !== null && $this->scraper->scrape($itemLink)) {
            $body = $this->scraper->getContent();
        }

        if (is_null($body) || $body == '') {
            return null;
        }
        return $this->updateBody($item, $userId, $body);
    }

    /**
     * Update item body with given content
     *
     * @param string $userId
     * @param int $id
     * @param string $body
     *
     * @return Entity
     */
    public function updateBodyText(string $userId, int $id, string $body): Entity
    {
        return $this->updateBody($this->find($userId, $id), $userId, $body);
    }

    /**
     * Store a new body, refresh the derived hashes and dispatch ItemUpdatedEvent.
     */
    private function updateBody(Item $item, string $userId, string $body): Entity
    {
        $item->setBody($this->purifier->purify($body));
        $item->generateSearchIndex(); // refresh fingerprint/contentHash for the new body

        /** @var Item $updated */
        $updated = $this->mapper->update($item);
        $this->dispatcher->dispatchTyped(new ItemUpdatedEvent($updated, $userId));
        return $updated;
    }
}
