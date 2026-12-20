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

namespace OCA\News\Db;

use OCA\News\Utility\Time;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\DB\Exception as DBException;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;
use OCP\AppFramework\Db\Entity;

/**
 * Class FeedMapper
 *
 * @package OCA\News\Db
 */
class FeedMapperV2 extends NewsMapperV2
{
    const TABLE_NAME = 'news_feeds';
    public const DASHBOARD_LIMIT = 6;

    /**
     * FeedMapper constructor.
     *
     * @param IDBConnection $db
     * @param Time          $time
     */
    public function __construct(IDBConnection $db, Time $time)
    {
        parent::__construct($db, $time, Feed::class);
    }

    /**
     * Find all feeds for a user.
     *
     * @param string $userId The user identifier
     * @param array  $params Filter parameters
     *
     * @return Entity[]
     */
    public function findAllFromUser(string $userId, array $params = []): array
    {
        $builder = $this->db->getQueryBuilder();

        $unreadCount = $this->db->getQueryBuilder();
        $unreadCount->select($unreadCount->createFunction('COUNT(*)'))
            ->from(ItemMapperV2::TABLE_NAME, 'items_unread')
            ->where('items_unread.feed_id = feeds.id')
            ->andWhere('items_unread.unread = :unread');
        $unreadSQL = $unreadCount->getSQL();

        $starredCount = $this->db->getQueryBuilder();
        $starredCount->select($starredCount->createFunction('COUNT(*)'))
            ->from(ItemMapperV2::TABLE_NAME, 'items_starred')
            ->where('items_starred.feed_id = feeds.id')
            ->andWhere('items_starred.starred = :starred');
        $starredSQL = $starredCount->getSQL();

        $builder
            ->select('feeds.*')
            ->selectAlias(
                $builder->createFunction('(' . $unreadSQL . ')'),
                'unreadCount'
            )
            ->selectAlias(
                $builder->createFunction('(' . $starredSQL . ')'),
                'starredCount'
            )
            ->from(static::TABLE_NAME, 'feeds')
            ->where('feeds.user_id = :user_id')
            ->andWhere('feeds.deleted_at = 0')
            ->setParameter('unread', true, IQueryBuilder::PARAM_BOOL)
            ->setParameter('starred', true, IQueryBuilder::PARAM_BOOL)
            ->setParameter('user_id', $userId)
            ->addOrderBy('feeds.title');

        return $this->findEntities($builder);
    }

    /**
     * Check whether a user has any non-deleted feeds.
     */
    public function hasFeedsForUser(string $userId): bool
    {
        $builder = $this->db->getQueryBuilder();
        $builder->select($builder->createFunction('COUNT(*)'))
            ->from(static::TABLE_NAME, 'feeds')
            ->where('feeds.user_id = :user_id')
            ->andWhere('feeds.deleted_at = 0')
            ->setParameter('user_id', $userId, IQueryBuilder::PARAM_STR);

        $result = $builder->executeQuery();
        $count = $result->fetchOne();
        $result->closeCursor();

        return (int)$count > 0;
    }

    /**
     * Find unread feeds in compact dashboard order.
     *
     * @return array<int, array<string, mixed>>
     */
    public function findUnreadForDashboard(
        string $userId,
        int $lastViewedFeedId = 0,
        int $limit = self::DASHBOARD_LIMIT
    ): array {
        $limit = min(max($limit, 0), self::DASHBOARD_LIMIT);
        if ($limit === 0) {
            return [];
        }

        $builder = $this->db->getQueryBuilder();
        $latestActivity = $builder->createFunction('MAX(items.last_modified)');
        $latestItemId = $builder->createFunction('MAX(items.id)');
        $unreadCount = $builder->createFunction('COUNT(items.id)');

        $builder->select('feeds.id', 'feeds.title', 'feeds.url_hash', 'feeds.pinned')
            ->selectAlias($unreadCount, 'unread_count')
            ->selectAlias($latestActivity, 'latest_activity')
            ->selectAlias($latestItemId, 'latest_item_id')
            ->from(static::TABLE_NAME, 'feeds')
            ->innerJoin('feeds', ItemMapperV2::TABLE_NAME, 'items', 'items.feed_id = feeds.id')
            ->where('feeds.user_id = :user_id')
            ->andWhere('feeds.deleted_at = 0')
            ->andWhere('items.unread = :unread')
            ->setParameter('user_id', $userId, IQueryBuilder::PARAM_STR)
            ->setParameter('unread', true, IQueryBuilder::PARAM_BOOL)
            ->setParameter('pinned', true, IQueryBuilder::PARAM_BOOL)
            ->setParameter('last_viewed_feed_id', $lastViewedFeedId, IQueryBuilder::PARAM_INT)
            ->groupBy('feeds.id', 'feeds.title', 'feeds.url_hash', 'feeds.pinned')
            ->addOrderBy(
                $builder->createFunction(
                    'CASE WHEN feeds.pinned = :pinned THEN 0 '
                    . 'WHEN feeds.id = :last_viewed_feed_id THEN 1 ELSE 2 END'
                ),
                'ASC'
            )
            ->addOrderBy($builder->createFunction('MAX(items.last_modified)'), 'DESC')
            ->addOrderBy($builder->createFunction('MAX(items.id)'), 'DESC')
            ->addOrderBy('feeds.title', 'ASC')
            ->setMaxResults($limit);

        $result = $builder->executeQuery();
        $rows = $result->fetchAll();
        $result->closeCursor();

        return $rows;
    }

    /**
     * Find all feeds for a user.
     *
     * @param string $userId The user identifier
     * @param int    $id     The feed identifier
     *
     * @return Feed
     *
     * @throws DoesNotExistException
     * @throws MultipleObjectsReturnedException
     */
    public function findFromUser(string $userId, int $id): Entity
    {
        $builder = $this->db->getQueryBuilder();
        $builder->select('*')
            ->from(static::TABLE_NAME)
            ->where('user_id = :user_id')
            ->andWhere('id = :id')
            ->setParameter('user_id', $userId)
            ->setParameter('id', $id)
            ->addOrderBy('title');

        return $this->findEntity($builder);
    }

    /**
     * Find all items
     *
     * @return Entity[]
     */
    public function findAll(): array
    {
        $builder = $this->db->getQueryBuilder();
        $builder->select('*')
            ->from(static::TABLE_NAME)
            ->where('deleted_at = 0');

        return $this->findEntities($builder);
    }

    /**
     * Find feed by URL
     *
     * @param string $userId The user to find in.
     * @param string $url    The URL to find
     *
     * @return Entity
     *
     * @throws DoesNotExistException            If not found
     * @throws MultipleObjectsReturnedException If multiple found
     */
    public function findByURL(string $userId, string $url): Entity
    {
        $builder = $this->db->getQueryBuilder();
        $builder->select('*')
            ->from(static::TABLE_NAME)
            ->where('user_id = :user_id')
            ->andWhere('url = :url')
            ->setParameter('user_id', $userId)
            ->setParameter('url', $url);

        return $this->findEntity($builder);
    }

    /**
     * Remove a matching feed only while it is still marked for deletion.
     */
    public function purgeDeletedByUrl(string $userId, string $url): bool
    {
        $builder = $this->db->getQueryBuilder();
        return $builder->delete(static::TABLE_NAME)
            ->where('user_id = :user_id')
            ->andWhere('url = :url', 'deleted_at != 0')
            ->setParameter('user_id', $userId)
            ->setParameter('url', $url)
            ->executeStatement() > 0;
    }

    /**
     * Find all feeds in a folder
     *
     * @param int|null $id ID of the folder
     *
     * @return Feed[]
     */
    public function findAllFromFolder(?int $id): array
    {
        $builder = $this->db->getQueryBuilder();
        $builder->select('*')
            ->from(static::TABLE_NAME);

        if (is_null($id)) {
            $builder->where('folder_id IS NULL');
        } else {
            $builder->where('folder_id = :folder_id')
                ->setParameter('folder_id', $id);
        }

        return $this->findEntities($builder);
    }

    /**
     * @param int $id
     *
     * @return array
     * @throws DBException
     *
     */
    public function findItemGuidHashesByFeedId(int $id) : array
    {
        $guidHashBuilder = $this->db->getQueryBuilder();
        $guidHashBuilder->select('items.guid_hash', 'items.pub_date')
            ->from(ItemMapperV2::TABLE_NAME, 'items')
            ->where('items.feed_id = :feedId')
            ->setParameter('feedId', $id);

        $guidHashList = [];
        $rows = $this->db->executeQuery($guidHashBuilder->getSQL(), $guidHashBuilder->getParameters())->fetchAll();
        foreach ($rows as $row) {
            $guidHashList[$row['guid_hash']] = $row['pub_date'];
        }

        return $guidHashList;
    }

    /**
     * @param string   $userId
     * @param int      $id
     * @param int|null $maxItemID
     *
     * @return int
     * @throws DBException
     *
     */
    public function read(string $userId, int $id, ?int $maxItemID = null): int
    {
        $idBuilder = $this->db->getQueryBuilder();
        $idBuilder->select('items.id')
            ->from(ItemMapperV2::TABLE_NAME, 'items')
            ->innerJoin('items', FeedMapperV2::TABLE_NAME, 'feeds', 'items.feed_id = feeds.id')
            ->andWhere('feeds.user_id = :userId')
            ->andWhere('feeds.id = :feedId')
            ->setParameter('userId', $userId)
            ->setParameter('feedId', $id);

        if ($maxItemID !== null) {
            $idBuilder->andWhere('items.id <= :maxItemId')
                ->setParameter('maxItemId', $maxItemID);
        }

        $idList = array_map(
            function ($value): int {
                return intval($value['id']);
            },
            $this->db->executeQuery($idBuilder->getSQL(), $idBuilder->getParameters())->fetchAll()
        );

        $chunked_idList = array_chunk($idList, 65500);
        $res = 0;
        foreach ($chunked_idList as $idList_chunk) {
            $time = new Time();
            $builder = $this->db->getQueryBuilder();
            $builder->update(ItemMapperV2::TABLE_NAME)
                ->set('unread', $builder->createParameter('unread'))
                ->set('last_modified', $builder->createParameter('last_modified'))
                ->andWhere('id IN (:idList)')
                ->andWhere('unread != :unread')
                ->setParameter('unread', false, IQueryBuilder::PARAM_BOOL)
                ->setParameter('idList', $idList_chunk, IQueryBuilder::PARAM_INT_ARRAY)
                ->setParameter('last_modified', $time->getMicroTime(), IQueryBuilder::PARAM_STR);

            $res += $this->db->executeStatement(
                $builder->getSQL(),
                $builder->getParameters(),
                $builder->getParameterTypes()
            );
        }
        return $res;
    }
}
