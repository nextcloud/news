<?php
/**
 * Nextcloud - News
 *
 * This file is licensed under the Affero General Public License version 3 or
 * later. See the COPYING file.
 */

namespace OCA\News\Controller;

use OCA\News\Db\ItemMapperV2;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

class DashboardController extends Controller
{
    public function __construct(
        IRequest $request,
        ?IUserSession $userSession,
        private ItemMapperV2 $itemMapper
    ) {
        parent::__construct($request, $userSession);
    }

    /**
     * The newest unread articles for the dashboard widget
     *
     * The items of the dashboard API have one link, which opens the article in
     * the app. The widget also needs the address of the website.
     */
    #[NoAdminRequired]
    public function unread(): JSONResponse
    {
        return new JSONResponse(array_map(fn (array $row) => [
            'id' => (int) $row['id'],
            'title' => trim((string) $row['title']),
            'url' => (string) $row['url'],
            'urlHash' => (string) $row['url_hash'],
        ], $this->itemMapper->findUnreadForDashboard($this->getUserId())));
    }
}
