<?php

declare(strict_types=1);

/**
 * Nextcloud - News
 *
 * This file is licensed under the Affero General Public License version 3 or
 * later. See the COPYING file.
 */

namespace OCA\News\Dashboard;

use OCA\News\Db\FeedMapperV2;
use OCA\News\Db\ListType;
use OCP\Config\IUserConfig;
use OCP\Dashboard\IAPIWidgetV2;
use OCP\Dashboard\IButtonWidget;
use OCP\Dashboard\IIconWidget;
use OCP\Dashboard\IOptionWidget;
use OCP\Dashboard\IReloadableWidget;
use OCP\Dashboard\Model\WidgetButton;
use OCP\Dashboard\Model\WidgetItem;
use OCP\Dashboard\Model\WidgetItems;
use OCP\Dashboard\Model\WidgetOptions;
use OCP\L10N\IFactory;
use OCP\IURLGenerator;

class UnreadFeedsWidget implements
    IAPIWidgetV2,
    IIconWidget,
    IButtonWidget,
    IOptionWidget,
    IReloadableWidget
{
    public function __construct(
        private FeedMapperV2 $feedMapper,
        private IUserConfig $userConfig,
        private IURLGenerator $urlGenerator,
        private IFactory $l10nFactory
    ) {
    }

    public function getId(): string
    {
        return 'news-unread';
    }

    public function getTitle(): string
    {
        return $this->l10nFactory->get('news')->t('Unread feeds');
    }

    public function getOrder(): int
    {
        return 20;
    }

    public function getIconClass(): string
    {
        return '';
    }

    public function getIconUrl(): string
    {
        return $this->urlGenerator->getAbsoluteURL(
            $this->urlGenerator->imagePath('news', 'app-dark.svg')
        );
    }

    public function getUrl(): ?string
    {
        return $this->urlGenerator->linkToRouteAbsolute('news.page.indexview.unread');
    }

    public function load(): void
    {
    }

    public function getItemsV2(string $userId, ?string $since = null, int $limit = 7): WidgetItems
    {
        $limit = min($limit, FeedMapperV2::DASHBOARD_LIMIT);
        $l = $this->l10nFactory->get('news');

        if (!$this->feedMapper->hasFeedsForUser($userId)) {
            return new WidgetItems([], $l->t('Add your first feed'), '');
        }

        $lastViewedFeedId = 0;
        $lastViewedFeedType = $this->userConfig->getValueInt(
            $userId,
            'news',
            'lastViewedFeedType',
            ListType::UNREAD
        );
        if ($lastViewedFeedType === ListType::FEED) {
            $lastViewedFeedId = $this->userConfig->getValueInt($userId, 'news', 'lastViewedFeedId', 0);
        }

        $rows = $this->feedMapper->findUnreadForDashboard($userId, $lastViewedFeedId, $limit);
        $items = [];
        foreach ($rows as $row) {
            $unreadCount = (int)$row['unread_count'];
            $feedId = (int)$row['id'];
            $title = trim((string)$row['title']);
            $urlHash = (string)$row['url_hash'];

            $items[] = new WidgetItem(
                $title !== '' ? $title : $l->t('Untitled feed'),
                $l->n('%n unread item', '%n unread items', $unreadCount, ['%n' => $unreadCount]),
                $this->urlGenerator->linkToRouteAbsolute(
                    'news.page.indexview.feedid',
                    ['feedId' => $feedId]
                ),
                $this->urlGenerator->linkToRouteAbsolute(
                    'news.favicon.get',
                    ['feedUrlHash' => $urlHash]
                ),
                (string)($row['latest_item_id'] ?? $feedId)
            );
        }

        $emptyMessage = $items === [] ? $l->t("You're all caught up.") : '';
        return new WidgetItems($items, $emptyMessage, '');
    }

    public function getWidgetButtons(string $userId): array
    {
        $l = $this->l10nFactory->get('news');
        if (!$this->feedMapper->hasFeedsForUser($userId)) {
            return [
                new WidgetButton(
                    WidgetButton::TYPE_SETUP,
                    $this->urlGenerator->linkToRouteAbsolute('news.page.indexview.explore'),
                    $l->t('Add feed')
                ),
            ];
        }

        return [
            new WidgetButton(
                WidgetButton::TYPE_MORE,
                $this->urlGenerator->linkToRouteAbsolute('news.page.indexview.unread'),
                $l->t('View unread news')
            ),
        ];
    }

    public function getWidgetOptions(): WidgetOptions
    {
        return new WidgetOptions(false);
    }

    public function getReloadInterval(): int
    {
        return 300;
    }
}
