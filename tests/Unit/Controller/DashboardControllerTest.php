<?php
/**
 * Nextcloud - News
 *
 * This file is licensed under the Affero General Public License version 3 or
 * later. See the COPYING file.
 */

namespace OCA\News\Tests\Unit\Controller;

use OCA\News\Controller\DashboardController;
use OCA\News\Db\ItemMapperV2;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

class DashboardControllerTest extends TestCase
{
    public function testUnread(): void
    {
        $user = $this->createMock(IUser::class);
        $user->method('getUID')->willReturn('jack');
        $session = $this->createMock(IUserSession::class);
        $session->method('getUser')->willReturn($user);
        $mapper = $this->createMock(ItemMapperV2::class);
        $mapper->expects($this->once())
            ->method('findUnreadForDashboard')
            ->with('jack')
            ->willReturn([[
                'id' => '12',
                'title' => ' Newest ',
                'url' => 'https://example.com/newest',
                'pub_date' => '1790000000',
                'feed_title' => 'Swedroid',
                'url_hash' => 'abc',
            ]]);

        $controller = new DashboardController($this->createMock(IRequest::class), $session, $mapper);

        $this->assertSame([[
            'id' => 12,
            'title' => 'Newest',
            'url' => 'https://example.com/newest',
            'urlHash' => 'abc',
        ]], $controller->unread()->getData());
    }
}
