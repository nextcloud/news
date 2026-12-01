<?php
declare(strict_types=1);

namespace OCA\News\Command\Debug;

use OCA\News\Service\FeedServiceV2;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class FeedDiagnose extends Command
{
    public function __construct(
        private readonly FeedServiceV2 $feedService
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('news:feed:diagnose')
            ->setDescription('Compare the current feed with stored items without changing the database')
            ->addArgument('user-id', InputArgument::REQUIRED, 'User who owns the feed')
            ->addArgument('feed-id', InputArgument::REQUIRED, 'Feed ID')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Ignore the stored conditional request header')
            ->addOption('json', null, InputOption::VALUE_NONE, 'Output machine-readable JSON')
            ->addOption('limit', 'l', InputOption::VALUE_REQUIRED, 'Maximum number of item rows to print', 50);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $userId = (string) $input->getArgument('user-id');
        $feedId = $input->getArgument('feed-id');
        $limit = $input->getOption('limit');
        $feedIdText = (string) $feedId;
        $limitText = (string) $limit;
        $validatedFeedId = preg_match('/^[1-9][0-9]*$/', $feedIdText) === 1
            ? filter_var($feedIdText, FILTER_VALIDATE_INT)
            : false;
        $validatedLimit = preg_match('/^(0|[1-9][0-9]*)$/', $limitText) === 1
            ? filter_var($limitText, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]])
            : false;

        if ($validatedFeedId === false) {
            $output->writeln('<error>Feed ID must be a positive integer.</error>');
            return Command::INVALID;
        }
        if ($validatedLimit === false) {
            $output->writeln('<error>Limit must be zero or a positive integer.</error>');
            return Command::INVALID;
        }

        try {
            $feed = $this->feedService->find($userId, $validatedFeedId);
            $diagnosis = $this->feedService->diagnose($feed, (bool) $input->getOption('force'));
        } catch (\Exception $exception) {
            $output->writeln('<error>Could not diagnose feed ' . $feedId . ': '
                . $this->removeUrlUserInfo($exception->getMessage()) . '</error>');
            return Command::FAILURE;
        }

        foreach (['url', 'location'] as $field) {
            if (isset($diagnosis[$field])) {
                $diagnosis[$field] = $this->removeUrlUserInfo($diagnosis[$field]);
            }
        }
        foreach ($diagnosis['items'] as &$item) {
            foreach (['url', 'guid'] as $field) {
                if (isset($item[$field])) {
                    $item[$field] = $this->removeUrlUserInfo($item[$field]);
                }
            }
        }
        unset($item);

        $diagnosis['truncatedItems'] = max(0, count($diagnosis['items']) - $validatedLimit);
        $diagnosis['items'] = array_slice($diagnosis['items'], 0, $validatedLimit);

        if ((bool) $input->getOption('json')) {
            $output->writeln(
                json_encode($diagnosis, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES),
                OutputInterface::OUTPUT_RAW
            );
            return Command::SUCCESS;
        }

        $output->writeln('Feed ' . $diagnosis['feedId'] . ': ' . $diagnosis['url']);
        $output->writeln('Status: ' . $diagnosis['status']);
        $output->writeln(sprintf(
            'HTTP Last-Modified: stored %s, fetched %s',
            $diagnosis['storedHttpLastModified'] ?? 'none',
            $diagnosis['fetchedHttpLastModified'] ?? 'none'
        ));
        $counts = $diagnosis['counts'];
        $output->writeln(sprintf(
            'Summary: %d inserted, %d updated, %d unchanged, %d filtered',
            $counts['inserted'],
            $counts['updated'],
            $counts['unchanged'],
            $counts['filtered']
        ));

        foreach ($diagnosis['items'] as $item) {
            $previousUnread = $item['previousUnread'] === null
                ? 'not stored'
                : ($item['previousUnread'] === true ? 'yes' : 'no');
            $output->writeln(sprintf(
                '[%s] %s | GUID %s | published %s | unread %s (previous %s, fetched %s) | changed %s',
                $item['action'],
                $item['title'] ?? '(no title)',
                $item['guidHash'],
                $item['pubDate'] ?? 'unknown',
                $item['unread'] === true ? 'yes' : 'no',
                $previousUnread,
                $item['fetchedUnread'] === true ? 'yes' : 'no',
                $item['changedFields'] === [] ? 'none' : implode(', ', $item['changedFields'])
            ));
            if ($item['url'] !== null) {
                $output->writeln('  URL: ' . $item['url']);
            }
            if ($item['storedFingerprint'] !== $item['fetchedFingerprint']) {
                $output->writeln(sprintf(
                    '  Fingerprint: stored %s, fetched %s',
                    $item['storedFingerprint'] ?? 'none',
                    $item['fetchedFingerprint'] ?? 'none'
                ));
            }
        }
        if ($diagnosis['truncatedItems'] > 0) {
            $output->writeln(sprintf(
                '%d additional item(s) omitted; use --limit to increase the output limit.',
                $diagnosis['truncatedItems']
            ));
        }
        if ($diagnosis['status'] === 'not-modified') {
            $output->writeln('The server returned no modified feed. Use --force to bypass conditional requests.');
        }

        return Command::SUCCESS;
    }

    private function removeUrlUserInfo(mixed $url): mixed
    {
        if (!is_string($url)) {
            return $url;
        }

        return preg_replace(
            '~([a-z][a-z0-9+.-]*://)[^/@\s<>"]*@~i',
            '$1',
            $url
        ) ?? $url;
    }
}
