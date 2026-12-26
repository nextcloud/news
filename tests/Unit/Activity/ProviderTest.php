<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\News\Tests\Unit\Activity;

use OCA\News\Activity\Provider;
use OCP\Activity\Exceptions\UnknownActivityException;
use OCP\Activity\IEvent;
use OCP\Activity\IManager;
use OCP\IL10N;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;
use PHPUnit\Framework\TestCase;

class ProviderTest extends TestCase
{
    private Provider $provider;

    protected function setUp(): void
    {
        $l10n = $this->createMock(IL10N::class);
        $l10n->method('t')->willReturnCallback(
            static fn (string $text): string => $text
        );

        $languageFactory = $this->createMock(IFactory::class);
        $languageFactory->method('get')->willReturn($l10n);

        $url = $this->createMock(IURLGenerator::class);
        $url->method('imagePath')->willReturn('/apps/news/img/app-dark.svg');
        $url->method('getAbsoluteURL')->willReturnArgument(0);

        $activityManager = $this->createMock(IManager::class);
        $activityManager->method('getRequirePNG')->willReturn(false);

        $this->provider = new Provider($languageFactory, $url, $activityManager);
    }

    public function testFeedAdded(): void
    {
        $event = $this->createEvent(Provider::FEED_ADDED, [
            'feedName' => 'Example Feed',
        ]);

        $event->expects($this->once())
            ->method('setIcon')
            ->willReturnSelf();
        $event->expects($this->once())
            ->method('setRichSubject')
            ->with('You added the feed {feed}', $this->callback(
                static fn (array $parameters): bool =>
                    $parameters['feed']['name'] === 'Example Feed'
            ))
            ->willReturnSelf();

        $this->provider->parse('en', $event);
    }

    public function testFeedMovedToRoot(): void
    {
        $event = $this->createEvent(Provider::FEED_MOVED, [
            'feedName' => 'Example Feed',
            'fromFolder' => 12,
            'fromFolderName' => 'Technology',
            'toFolder' => null,
            'toFolderName' => null,
        ]);

        $event->expects($this->once())
            ->method('setIcon')
            ->willReturnSelf();
        $event->expects($this->once())
            ->method('setRichSubject')
            ->with(
                'You moved the feed {feed} from {fromFolder} to All feeds',
                $this->callback(
                    static fn (array $parameters): bool =>
                        $parameters['fromFolder']['name'] === 'Technology'
                        && !isset($parameters['toFolder'])
                )
            )
            ->willReturnSelf();

        $this->provider->parse('en', $event);
    }

    public function testUnknownSubject(): void
    {
        $event = $this->createEvent('unknown', []);

        $this->expectException(UnknownActivityException::class);
        $this->provider->parse('en', $event);
    }

    private function createEvent(string $subject, array $subjectParameters): IEvent
    {
        $event = $this->createMock(IEvent::class);
        $event->method('getApp')->willReturn('news');
        $event->method('getSubject')->willReturn($subject);
        $event->method('getSubjectParameters')->willReturn($subjectParameters);
        $event->method('getObjectId')->willReturn(42);
        $event->method('getObjectName')->willReturn('Example Feed');
        return $event;
    }
}
