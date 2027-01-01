<?php
declare(strict_types=1);

namespace OCA\News\Dashboard;

use OCA\News\AppInfo\Application;
use OCA\News\Db\ItemMapperV2;
use OCP\Dashboard\IAPIWidget;
use OCP\Dashboard\IButtonWidget;
use OCP\Dashboard\IIconWidget;
use OCP\Dashboard\IOptionWidget;
use OCP\Dashboard\Model\WidgetButton;
use OCP\Dashboard\Model\WidgetItem;
use OCP\Dashboard\Model\WidgetOptions;
use OCP\IDateTimeFormatter;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\Util;

/**
 * Dashboard widget listing the newest unread articles
 *
 * Implements the v1 item API on purpose: the dashboard renders v2 widgets
 * with its generic one line list and never runs a widget's own script.
 *
 * @package OCA\News\Dashboard
 */
class UnreadItemsWidget implements IAPIWidget, IButtonWidget, IIconWidget, IOptionWidget
{
    public function __construct(
        private readonly IL10N $l10n,
        private readonly IURLGenerator $urlGenerator,
        private readonly IDateTimeFormatter $dateTimeFormatter,
        private readonly ItemMapperV2 $itemMapper,
    ) {
    }

    public function getId(): string
    {
        return 'news-unread-articles';
    }

    public function getTitle(): string
    {
        return $this->l10n->t('Unread articles');
    }

    public function getOrder(): int
    {
        return 50;
    }

    public function getIconClass(): string
    {
        return 'icon-news';
    }

    public function getIconUrl(): string
    {
        return $this->urlGenerator->getAbsoluteURL(
            $this->urlGenerator->imagePath(Application::NAME, 'app-dark.svg')
        );
    }

    public function getUrl(): ?string
    {
        return $this->urlGenerator->linkToRouteAbsolute('news.page.indexview.unread');
    }

    public function load(): void
    {
        // Draws the items itself so titles can wrap to two lines; the
        // dashboard's generic item list keeps every line to one line
        Util::addScript(Application::NAME, 'news-dashboard');
        Util::addStyle(Application::NAME, 'dashboard');
    }

    public function getWidgetOptions(): WidgetOptions
    {
        return new WidgetOptions(false);
    }

    public function getWidgetButtons(string $userId): array
    {
        return [
            new WidgetButton(
                WidgetButton::TYPE_MORE,
                $this->urlGenerator->linkToRouteAbsolute('news.page.indexview.unread'),
                $this->l10n->t('Show all unread articles')
            ),
        ];
    }

    /**
     * @return WidgetItem[]
     */
    public function getItems(string $userId, ?string $since = null, int $limit = 7): array
    {
        $widgetItems = [];
        foreach ($this->itemMapper->findUnreadForDashboard($userId, (int) $since, $limit) as $row) {
            $title = trim((string) $row['title']);
            $widgetItems[] = new WidgetItem(
                $title !== '' ? $title : $this->l10n->t('Untitled article'),
                $this->subtitle(trim((string) $row['feed_title']), (int) $row['pub_date']),
                $this->urlGenerator->linkToRouteAbsolute(
                    'news.page.indexview.itemid',
                    ['itemId' => (int) $row['id']]
                ),
                $this->urlGenerator->linkToRouteAbsolute(
                    'news.favicon.get',
                    ['feedUrlHash' => (string) $row['url_hash']]
                ),
                (string) $row['id']
            );
        }

        return $widgetItems;
    }

    private function subtitle(string $feedTitle, int $pubDate): string
    {
        $parts = [];
        if ($feedTitle !== '') {
            $parts[] = $feedTitle;
        }
        if ($pubDate > 0) {
            $parts[] = $this->dateTimeFormatter->formatTimeSpan($pubDate);
        }
        return implode(' · ', $parts);
    }
}
