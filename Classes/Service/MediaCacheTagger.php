<?php

declare(strict_types=1);

namespace Mpc\MpcVidply\Service;

use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Cache\CacheDataCollectorInterface;
use TYPO3\CMS\Core\Cache\CacheTag;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\DeletedRestriction;
use TYPO3\CMS\Core\Database\Query\Restriction\HiddenRestriction;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Connects cached pages with the records they show.
 *
 * Media records usually live in a storage folder, so saving one does not clear
 * the pages it is rendered on. DataHandler flushes the tag named after the
 * table on every change; the table-wide tag is used on purpose, because a tag
 * per uid would miss new records, new translations and records that become
 * visible again.
 */
final class MediaCacheTagger
{
    private const MEDIA_TABLE = 'tx_mpcvidply_media';
    private const PRIVACY_TABLE = 'tx_mpcvidply_privacy_settings';

    private readonly ConnectionPool $connectionPool;

    /**
     * Next visibility change per access time, so a page with several elements
     * needs one lookup.
     *
     * @var array<int, int|null>
     */
    private array $nextChangeByAccessTime = [];

    public function __construct(?ConnectionPool $connectionPool = null)
    {
        $this->connectionPool = $connectionPool ?? GeneralUtility::makeInstance(ConnectionPool::class);
    }

    /**
     * Tag the current page with the media table. The page expires at the latest
     * when the next media record starts or ends being visible.
     */
    public function tagMedia(ServerRequestInterface $request): void
    {
        $collector = $this->getCollector($request);
        if ($collector === null) {
            return;
        }

        $accessTime = (int)($GLOBALS['SIM_ACCESS_TIME'] ?? time());
        $nextChange = $this->findNextVisibilityChange($accessTime);
        $now = (int)($GLOBALS['EXEC_TIME'] ?? $accessTime);

        $collector->addCacheTags(
            $nextChange === null
                ? new CacheTag(self::MEDIA_TABLE)
                : new CacheTag(self::MEDIA_TABLE, max(1, $nextChange - $now))
        );
    }

    /**
     * Tag the current page with the privacy layer settings table.
     */
    public function tagPrivacySettings(ServerRequestInterface $request): void
    {
        $this->getCollector($request)?->addCacheTags(new CacheTag(self::PRIVACY_TABLE));
    }

    private function getCollector(ServerRequestInterface $request): ?CacheDataCollectorInterface
    {
        $collector = $request->getAttribute('frontend.cache.collector');

        return $collector instanceof CacheDataCollectorInterface ? $collector : null;
    }

    private function findNextVisibilityChange(int $accessTime): ?int
    {
        if (array_key_exists($accessTime, $this->nextChangeByAccessTime)) {
            return $this->nextChangeByAccessTime[$accessTime];
        }

        $candidates = array_filter(
            [
                $this->findNextTimestamp('starttime', $accessTime),
                $this->findNextTimestamp('endtime', $accessTime),
            ],
            static fn (int $timestamp): bool => $timestamp > 0
        );

        return $this->nextChangeByAccessTime[$accessTime] = $candidates === [] ? null : min($candidates);
    }

    private function findNextTimestamp(string $field, int $accessTime): int
    {
        $qb = $this->connectionPool->getQueryBuilderForTable(self::MEDIA_TABLE);
        $qb->getRestrictions()
            ->removeAll()
            ->add(GeneralUtility::makeInstance(DeletedRestriction::class))
            ->add(GeneralUtility::makeInstance(HiddenRestriction::class));

        return (int)$qb
            ->selectLiteral($qb->expr()->min($field))
            ->from(self::MEDIA_TABLE)
            ->where($qb->expr()->gt($field, $qb->createNamedParameter($accessTime, Connection::PARAM_INT)))
            ->executeQuery()
            ->fetchOne();
    }
}
