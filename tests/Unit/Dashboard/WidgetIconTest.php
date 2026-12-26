<?php

namespace OCA\News\Tests\Unit\Dashboard;

use OCA\News\Dashboard\StarredItemsWidget;
use OCA\News\Dashboard\UnreadFeedsWidget;
use OCA\News\Db\FeedMapperV2;
use OCA\News\Db\ItemMapperV2;
use OCP\Config\IUserConfig;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;

class WidgetIconTest extends TestCase
{
    public function testIconUrlFollowsTheAppFolder(): void
    {
        $generator = $this->createMock(IURLGenerator::class);
        $generator->method('imagePath')
            ->with('news', 'app-dark.svg')
            ->willReturn('/custom_apps/news/img/app-dark.svg');
        $generator->method('getAbsoluteURL')
            ->willReturnCallback(fn (string $url) => 'https://cloud.example' . $url);
        $l10nFactory = $this->createMock(IFactory::class);

        $widgets = [
            new StarredItemsWidget($this->createMock(ItemMapperV2::class), $generator, $l10nFactory),
            new UnreadFeedsWidget(
                $this->createMock(FeedMapperV2::class),
                $this->createMock(IUserConfig::class),
                $generator,
                $l10nFactory
            ),
        ];

        foreach ($widgets as $widget) {
            $this->assertSame(
                'https://cloud.example/custom_apps/news/img/app-dark.svg',
                $widget->getIconUrl()
            );
        }
    }
}
