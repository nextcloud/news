<?php
/**
 * Nextcloud - News
 *
 * This file is licensed under the Affero General Public License version 3 or
 * later. See the COPYING file.
 *
 * @author    Alessandro Cosentino <cosenal@gmail.com>
 * @author    Bernhard Posselt <dev@bernhard-posselt.com>
 * @author    David Guillot <david@guillot.me>
 * @copyright 2012 Alessandro Cosentino
 * @copyright 2012-2014 Bernhard Posselt
 * @copyright 2018 David Guillot
 */

namespace OCA\News\Controller;

use Exception;
use OCA\News\Db\Feed;
use OCA\News\Db\Filter;
use OCA\News\Service\Exceptions\ServiceConflictException;
use OCA\News\Service\Exceptions\ServiceNotFoundException;
use OCA\News\Service\Exceptions\ServiceValidationException;
use OCA\News\Service\FeedServiceV2;
use OCA\News\Service\FilterService;
use OCA\News\Service\ItemServiceV2;
use OCP\AppFramework\Http\JSONResponse;
use \OCP\IRequest;
use \OCP\IUserSession;
use \OCP\AppFramework\Http;
use \OCP\AppFramework\Http\Attribute\CORS;
use \OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use \OCP\AppFramework\Http\Attribute\NoAdminRequired;

use Psr\Log\LoggerInterface;

class FeedApiController extends ApiController
{
    use JSONHttpErrorTrait, ApiPayloadTrait;

    public function __construct(
        IRequest $request,
        ?IUserSession $userSession,
        private FeedServiceV2 $feedService,
        private ItemServiceV2 $itemService,
        private LoggerInterface $logger,
        private FilterService $filterService
    ) {
        parent::__construct($request, $userSession);
    }


    #[CORS]
    #[NoCSRFRequired]
    #[NoAdminRequired]
    public function index(): JSONResponse
    {

        $result = [
            'starredCount' => count($this->itemService->starred($this->getUserId())),
            'feeds' => $this->serialize($this->feedService->findAllForUser($this->getUserId()))
        ];

        try {
            $result['newestItemId'] = $this->itemService->newest($this->getUserId())->getId();
        } catch (ServiceNotFoundException $ex) {
            // in case there are no items, ignore
        }

        return new JSONResponse($result);
    }


    /**
     * Create a feed
     * @param string   $url
     * @param int|null $folderId
     *
     * @return array|mixed|JSONResponse
     */
    #[CORS]
    #[NoCSRFRequired]
    #[NoAdminRequired]
    public function create(string $url, ?int $folderId = null)
    {
        $folderId = $folderId === 0 ? null : $folderId;

        try {
            $this->feedService->purgeDeleted($this->getUserId(), time() - 600);

            $feed = $this->feedService->create($this->getUserId(), $url, $folderId);
            $result = ['feeds' => $this->serialize($feed)];

            $this->feedService->fetch($feed);

            try {
                $result['newestItemId'] = $this->itemService->newest($this->getUserId())->getId();
            } catch (ServiceNotFoundException $ex) {
                // in case there are no items, ignore
            }

            return new JSONResponse($result);
        } catch (ServiceConflictException $ex) {
            return $this->error($ex, Http::STATUS_CONFLICT);
        } catch (ServiceNotFoundException $ex) {
            return $this->error($ex, Http::STATUS_NOT_FOUND);
        }
    }


    /**
     * Delete a feed
     * @param int $feedId
     *
     * @return JSONResponse
     */
    #[CORS]
    #[NoCSRFRequired]
    #[NoAdminRequired]
    public function delete(int $feedId)
    {
        try {
            $this->feedService->delete($this->getUserId(), $feedId);
        } catch (ServiceNotFoundException $ex) {
            return $this->error($ex, Http::STATUS_NOT_FOUND);
        }

        return new JSONResponse([]);
    }


    /**
     * Mark a feed as read
     * @param int $feedId
     * @param int $newestItemId
     */
    #[CORS]
    #[NoCSRFRequired]
    #[NoAdminRequired]
    public function read(int $feedId, int $newestItemId): void
    {
        $this->feedService->read($this->getUserId(), $feedId, $newestItemId);
    }


    /**
     * Move a feed
     * @param int      $feedId
     * @param int|null $folderId
     *
     * @return JSONResponse
     */
    #[CORS]
    #[NoCSRFRequired]
    #[NoAdminRequired]
    public function move(int $feedId, ?int $folderId)
    {
        $folderId = $folderId === 0 ? null : $folderId;

        try {
            /** @var Feed $feed */
            $feed = $this->feedService->find($this->getUserId(), $feedId);
            $feed->setFolderId($folderId);
            $this->feedService->update($this->getUserId(), $feed);
        } catch (ServiceNotFoundException $ex) {
            return $this->error($ex, Http::STATUS_NOT_FOUND);
        }

        return new JSONResponse([]);
    }


    /**
     * Rename a feed
     * @param int    $feedId
     * @param string $feedTitle
     *
     * @return JSONResponse
     */
    #[CORS]
    #[NoCSRFRequired]
    #[NoAdminRequired]
    public function rename(int $feedId, string $feedTitle)
    {
        try {
            /** @var Feed $feed */
            $feed = $this->feedService->find($this->getUserId(), $feedId);
            $feed->setTitle($feedTitle);
            $this->feedService->update($this->getUserId(), $feed);
        } catch (ServiceNotFoundException $ex) {
            return $this->error($ex, Http::STATUS_NOT_FOUND);
        }

        return new JSONResponse([]);
    }

    #[CORS]
    #[NoCSRFRequired]
    public function fromAllUsers()
    {
        $feeds = $this->feedService->findAll();
        $result = ['feeds' => []];

        foreach ($feeds as $feed) {
            $result['feeds'][] = [
                'id' => $feed->getId(),
                'userId' => $feed->getUserId()
            ];
        }

        return new JSONResponse($result);
    }


    /**
     * @NoCSRFRequired
     *
     * @param string $userId
     * @param int    $feedId
     *
     * @return JSONResponse
     */
    #[NoCSRFRequired]
    public function update(string $userId, int $feedId)
    {
        try {
            $feed = $this->feedService->find($userId, $feedId);
        } catch (ServiceNotFoundException $ex) {
            return $this->error($ex, Http::STATUS_NOT_FOUND);
        }

        try {
            $this->feedService->fetch($feed);
            // ignore update failure
        } catch (Exception $ex) {
            $this->logger->debug('Could not update feed ' . $ex->getMessage());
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
    #[CORS]
    #[NoCSRFRequired]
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
    #[CORS]
    #[NoCSRFRequired]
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
    #[CORS]
    #[NoCSRFRequired]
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
