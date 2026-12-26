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

namespace OCA\News\Service;

use DateTime;
use OCA\News\Vendor\FeedIo\Explorer;
use OCA\News\Vendor\FeedIo\Reader\ReadErrorException;
use OCA\News\Vendor\FeedIo\Reader\NoAccurateParserException;

use OCA\News\Constants;
use OCA\News\Db\FeedMapperV2;
use OCA\News\Fetcher\FeedFetcher;
use OCA\News\AppInfo\Application;
use OCA\News\Service\FilterService;
use OCA\News\Service\Exceptions\ServiceConflictException;
use OCA\News\Service\Exceptions\ServiceNotFoundException;
use OCA\News\Service\Exceptions\ServiceValidationException;
use OCA\News\Utility\HtmlSanitizer;
use OCA\News\Utility\AppData;
use OCP\AppFramework\Db\Entity;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use OCA\News\Activity\ActivityManager;

use OCA\News\Db\Feed;
use OCA\News\Db\Item;
use Psr\Log\LoggerInterface;

/**
 * Class FeedService
 *
 * @package OCA\News\Service
 */
class FeedServiceV2 extends Service
{
    /**
     * Class to fetch feeds.
     *
     * @var FeedFetcher
     */
    protected $feedFetcher;
    /**
     * Items service.
     *
     * @var ItemServiceV2
     */
    protected $itemService;
    /**
     * HTML Sanitizer
     *
     * @var HtmlSanitizer
     */
    protected $purifier;
    /**
     * Feed Explorer
     *
     * @var Explorer
     */
    protected $explorer;
    /**
     * @var IAppConfig
     */
    protected $config;
    /**
     * @var AppData
     */
    protected $appData;
    /**
     * @var FilterService
     */
    protected $filterService;
    /**
     * @var ActivityManager
     */
    protected $activityManager;

    /**
     * FeedService constructor.
     *
     * @param FeedMapperV2    $mapper      DB layer for feeds
     * @param FeedFetcher     $feedFetcher FeedIO interface
     * @param ItemServiceV2   $itemService Service to manage items
     * @param Explorer        $explorer    Feed Explorer
     * @param HtmlSanitizer   $purifier    HTML Sanitizer
     * @param LoggerInterface $logger      Logger
     * @param IAppConfig      $config      App config
     */
    public function __construct(
        FeedMapperV2 $mapper,
        FeedFetcher $feedFetcher,
        ItemServiceV2 $itemService,
        Explorer $explorer,
        HtmlSanitizer $purifier,
        LoggerInterface $logger,
        IAppConfig $config,
        AppData $appData,
        FilterService $filterService,
        ActivityManager $activityManager,
    ) {
        parent::__construct($mapper, $logger);

        $this->feedFetcher = $feedFetcher;
        $this->itemService = $itemService;
        $this->explorer    = $explorer;
        $this->purifier    = $purifier;
        $this->config      = $config;
        $this->appData     = $appData;
        $this->filterService  = $filterService;
        $this->activityManager = $activityManager;
    }

    /**
     * Finds all feeds of a user
     *
     * @param string $userId the name/ID of the user
     * @param array  $params Filter parameters
     *
     * @return Feed[]
     */
    public function findAllForUser(string $userId, array $params = []): array
    {
        return $this->mapper->findAllFromUser($userId, $params);
    }

    /**
     * @param int|null $id
     *
     * @return Feed[]
     */
    public function findAllFromFolder(?int $id): array
    {
        return $this->mapper->findAllFromFolder($id);
    }

    /**
     * Finds all feeds of a user and all items in it
     *
     * @param string $userId the name of the user
     *
     * @return Feed[]
     */
    public function findAllForUserRecursive(string $userId): array
    {
        /** @var Feed[] $feeds */
        $feeds = $this->mapper->findAllFromUser($userId);

        foreach ($feeds as &$feed) {
            $items = $this->itemService->findAllInFeed($userId, $feed->getId());
            $feed->items = $items;
        }
        return $feeds;
    }

    /**
     * Finds all feeds
     *
     * @return Feed[]
     */
    public function findAll(): array
    {
        return $this->mapper->findAll();
    }

    /**
     * Check if a feed exists for a user
     *
     * @param string $userID the name of the user
     * @param string $url    the feed URL
     *
     * @return bool
     */
    public function existsForUser(string $userID, string $url): bool
    {
        return $this->findByURL($userID, $url) !== null;
    }

    /**
     * Check if a feed exists for a user
     *
     * @param string $userID the name of the user
     * @param string $url    the feed URL
     *
     * @return Entity|Feed|null
     */
    public function findByURL(string $userID, string $url): ?Entity
    {
        try {
            return $this->mapper->findByURL($userID, $url);
        } catch (DoesNotExistException $e) {
            return null;
        }
    }


    /**
     * Creates a new feed
     *
     * @param string      $userId           Feed owner
     * @param string      $feedUrl          Feed URL
     * @param int|null    $folderId         Target folder, defaults to root
     * @param bool        $full_text        Scrape the feed for full text
     * @param string|null $title            The feed title
     * @param string|null $user             Basic auth username, if set
     * @param string|null $password         Basic auth password if username is set
     * @param string|null $httpLastModified timestamp send when fetching the feed
     *
     * @return Feed|Entity
     *
     * @throws ServiceConflictException The feed already exists and is not marked as deleted
     * @throws ServiceNotFoundException The url points to an invalid feed
     */
    public function create(
        string $userId,
        string $feedUrl,
        ?int $folderId = null,
        bool $full_text = false,
        ?string $title = null,
        ?string $user = null,
        ?string $password = null,
        bool $full_discover = true,
        ?string $httpLastModified = null
    ): Entity {
        if ($this->feedFetcher->hasLastModifiedHeader($feedUrl)) {
            $httpLastModified ??= (new DateTime("-1 year"))->format(DateTime::RSS);
        }
        try {
            /**
             * @var Feed   $feed
             * @var Item[] $items
             */
            list($feed, $items) = $this->feedFetcher->fetch(
                $feedUrl,
                $full_text,
                $user,
                $password,
                $httpLastModified,
                null
            );
        } catch (ReadErrorException $ex) {
            $this->logger->debug($ex->getMessage());
            if ($full_discover === false) {
                throw new ServiceNotFoundException($ex->getMessage());
            }
            $this->logger->warning("No valid feed found at URL, attempting auto discovery");
            try {
                $feeds = $this->explorer->discover($feedUrl);
            } catch (\Exception $e) {
                throw new ServiceNotFoundException($e->getMessage());
            }
            if ($feeds !== []) {
                $feedUrl = array_shift($feeds);
            }
            try {
                list($feed, $items) = $this->feedFetcher->fetch(
                    $feedUrl,
                    $full_text,
                    $user,
                    $password,
                    $httpLastModified,
                    null,
                );
            } catch (ReadErrorException $ex) {
                throw new ServiceNotFoundException($ex->getMessage());
            }
        }

        if ($feed === null) {
            throw new ServiceNotFoundException('Failed to fetch feed');
        }

        // A feed only marked as deleted must not block re-adding it (#2957)
        $this->mapper->purgeDeletedByUrl($userId, $feedUrl);
        if ($this->existsForUser($userId, $feedUrl)) {
            throw new ServiceConflictException('Feed with this URL exists');
        }

        $feed->setFolderId($folderId)
            ->setUserId($userId)
            ->setHttpLastModified(null)
            ->setNextUpdateTime(null)
            ->setArticlesPerUpdate(count($items));

        if ($title !== null) {
            $feed->setTitle($title);
        }

        if ($feed->getTitle() === null) {
            $feed->setTitle(parse_url($feedUrl)['host']);
        }

        if ($user !== null) {
            $feed->setBasicAuthUser($user)
                ->setBasicAuthPassword($password);
        }

        $feed = $this->mapper->insert($feed);
        $this->activityManager->feedAdded($userId, $feed);
        return $feed;
    }

    /**
     * Delete a feed and publish a News activity after the mutation succeeds.
     */
    public function delete(string $userId, int $id): Entity
    {
        /** @var Feed $feed */
        $feed = $this->find($userId, $id);
        $deletedFeed = $this->mapper->delete($feed);
        $this->activityManager->feedDeleted($userId, $feed);

        return $deletedFeed;
    }

    /**
     * Update a feed and publish activities for folder moves or deletion.
     */
    public function update(string $userId, Entity $entity): Entity
    {
        /** @var Feed $oldFeed */
        $oldFeed = $this->find($userId, $entity->getId());
        $updatedFields = $entity->getUpdatedFields();
        $fromFolderId = $oldFeed->getFolderId();
        /** @var Feed $updatedFeed */
        $updatedFeed = $this->mapper->update($entity);

        if (isset($updatedFields['folderId'])) {
            $this->activityManager->feedMoved(
                $userId,
                $updatedFeed,
                $fromFolderId,
                $updatedFeed->getFolderId()
            );
        }

        if (isset($updatedFields['deletedAt']) && $updatedFeed->isMarkedDeleted()) {
            $this->activityManager->feedDeleted($userId, $updatedFeed);
        }

        return $updatedFeed;
    }


    /**
     * Update a feed
     *
     * @param Feed|Entity $feed Feed item
     *
     * @return Feed|Entity Database feed entity
     */
    public function fetch(Entity $feed): Entity
    {
        if ($feed->getPreventUpdate() === true) {
            return $feed;
        }

        // Check if the nextUpdateTime check should be used
        $useNextUpdateTime = $this->config->getValueBool(
            Application::NAME,
            'useNextUpdateTime',
            Application::DEFAULT_SETTINGS['useNextUpdateTime']
        );

        if ($useNextUpdateTime) {
            $nextUpdateTime = $feed->getNextUpdateTime();
            $currentTime = time();
            $tolerance = 10 * 60; // 10 minutes tolerance

            if ($nextUpdateTime !== null && ($currentTime + $tolerance) < $nextUpdateTime) {
                $this->logger->info('Update for {feedURL} skipped. Next update time not reached.', [
                    'feedUrl' => $feed->getUrl(),
                    'nextUpdateTime' => $nextUpdateTime,
                    'currentTime' => $currentTime,
                ]);
                return $feed;
            }
        }

        // for backwards compatibility it can be that the location is not set
        // yet, if so use the url
        $location = $feed->getLocation() ?? $feed->getUrl();

        $guidHashList = null;
        if ($feed->getFullTextEnabled()) {
            $guidHashList = $this->mapper->findItemGuidHashesByFeedId($feed->getId());
        }

        try {
            /**
             * @var Feed   $feed
             * @var Item[] $items
             */
            list($fetchedFeed, $items) = $this->feedFetcher->fetch(
                $location,
                $feed->getFullTextEnabled(),
                $feed->getBasicAuthUser(),
                $feed->getBasicAuthPassword(),
                $feed->getHttpLastModified(),
                $guidHashList
            );
        } catch (ReadErrorException | NoAccurateParserException $ex) {
            $feed->setUpdateErrorCount($feed->getUpdateErrorCount() + 1);
            $feed->setLastUpdateError($ex->getMessage());

            $this->logger->warning(
                'Error while parsing feed: {url} {error}',
                [
                'url'   => $location,
                'error' => $ex
                ]
            );
            return $this->mapper->update($feed);
        }

        // A 304 still represents a successful refresh. Run maintenance and
        // clear stale errors even though the publisher sent no items.
        if (!$fetchedFeed) {
            $feed->setUpdateErrorCount(0);
            $feed->setLastUpdateError(null);

            $unreadCount = null;
            $maxUnreadAge = $feed->getMaxUnreadAge();
            if ($maxUnreadAge > 0) {
                $unreadCount = $this->itemService->markOldUnreadAsRead(
                    $feed->getId(),
                    $maxUnreadAge
                );
            }

            $updatedFeed = $this->mapper->update($feed);
            if ($unreadCount !== null) {
                $updatedFeed->setUnreadCount($unreadCount);
            }
            return $updatedFeed;
        }

        // update number of articles on every feed update
        $itemCount = count($items);

        // this is needed to adjust to updates that add more items
        // than when the feed was created. You can't update the count
        // if it's lower because it may be due to the caching headers
        // that were sent as the request and it might cause unwanted
        // deletion and reappearing of feeds
        if ($itemCount > $feed->getArticlesPerUpdate()) {
            $feed->setArticlesPerUpdate($itemCount);
        }

        $feed->setHttpLastModified($fetchedFeed->getHttpLastModified())
            ->setLocation($fetchedFeed->getLocation());

        // check if useNextUpdateTime is set by the admin
        // if so update value with the timestamp
        // otherwise set it to null to indicate to clients
        // that they can not use that field for any info.
        if ($useNextUpdateTime) {
            $feed->setNextUpdateTime($fetchedFeed->getNextUpdateTime());
        } else {
            $feed->setNextUpdateTime(null);
        }

        // update favicon link
        $fetchedFavicon = $fetchedFeed->getFaviconLink();
        if ($fetchedFavicon) {
            $feed->setFaviconLink($fetchedFavicon);
        }

        $feedId = $feed->getId();
        $updateMode = $feed->getUpdateMode();
        $maxUnreadAge = $feed->getMaxUnreadAge();
        $userId = $feed->getUserId();

        // Load and compile filter once before processing items.
        $filter = $this->filterService->findByFeedId($userId, $feedId);
        $compiledFilter = $this->filterService->compileFilterMatcher($filter);
        $filteredCount = 0;
        
        foreach (array_reverse($items) as &$item) {
            $item->setFeedId($feedId);

            // items can have no body: metadata-only updates carry none because the
            // stored body is kept, and a scraper or feed may simply provide no content
            if ($item->getBody() !== null) {
                $item->setBody($this->purifier->purify($item->getBody()));
            }

            // sanitize media description if present
            $mediaDesc = $item->getMediaDescription();
            if ($mediaDesc !== null) {
                $item->setMediaDescription($this->purifier->purify($mediaDesc));
            }

            // Apply filter before insert if item matches.
            if ($compiledFilter !== null && $this->filterService->itemMatchesCompiledFilter($item, $compiledFilter)) {
                $item->setUnread(false);
                $item->setFiltered(true);
                $filteredCount++;
            }

            $item = $this->itemService->insertOrUpdate($item, $updateMode, $maxUnreadAge, $userId);
        }

        if ($filteredCount > 0) {
            $this->logger->info('Filtered {count} items from feed {feedUrl}', [
                'count'   => $filteredCount,
                'feedUrl' => $feed->getUrl(),
            ]);
        }
        // mark feed as successfully updated
        $feed->setUpdateErrorCount(0);
        $feed->setLastUpdateError(null);

        $unreadCount = 0;
        if ($maxUnreadAge > 0) {
            $unreadCount = $this->itemService->markOldUnreadAsRead($feedId, $maxUnreadAge);
        } else {
            array_map(
                function (Item $item) use (&$unreadCount): void {
                    if ($item->isUnread()) {
                        $unreadCount++;
                    }
                },
                $items
            );
        }

        return $this->mapper->update($feed)->setUnreadCount($unreadCount);
    }

    /**
     * Fetch and compare a feed without changing its stored feed or items.
     *
     * @return array<string, mixed>
     */
    public function diagnose(Entity $feed, bool $force = false): array
    {
        $location = $feed->getLocation() ?? $feed->getUrl();
        $lastModified = $force ? null : $feed->getHttpLastModified();
        $guidHashList = $feed->getFullTextEnabled() ? [] : null;
        try {
            /** @var Feed|null $fetchedFeed */
            /** @var Item[] $items */
            [$fetchedFeed, $items] = $this->feedFetcher->fetch(
                $location,
                $feed->getFullTextEnabled(),
                $feed->getBasicAuthUser(),
                $feed->getBasicAuthPassword(),
                $lastModified,
                $guidHashList
            );
        } catch (ReadErrorException | NoAccurateParserException $exception) {
            throw new ServiceValidationException($exception->getMessage(), (int) $exception->getCode(), $exception);
        }

        if (!$fetchedFeed) {
            return [
                'feedId' => $feed->getId(),
                'url' => $feed->getUrl(),
                'location' => $location,
                'status' => 'not-modified',
                'storedHttpLastModified' => $feed->getHttpLastModified(),
                'fetchedHttpLastModified' => null,
                'items' => [],
                'counts' => [
                    'inserted' => 0,
                    'updated' => 0,
                    'unchanged' => 0,
                    'filtered' => 0,
                ],
            ];
        }

        $filter = $this->filterService->findByFeedId($feed->getUserId(), $feed->getId());
        $compiledFilter = $this->filterService->compileFilterMatcher($filter);
        $counts = ['inserted' => 0, 'updated' => 0, 'unchanged' => 0, 'filtered' => 0];
        $diagnosedItems = [];

        foreach ($items as $item) {
            $item->setFeedId($feed->getId());

            if ($item->getBody() !== null) {
                $item->setBody($this->purifier->purify($item->getBody()));
            }

            $filtered = $compiledFilter !== null
                && $this->filterService->itemMatchesCompiledFilter($item, $compiledFilter);
            if ($filtered) {
                $item->setUnread(false);
                $item->setFiltered(true);
                $counts['filtered']++;
            }

            $result = $this->itemService->diagnoseItem(
                $item,
                $feed->getUpdateMode(),
                $feed->getMaxUnreadAge()
            );
            $counts[$result['action']]++;
            $diagnosedItems[] = [
                'title' => $item->getTitle(),
                'guid' => $item->getGuid(),
                'guidHash' => $item->getGuidHash(),
                'url' => $item->getUrl(),
                'pubDate' => $item->getPubDate(),
                'lastModified' => $item->getLastModified(),
                'action' => $result['action'],
                'previousUnread' => $result['previousUnread'],
                'fetchedUnread' => $result['fetchedUnread'],
                'unread' => $result['unread'],
                'filtered' => $filtered,
                'fingerprintChanged' => $result['fingerprintChanged'],
                'storedFingerprint' => $result['storedFingerprint'],
                'fetchedFingerprint' => $result['fetchedFingerprint'],
                'changedFields' => $result['changedFields'],
            ];
        }

        return [
            'feedId' => $feed->getId(),
            'url' => $feed->getUrl(),
            'location' => $fetchedFeed->getLocation(),
            'status' => 'modified',
            'storedHttpLastModified' => $feed->getHttpLastModified(),
            'fetchedHttpLastModified' => $fetchedFeed->getHttpLastModified(),
            'updateMode' => $feed->getUpdateMode(),
            'articlesPerUpdate' => $feed->getArticlesPerUpdate(),
            'nextUpdateTime' => $fetchedFeed->getNextUpdateTime(),
            'items' => $diagnosedItems,
            'counts' => $counts,
        ];
    }

    /**
     * Remove deleted entities.
     *
     * @param string|null $userID       The user to purge
     * @param int|null    $minTimestamp The timestamp to purge from
     *
     * @return void
     */
    public function purgeDeleted(?string $userID, ?int $minTimestamp): void
    {
        $this->mapper->purgeDeleted($userID, $minTimestamp);
    }

    /**
     * Fetch all feeds.
     *
     * @see FeedServiceV2::fetch()
     */
    public function fetchAll(): void
    {
        foreach ($this->findAll() as $feed) {
            $this->fetch($feed);
        }
    }

    /**
     * Mark a feed as read
     *
     * @param string   $userId    Feed owner
     * @param int      $id        Feed ID
     * @param int|null $maxItemID Highest item ID to mark as read
     *
     * @return int
     *
     * @throws ServiceConflictException
     * @throws ServiceNotFoundException
     */
    public function read(string $userId, int $id, ?int $maxItemID = null): int
    {
        $feed = $this->find($userId, $id);

        return $this->mapper->read($userId, $feed->getId(), $maxItemID);
    }

    /**
     * Purge unused feed logos
     */
    public function purgeFeedLogos(): void
    {
        $activeUrlHashes = [];
        $activeLogoHashes = [];

        // cleanup only once a week
        $lastRun = (int)$this->config->getValueInt(Application::NAME, 'lastLogoPurge', 0);
        if (time() - $lastRun < Constants::LOGO_PRUNE_INTERVAL) {
            return;
        }
        $this->config->setValueInt(Application::NAME, 'lastLogoPurge', time());

        // build map for active feed urls
        foreach ($this->findAll() as $feed) {
            $urlHash = $feed->getUrlHash();
            $activeUrlHashes[$urlHash] = true;
        }

        $appFolder = $this->appData->getAppFolder(Constants::LOGO_INFO_DIR);

        // check all url_/img_ files if they are still used and build map with active logos
        foreach ($appFolder->getDirectoryListing() as $file) {
            $filename = $file->getName();

            if (preg_match('/^(url|img)_([a-f0-9]+)$/', $filename, $matches)) {
                $hash = $matches[2];

                if (!isset($activeUrlHashes[$hash])) {
                    $file->delete();
                } else {
                    // save active logo hash
                    if (str_starts_with($filename, 'img_')) {
                        $logoHash = $this->appData->getFileContent(Constants::LOGO_INFO_DIR, $filename);
                        $activeLogoHashes[$logoHash] = true;
                    }
                }
            }
        }

        $appFolder = $this->appData->getAppFolder(Constants::LOGO_IMAGE_DIR);

        // check all logo files if they are still used
        foreach ($appFolder->getDirectoryListing() as $file) {
            $filename = $file->getName();

            if (preg_match('/^([a-f0-9]+)$/', $filename)) {
                if (!isset($activeLogoHashes[$filename])) {
                    $file->delete();
                }
            }
        }
    }
}
