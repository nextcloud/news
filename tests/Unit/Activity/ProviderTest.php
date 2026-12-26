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
    private IURLGenerator $url;
    private IManager $activityManager;

    protected function setUp(): void
    {
        $l10n = $this->createMock(IL10N::class);
        $l10n->method('t')->willReturnCallback(
            static fn (string $text): string => $text
        );

        $languageFactory = $this->createMock(IFactory::class);
        $languageFactory->method('get')->willReturn($l10n);

        $this->url = $this->createMock(IURLGenerator::class);
        $this->url->method('getAbsoluteURL')->willReturnArgument(0);

        $this->activityManager = $this->createMock(IManager::class);
        $this->activityManager->method('getRequirePNG')->willReturn(false);

        $this->url->method('imagePath')->willReturn('/apps/news/img/app-dark.svg');
        $this->provider = new Provider($languageFactory, $this->url, $this->activityManager);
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

    public function testFeedDeleted(): void
    {
        $event = $this->createEvent(Provider::FEED_DELETED, [
            'feedName' => 'Example Feed',
        ]);

        $event->expects($this->once())
            ->method('setRichSubject')
            ->with('You deleted the feed {feed}', $this->callback(
                static fn (array $parameters): bool =>
                    $parameters['feed']['name'] === 'Example Feed'
                    && $parameters['feed']['id'] === '42'
            ))
            ->willReturnSelf();

        $this->provider->parse('en', $event);
    }

    public function testFeedMovedToFolder(): void
    {
        $event = $this->createEvent(Provider::FEED_MOVED, [
            'feedName' => 'Example Feed',
            'fromFolder' => null,
            'toFolder' => 12,
            'toFolderName' => 'Technology',
        ]);

        $event->expects($this->once())
            ->method('setRichSubject')
            ->with(
                'You moved the feed {feed} to {toFolder}',
                $this->callback(
                    static fn (array $parameters): bool =>
                        $parameters['toFolder']['name'] === 'Technology'
                        && $parameters['toFolder']['id'] === '12'
                        && !isset($parameters['fromFolder'])
                )
            )
            ->willReturnSelf();

        $this->provider->parse('en', $event);
    }

    public function testFeedMovedBetweenFolders(): void
    {
        $event = $this->createEvent(Provider::FEED_MOVED, [
            'feedName' => 'Example Feed',
            'fromFolder' => 12,
            'toFolder' => 34,
            'fromFolderName' => null,
            'toFolderName' => null,
        ]);

        $event->expects($this->once())
            ->method('setRichSubject')
            ->with(
                'You moved the feed {feed} from {fromFolder} to {toFolder}',
                $this->callback(
                    static fn (array $parameters): bool =>
                        $parameters['fromFolder']['name'] === '12'
                        && $parameters['toFolder']['name'] === '34'
                )
            )
            ->willReturnSelf();

        $this->provider->parse('en', $event);
    }

    public function testUnknownApp(): void
    {
        $event = $this->createEvent(Provider::FEED_ADDED, [], 'other');

        $this->expectException(UnknownActivityException::class);
        $this->expectExceptionMessage('Unknown app');
        $this->provider->parse('en', $event);
    }

    public function testPngIcon(): void
    {
        $languageFactory = $this->createMock(IFactory::class);
        $languageFactory->method('get')->willReturnCallback(
            fn (): IL10N => $this->createMock(IL10N::class)
        );
        $activityManager = $this->createMock(IManager::class);
        $activityManager->method('getRequirePNG')->willReturn(true);
        $url = $this->createMock(IURLGenerator::class);
        $url->expects($this->once())
            ->method('imagePath')
            ->with('news', 'app-128.png')
            ->willReturn('/apps/news/img/app-128.png');
        $url->method('getAbsoluteURL')->willReturn('/absolute/app-128.png');

        $provider = new Provider($languageFactory, $url, $activityManager);
        $event = $this->createEvent(Provider::FEED_ADDED, []);
        $event->expects($this->once())
            ->method('setIcon')
            ->with('/absolute/app-128.png')
            ->willReturnSelf();

        $provider->parse('en', $event);
    }

    public function testUnknownSubject(): void
    {
        $event = $this->createEvent('unknown', []);

        $this->expectException(UnknownActivityException::class);
        $this->provider->parse('en', $event);
    }

    private function createEvent(string $subject, array $subjectParameters, string $app = 'news'): IEvent
    {
        $event = $this->createMock(IEvent::class);
        $event->method('getApp')->willReturn($app);
        $event->method('getSubject')->willReturn($subject);
        $event->method('getSubjectParameters')->willReturn($subjectParameters);
        $event->method('getObjectId')->willReturn(42);
        $event->method('getObjectName')->willReturn('Example Feed');
        return $event;
    }
}
