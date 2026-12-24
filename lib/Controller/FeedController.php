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

namespace OCA\News\Controller;

use OCA\News\Db\Filter;
use OCA\News\Service\Exceptions\ServiceConflictException;
use OCA\News\Service\Exceptions\ServiceNotFoundException;
use OCA\News\Service\Exceptions\ServiceValidationException;
use OCA\News\Service\FeedServiceV2;
use OCA\News\Service\FilterService;
use OCA\News\Service\FolderServiceV2;
use OCA\News\Service\ImportService;
use OCA\News\Service\ItemServiceV2;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;

use OCA\News\Db\ListType;
use OCP\IUserSession;

class FeedController extends Controller
{
    use JSONHttpErrorTrait;

    public function __construct(
        IRequest $request,
        private FolderServiceV2 $folderService,
        private FeedServiceV2 $feedService,
        private ItemServiceV2 $itemService,
        private FilterService $filterService,
        ?IUserSession $userSession
    ) {
        parent::__construct($request, $userSession);
    }


    #[NoAdminRequired]
    public function index()
    {

        // this method is also used to update the interface
        // because of this we also pass the starred count and the newest
        // item id which will be used for marking feeds read
        $feeds = $this->feedService->findAllForUser($this->getUserId());
        $this->filterService->populateFeedsHasFilter($this->getUserId(), $feeds);
        $params = [
            'feeds' => $feeds,
            'starred' => count($this->itemService->starred($this->getUserId()))
        ];

        try {
            $id = $this->itemService->newest($this->getUserId())->getId();

            // An exception occurs if there is a newest item. If there is none,
            // simply ignore it and do not add the newestItemId
            $params['newestItemId'] = $id;
        } catch (ServiceNotFoundException $ex) {
            //NO-OP
        }

        return new JSONResponse($params);
    }


    /**
     * @param string $url
     * @param int|null    $parentFolderId
     * @param string|null $title
     * @param string|null $user
     * @param string|null $password
     *
     * @return JSONResponse
     */
    #[NoAdminRequired]
    public function create(
        string $url,
        ?int $parentFolderId,
        ?string $title = null,
        ?string $user = null,
        ?string $password = null,
        bool $fullDiscover = true
    ) {
        if ($parentFolderId === 0) {
            $parentFolderId = null;
        }
        try {
            // we need to purge deleted feeds if a feed is created to
            // prevent already exists exceptions
            $this->feedService->purgeDeleted($this->getUserId(), null);

            $feed = $this->feedService->create(
                $this->getUserId(),
                $url,
                $parentFolderId,
                false,
                $title,
                $user,
                $password,
                $fullDiscover
            );
            $params = ['feeds' => [$feed]];

            $this->feedService->fetch($feed);

            try {
                $id = $this->itemService->newest($this->getUserId())->getId();
                // An exception occurs if there is a newest item. If there is none,
                // simply ignore it and do not add the newestItemId
                $params['newestItemId'] = $id;
            } catch (ServiceNotFoundException $ex) {
                //NO-OP
            }

            return new JSONResponse($params);
        } catch (ServiceConflictException $ex) {
            return $this->error($ex, Http::STATUS_CONFLICT);
        } catch (ServiceNotFoundException $ex) {
            return $this->error($ex, Http::STATUS_UNPROCESSABLE_ENTITY);
        }
    }


    /**
     * @param int $feedId
     *
     * @return JSONResponse
     */
    #[NoAdminRequired]
    public function delete(int $feedId)
    {
        try {
            $feed = $this->feedService->find($this->getUserId(), $feedId);
            $feed->setDeletedAt(time());
            $this->feedService->update($this->getUserId(), $feed);
        } catch (ServiceNotFoundException $ex) {
            return $this->error($ex, Http::STATUS_NOT_FOUND);
        }

        return new JSONResponse([]);
    }


    /**
     * @param int $feedId
     *
     * @return JSONResponse
     */
    #[NoAdminRequired]
    public function update(int $feedId)
    {
        try {
            $old_feed = $this->feedService->find($this->getUserId(), $feedId);
            $feed     = $this->feedService->fetch($old_feed);

            return new JSONResponse([
                'feeds' => [
                    // only pass unread count to not accidentally read
                    // the feed again
                    [
                        'id' => $feed->getId(),
                        'unreadCount' => $feed->getUnreadCount()
                    ]
                ]
            ]);
        } catch (ServiceNotFoundException $ex) {
            return $this->error($ex, Http::STATUS_NOT_FOUND);
        }
    }


    /**
     * @param int $feedId
     * @param int $highestItemId
     * @return JSONResponse
     */
    #[NoAdminRequired]
    public function read(int $feedId, int $highestItemId)
    {
        $this->feedService->read($this->getUserId(), $feedId, $highestItemId);

        return new JSONResponse([
            'feeds' => [
                [
                    'id' => $feedId,
                    'unreadCount' => 0
                ]
            ]
        ]);
    }


    /**
     * @param int $feedId
     *
     * @return JSONResponse
     */
    #[NoAdminRequired]
    public function restore(int $feedId)
    {
        try {
            $feed = $this->feedService->find($this->getUserId(), $feedId);
            $feed->setDeletedAt(null);
            $this->feedService->update($this->getUserId(), $feed);
        } catch (ServiceNotFoundException $ex) {
            return $this->error($ex, Http::STATUS_NOT_FOUND);
        }

        return new JSONResponse([]);
    }

    /**
     * @param int         $feedId
     * @param bool        $pinned
     * @param bool        $fullTextEnabled
     * @param int|null    $updateMode
     * @param int|null    $ordering
     * @param int|null    $folderId
     * @param string|null $title
     * @param bool        $preventUpdate
     *
     * @return JSONResponse
     */
    #[NoAdminRequired]
    public function patch(
        int $feedId,
        ?bool $pinned = null,
        ?bool $fullTextEnabled = null,
        ?int $updateMode = null,
        ?int $ordering = null,
        ?int $folderId = -1,
        ?string $title = null,
        ?bool $preventUpdate = null,
        ?int $maxUnreadAge = null
    ) {
        try {
            $feed = $this->feedService->find($this->getUserId(), $feedId);
        } catch (ServiceNotFoundException $ex) {
            return $this->error($ex, Http::STATUS_NOT_FOUND);
        }

        if ($folderId !== -1) {
            $fId = $folderId === 0 ? null : $folderId;
            $feed->setFolderId($fId);
        }
        if ($pinned !== null) {
            $feed->setPinned($pinned);
        }
        if ($fullTextEnabled !== null) {
            $feed->setFullTextEnabled($fullTextEnabled);
        }
        if ($updateMode !== null) {
            $feed->setUpdateMode($updateMode);
        }
        if ($maxUnreadAge !== null) {
            $feed->setMaxUnreadAge($maxUnreadAge);
        }
        if ($ordering !== null) {
            $feed->setOrdering($ordering);
        }
        if ($title !== null) {
            $feed->setTitle($title);
        }
        if ($preventUpdate !== null) {
            $feed->setPreventUpdate($preventUpdate);
        }

        try {
            $this->feedService->update($this->getUserId(), $feed);
        } catch (ServiceNotFoundException $ex) {
            return $this->error($ex, Http::STATUS_NOT_FOUND);
        }

        return new JSONResponse([]);
    }

    /**
     * Get the filter for a feed
     *
     * @param int $feedId
     *
     * @return JSONResponse
     */
    #[NoAdminRequired]
    public function getFilter(int $feedId)
    {
        try {
            $this->feedService->find($this->getUserId(), $feedId);
            $filter = $this->filterService->findByFeedId($this->getUserId(), $feedId);
        } catch (ServiceNotFoundException $ex) {
            return $this->error($ex, Http::STATUS_NOT_FOUND);
        }

        if ($filter === null) {
            return new JSONResponse([
                'filter' => [
                    'feedId'        => $feedId,
                    'titleKeywords' => '',
                    'bodyKeywords'  => '',
                    'urlKeywords'   => '',
                ]
            ]);
        }

        return new JSONResponse(['filter' => $filter->toAPI()]);
    }

    /**
     * Save (create or update) a filter for a feed
     *
     * @param int         $feedId
     * @param string|null $titleKeywords
     * @param string|null $bodyKeywords
     * @param string|null $urlKeywords
     *
     * @return JSONResponse
     */
    #[NoAdminRequired]
    public function saveFilter(
        int $feedId,
        ?string $titleKeywords = null,
        ?string $bodyKeywords = null,
        ?string $urlKeywords = null
    ) {
        try {
            $this->feedService->find($this->getUserId(), $feedId);
            $keywords = $this->filterService->sanitizeAndValidateFilterKeywords(
                $titleKeywords,
                $bodyKeywords,
                $urlKeywords
            );
            $filter = $this->filterService->findByFeedId($this->getUserId(), $feedId);

            if ($filter === null) {
                $filter = new Filter();
                $filter->setFeedId($feedId);
            }

            $filter->setTitleKeywords($keywords['titleKeywords'] ?? '');
            $filter->setBodyKeywords($keywords['bodyKeywords'] ?? '');
            $filter->setUrlKeywords($keywords['urlKeywords'] ?? '');

            $allEmpty = trim($filter->getTitleKeywords() ?? '') === ''
                && trim($filter->getBodyKeywords() ?? '') === ''
                && trim($filter->getUrlKeywords() ?? '') === '';

            if ($allEmpty) {
                if ($filter->getId() !== null) {
                    $this->filterService->delete($this->getUserId(), $filter->getId());
                }

                $this->filterService->clearAndReapplyFilter($this->getUserId(), $feedId);

                return new JSONResponse([
                    'filter' => [
                        'feedId' => $feedId,
                        'titleKeywords' => '',
                        'bodyKeywords' => '',
                        'urlKeywords' => '',
                    ]
                ]);
            }

            if ($filter->getId() === null) {
                $filter = $this->filterService->insert($filter);
            } else {
                $filter = $this->filterService->update($this->getUserId(), $filter);
            }

            $this->filterService->clearAndReapplyFilter($this->getUserId(), $feedId);

            return new JSONResponse(['filter' => $filter->toAPI()]);
        } catch (ServiceValidationException $ex) {
            return $this->error($ex, Http::STATUS_UNPROCESSABLE_ENTITY);
        } catch (ServiceNotFoundException $ex) {
            return $this->error($ex, Http::STATUS_NOT_FOUND);
        }
    }

    /**
     * Delete the filter for a feed
     *
     * @param int $feedId
     *
     * @return JSONResponse
     */
    #[NoAdminRequired]
    public function deleteFilter(int $feedId)
    {
        try {
            $this->feedService->find($this->getUserId(), $feedId);
            $filter = $this->filterService->findByFeedId($this->getUserId(), $feedId);

            if ($filter !== null) {
                $this->filterService->delete($this->getUserId(), $filter->getId());
            }

            $this->filterService->clearAndReapplyFilter($this->getUserId(), $feedId);

            return new JSONResponse([]);
        } catch (ServiceNotFoundException $ex) {
            return $this->error($ex, Http::STATUS_NOT_FOUND);
        }
    }
}
