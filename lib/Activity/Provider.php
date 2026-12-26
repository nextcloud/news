<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Nextcloud contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\News\Activity;

use OCP\Activity\Exceptions\UnknownActivityException;
use OCP\Activity\IEvent;
use OCP\Activity\IManager;
use OCP\Activity\IProvider;
use OCP\IURLGenerator;
use OCP\L10N\IFactory;

class Provider implements IProvider
{
    public const FEED_ADDED = 'feed_added';
    public const FEED_DELETED = 'feed_deleted';
    public const FEED_MOVED = 'feed_moved';

    public function __construct(
        private IFactory $languageFactory,
        private IURLGenerator $url,
        private IManager $activityManager,
    ) {
    }

    #[\Override]
    public function parse($language, IEvent $event, ?IEvent $previousEvent = null): IEvent
    {
        if ($event->getApp() !== 'news') {
            throw new UnknownActivityException('Unknown app');
        }

        $l = $this->languageFactory->get('news', $language);
        $parameters = $this->getParameters($event);

        $this->setNewsIcon($event);

        switch ($event->getSubject()) {
            case self::FEED_ADDED:
                $event->setRichSubject($l->t('You added the feed {feed}'), $parameters);
                break;
            case self::FEED_DELETED:
                $event->setRichSubject($l->t('You deleted the feed {feed}'), $parameters);
                break;
            case self::FEED_MOVED:
                $subjectParameters = $event->getSubjectParameters();
                if ($subjectParameters['fromFolder'] === null) {
                    $event->setRichSubject(
                        $l->t('You moved the feed {feed} to {toFolder}'),
                        $parameters
                    );
                } elseif ($subjectParameters['toFolder'] === null) {
                    $event->setRichSubject(
                        $l->t('You moved the feed {feed} from {fromFolder} to All feeds'),
                        $parameters
                    );
                } else {
                    $event->setRichSubject(
                        $l->t('You moved the feed {feed} from {fromFolder} to {toFolder}'),
                        $parameters
                    );
                }
                break;
            default:
                throw new UnknownActivityException('Unknown subject');
        }

        return $event;
    }

    private function getParameters(IEvent $event): array
    {
        $subjectParameters = $event->getSubjectParameters();

        $parameters = [
            'feed' => [
                'type' => 'highlight',
                'id' => (string) $event->getObjectId(),
                'name' => $subjectParameters['feedName'] ?? $event->getObjectName(),
            ],
        ];

        if (array_key_exists('fromFolder', $subjectParameters)
            && $subjectParameters['fromFolder'] !== null
        ) {
            $parameters['fromFolder'] = [
                'type' => 'highlight',
                'id' => (string) $subjectParameters['fromFolder'],
                'name' => $subjectParameters['fromFolderName'] ?? (string) $subjectParameters['fromFolder'],
            ];
        }

        if (array_key_exists('toFolder', $subjectParameters)
            && $subjectParameters['toFolder'] !== null
        ) {
            $parameters['toFolder'] = [
                'type' => 'highlight',
                'id' => (string) $subjectParameters['toFolder'],
                'name' => $subjectParameters['toFolderName'] ?? (string) $subjectParameters['toFolder'],
            ];
        }

        return $parameters;
    }

    private function setNewsIcon(IEvent $event): void
    {
        if ($this->activityManager->getRequirePNG()) {
            $icon = $this->url->imagePath('news', 'app-128.png');
        } else {
            $icon = $this->url->imagePath('news', 'app-dark.svg');
        }

        $event->setIcon($this->url->getAbsoluteURL($icon));
    }
}
