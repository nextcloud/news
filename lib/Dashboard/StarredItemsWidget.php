<?php

declare(strict_types=1);

/**
 * Nextcloud - News
 *
 * This file is licensed under the Affero General Public License version 3 or
 * later. See the COPYING file.
 */

namespace OCA\News\Dashboard;

use OCA\News\Db\ItemMapperV2;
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

class StarredItemsWidget implements
    IAPIWidgetV2,
    IIconWidget,
    IButtonWidget,
    IOptionWidget,
    IReloadableWidget
{
    public function __construct(
        private ItemMapperV2 $itemMapper,
        private IURLGenerator $urlGenerator,
        private IFactory $l10nFactory
    ) {
    }

    public function getId(): string
    {
        return 'news-starred';
    }

    public function getTitle(): string
    {
        return $this->l10nFactory->get('news')->t('Starred articles');
    }

    public function getOrder(): int
    {
        return 21;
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
        return $this->urlGenerator->linkToRouteAbsolute('news.page.indexview.starred');
    }

    public function load(): void
    {
    }

    public function getItemsV2(string $userId, ?string $since = null, int $limit = 7): WidgetItems
    {
        $limit = min($limit, ItemMapperV2::DASHBOARD_LIMIT);
        $l = $this->l10nFactory->get('news');
        $rows = $this->itemMapper->findStarredForDashboard($userId, $limit);

        $items = [];
        foreach ($rows as $row) {
            $itemId = (int)$row['id'];
            $title = trim((string)$row['title']);
            $feedTitle = trim((string)$row['feed_title']);
            $urlHash = (string)$row['url_hash'];

            $items[] = new WidgetItem(
                $title !== '' ? $title : $l->t('Untitled article'),
                $feedTitle !== '' ? $feedTitle : $l->t('Unknown feed'),
                $this->urlGenerator->linkToRouteAbsolute(
                    'news.page.indexview.itemid',
                    ['itemId' => $itemId]
                ),
                $this->urlGenerator->linkToRouteAbsolute(
                    'news.favicon.get',
                    ['feedUrlHash' => $urlHash]
                ),
                (string)$itemId
            );
        }

        $emptyMessage = $items === []
            ? $l->t('Star articles in News to save them here.')
            : '';
        return new WidgetItems($items, $emptyMessage, '');
    }

    public function getWidgetButtons(string $userId): array
    {
        $l = $this->l10nFactory->get('news');
        return [
            new WidgetButton(
                WidgetButton::TYPE_MORE,
                $this->urlGenerator->linkToRouteAbsolute('news.page.indexview.starred'),
                $l->t('View starred news')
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
