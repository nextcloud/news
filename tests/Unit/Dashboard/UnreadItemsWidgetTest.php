<?php

namespace OCA\News\Dashboard;

use OCA\News\Db\ItemMapperV2;
use OCP\Dashboard\Model\WidgetButton;
use OCP\IDateTimeFormatter;
use OCP\IL10N;
use OCP\IURLGenerator;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class UnreadItemsWidgetTest extends TestCase
{
    /**
     * @var MockObject|ItemMapperV2
     */
    private $itemMapper;

    /**
     * @var MockObject|IURLGenerator
     */
    private $generator;

    /**
     * @var UnreadItemsWidget
     */
    private $class;

    protected function setUp(): void
    {
        $l10n = $this->getMockBuilder(IL10N::class)
            ->disableOriginalConstructor()
            ->getMock();
        $l10n->method('t')->willReturnArgument(0);

        $formatter = $this->getMockBuilder(IDateTimeFormatter::class)
            ->disableOriginalConstructor()
            ->getMock();
        $formatter->method('formatTimeSpan')->willReturn('2 hours ago');

        $this->generator = $this->getMockBuilder(IURLGenerator::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->generator->method('linkToRouteAbsolute')
            ->willReturnCallback(fn (string $route, array $params = []) =>
                'https://cloud.example/' . $route . '/' . implode('/', $params));

        $this->itemMapper = $this->getMockBuilder(ItemMapperV2::class)
            ->disableOriginalConstructor()
            ->getMock();

        $this->class = new UnreadItemsWidget(
            $l10n,
            $this->generator,
            $formatter,
            $this->itemMapper
        );
    }

    private function row(array $values = []): array
    {
        return $values + [
            'id' => '12',
            'title' => 'Newest',
            'pub_date' => '1790000000',
            'feed_title' => 'Swedroid',
            'url_hash' => 'abc',
        ];
    }

    public function testGetId()
    {
        $this->assertSame('news-unread-articles', $this->class->getId());
    }

    public function testGetItems()
    {
        $this->itemMapper->expects($this->once())
            ->method('findUnreadForDashboard')
            ->with('user', 0, 7)
            ->willReturn([$this->row(), $this->row(['id' => '11', 'feed_title' => 'SweClockers'])]);

        $items = array_map(fn ($item) => $item->jsonSerialize(), $this->class->getItems('user'));

        $this->assertCount(2, $items);
        $this->assertSame([
            'subtitle' => 'Swedroid · 2 hours ago',
            'title' => 'Newest',
            'link' => 'https://cloud.example/news.page.indexview.itemid/12',
            'iconUrl' => 'https://cloud.example/news.favicon.get/abc',
            'overlayIconUrl' => '',
            'sinceId' => '12',
        ], $items[0]);
        $this->assertSame('SweClockers · 2 hours ago', $items[1]['subtitle']);
    }

    public function testGetItemsSince()
    {
        $this->itemMapper->expects($this->once())
            ->method('findUnreadForDashboard')
            ->with('user', 11, 3)
            ->willReturn([]);

        $this->assertSame([], $this->class->getItems('user', '11', 3));
    }

    public function testGetItemsWithMissingValues()
    {
        $this->itemMapper->method('findUnreadForDashboard')
            ->willReturn([$this->row(['title' => ' ', 'feed_title' => null, 'pub_date' => null])]);

        $item = $this->class->getItems('user')[0]->jsonSerialize();

        $this->assertSame('Untitled article', $item['title']);
        $this->assertSame('', $item['subtitle']);
    }

    public function testGetWidgetButtons()
    {
        $buttons = $this->class->getWidgetButtons('user');

        $this->assertCount(1, $buttons);
        $this->assertSame(WidgetButton::TYPE_MORE, $buttons[0]->getType());
        $this->assertSame('https://cloud.example/news.page.indexview.unread/', $buttons[0]->getLink());
    }
}
