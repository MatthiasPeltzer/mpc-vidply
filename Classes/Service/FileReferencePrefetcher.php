<?php

declare(strict_types=1);

namespace Mpc\MpcVidply\Service;

use Mpc\MpcVidply\Utility\RecordLanguage;
use TYPO3\CMS\Core\Context\Context;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Database\Query\Restriction\FrontendRestrictionContainer;
use TYPO3\CMS\Core\Resource\Exception\ResourceDoesNotExistException;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\ResourceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;

/**
 * Batch-loads `sys_file_reference` rows for a set of media records.
 *
 * Resolving references one media record at a time turns every playlist, listview
 * and backend preview into an N+1 query, so all callers share this single lookup.
 */
final class FileReferencePrefetcher
{
    private const TABLE = 'sys_file_reference';

    private const FOREIGN_TABLE = 'tx_mpcvidply_media';

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly ResourceFactory $resourceFactory,
        private readonly Context $context,
    ) {}

    /**
     * @param list<int> $mediaUids
     * @param list<string> $fieldNames
     * @param bool $includeEmptyDefaults Seed every requested uid/field with an empty
     *                                   list, so callers can tell "prefetched, none
     *                                   found" apart from "never prefetched".
     * @return array<int, array<string, list<FileReference>>>
     */
    public function prefetch(array $mediaUids, array $fieldNames, bool $includeEmptyDefaults = false): array
    {
        $result = [];
        if ($mediaUids === [] || $fieldNames === []) {
            return $result;
        }

        $queryBuilder = $this->connectionPool->getQueryBuilderForTable(self::TABLE);
        $queryBuilder->setRestrictions(GeneralUtility::makeInstance(FrontendRestrictionContainer::class));

        $rows = $queryBuilder
            ->select('*')
            ->from(self::TABLE)
            ->where(
                $queryBuilder->expr()->eq(
                    'tablenames',
                    $queryBuilder->createNamedParameter(self::FOREIGN_TABLE)
                ),
                $queryBuilder->expr()->in(
                    'fieldname',
                    $queryBuilder->createNamedParameter($fieldNames, Connection::PARAM_STR_ARRAY)
                ),
                $queryBuilder->expr()->in(
                    'uid_foreign',
                    $queryBuilder->createNamedParameter($mediaUids, Connection::PARAM_INT_ARRAY)
                )
            )
            ->orderBy('uid_foreign', 'ASC')
            ->addOrderBy('fieldname', 'ASC')
            ->addOrderBy('sorting_foreign', 'ASC')
            ->executeQuery()
            ->fetchAllAssociative();

        // In the live workspace the fetched rows are final, so they are handed
        // to FAL directly instead of being queried again one by one. Workspace
        // previews still go through FAL to get the version overlay.
        $isLiveWorkspace = $this->isLiveWorkspace();

        foreach ($rows as $row) {
            $uid = (int)($row['uid'] ?? 0);
            $uidForeign = (int)($row['uid_foreign'] ?? 0);
            $fieldName = (string)($row['fieldname'] ?? '');
            if ($uid <= 0 || $uidForeign <= 0 || $fieldName === '') {
                continue;
            }

            try {
                $fileReference = $this->resourceFactory->getFileReferenceObject($uid, $isLiveWorkspace ? $row : []);
            } catch (ResourceDoesNotExistException) {
                continue;
            }

            $result[$uidForeign][$fieldName] ??= [];
            $result[$uidForeign][$fieldName][] = $fileReference;
        }

        if ($includeEmptyDefaults) {
            foreach ($mediaUids as $mediaUid) {
                $result[$mediaUid] ??= [];
                foreach ($fieldNames as $fieldName) {
                    $result[$mediaUid][$fieldName] ??= [];
                }
            }
        }

        return $result;
    }

    private function isLiveWorkspace(): bool
    {
        try {
            return (int)$this->context->getPropertyFromAspect('workspace', 'id', 0) === 0;
        } catch (\Throwable) {
            return true;
        }
    }

    /**
     * @param list<int> $mediaUids
     * @return array<int, list<FileReference>> Only media records that actually have references
     */
    public function prefetchField(array $mediaUids, string $fieldName): array
    {
        $result = [];
        foreach ($this->prefetch($mediaUids, [$fieldName]) as $mediaUid => $byField) {
            $references = $byField[$fieldName] ?? [];
            if ($references !== []) {
                $result[$mediaUid] = $references;
            }
        }

        return $result;
    }

    /**
     * The poster of every media record. Translations without a poster of their
     * own use the one of the default-language record.
     *
     * @param array<array<string, mixed>> $mediaRecords
     * @return array<int, FileReference> Indexed by the uid of the given record
     */
    public function prefetchPosters(array $mediaRecords): array
    {
        $mediaUids = [];
        foreach ($mediaRecords as $media) {
            $mediaUids[] = (int)($media['uid'] ?? 0);
            $mediaUids[] = RecordLanguage::defaultUid($media);
        }
        $mediaUids = array_values(array_unique(array_filter($mediaUids, static fn (int $uid): bool => $uid > 0)));
        $references = $this->prefetchField($mediaUids, 'poster');

        $posters = [];
        foreach ($mediaRecords as $media) {
            $uid = (int)($media['uid'] ?? 0);
            $poster = $references[$uid][0] ?? $references[RecordLanguage::defaultUid($media)][0] ?? null;
            if ($poster !== null) {
                $posters[$uid] = $poster;
            }
        }

        return $posters;
    }
}
