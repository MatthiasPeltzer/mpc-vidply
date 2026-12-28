<?php

declare(strict_types=1);

namespace Mpc\MpcVidply\DataProcessing;

use Mpc\MpcVidply\Enums\MediaType;
use Mpc\MpcVidply\Service\FileReferencePrefetcher;
use Mpc\MpcVidply\Service\FrontendLanguageResolver;
use Mpc\MpcVidply\Service\ListviewMediaResolver;
use Mpc\MpcVidply\Service\MediaCacheTagger;
use Mpc\MpcVidply\Service\MediaCardBuilder;
use Mpc\MpcVidply\Service\MediaCategoryResolver;
use Mpc\MpcVidply\Utility\RecordLanguage;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Site\Entity\SiteInterface;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\CMS\Frontend\ContentObject\DataProcessorInterface;

/**
 * DataProcessor for the VidPly Listview content element.
 *
 * Resolves the content element's child `tx_mpcvidply_listview_row` records and, for each row,
 * builds a lightweight "card" list for the template. Each card carries enough information to
 * render a poster/title/duration tile that links to the detail page via a route-enhanced URL.
 *
 * Row/media resolution is delegated to {@see ListviewMediaResolver} so the structured-data
 * builder ({@see \Mpc\MpcVidply\Service\VidPlyPageMediaResolver}) derives the same records.
 */
final class ListviewProcessor implements DataProcessorInterface
{
    private const LAYOUTS = ['grid', 'shelf'];

    private const CARD_STYLES = ['poster', 'poster_compact', 'landscape'];

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly ListviewMediaResolver $mediaResolver,
        private readonly MediaCategoryResolver $mediaCategoryResolver,
        private readonly FileReferencePrefetcher $fileReferencePrefetcher,
        private readonly MediaCardBuilder $cardBuilder,
        private readonly MediaCacheTagger $cacheTagger,
    ) {}

    /**
     * @param array<string, mixed> $contentObjectConfiguration
     * @param array<string, mixed> $processorConfiguration
     * @param array<string, mixed> $processedData
     * @return array<string, mixed>
     */
    public function process(
        ContentObjectRenderer $cObj,
        array $contentObjectConfiguration,
        array $processorConfiguration,
        array $processedData
    ): array {
        $data = $processedData['data'];
        $request = $cObj->getRequest();
        $this->cacheTagger->tagMedia($request);
        $languageId = FrontendLanguageResolver::resolveLanguageId($request, $data);

        $contentUid = (int)($data['uid'] ?? 0);
        $l10nParent = RecordLanguage::contentElementSourceUid($data);
        if ($l10nParent <= 0 && $languageId > 0 && $contentUid > 0) {
            $l10nParent = $this->resolveTranslationSourceUid($contentUid);
        }

        $detailPageUid = (int)($data['tx_mpcvidply_detail_page'] ?? 0);

        $rows = $this->mediaResolver->resolveRows($contentUid, $l10nParent, $languageId);

        $processedData['listview'] = [
            'uid' => $contentUid,
            'detailPageUid' => $detailPageUid,
            'rows' => $this->assembleRows($rows, $cObj, $languageId, $detailPageUid),
        ];

        return $processedData;
    }

    private function resolveTranslationSourceUid(int $contentUid): int
    {
        $qb = $this->connectionPool->getQueryBuilderForTable('tt_content');
        $parent = $qb
            ->select('l18n_parent')
            ->from('tt_content')
            ->where(
                $qb->expr()->eq('uid', $qb->createNamedParameter($contentUid, Connection::PARAM_INT)),
                $qb->expr()->eq('deleted', $qb->createNamedParameter(0, Connection::PARAM_INT))
            )
            ->setMaxResults(1)
            ->executeQuery()
            ->fetchOne();

        return is_numeric($parent) ? (int)$parent : 0;
    }

    /**
     * @param list<array<string, mixed>> $rows
     * @return list<array<string, mixed>>
     */
    private function assembleRows(array $rows, ContentObjectRenderer $cObj, int $languageId, int $detailPageUid): array
    {
        $site = $cObj->getRequest()->getAttribute('site');
        $site = $site instanceof SiteInterface ? $site : null;

        $out = [];
        foreach ($rows as $row) {
            $rowUid = (int)($row['uid'] ?? 0);
            if ($rowUid <= 0) {
                continue;
            }

            $mediaRecords = $this->mediaResolver->resolveMediaRecordsForRow($row, $languageId, $site);
            $cards = $this->buildCards($mediaRecords, $cObj, $detailPageUid, $languageId);
            $layout = $this->allowedValue($row['layout'] ?? null, self::LAYOUTS, 'shelf');

            $out[] = [
                'uid' => $rowUid,
                'headline' => (string)($row['headline'] ?? ''),
                'headlineLink' => $this->resolveHeadlineLink((string)($row['headline_link'] ?? ''), $cObj),
                'layout' => $layout,
                'cardStyle' => $this->allowedValue($row['card_style'] ?? null, self::CARD_STYLES, 'poster'),
                'selectionMode' => (string)($row['selection_mode'] ?? 'manual'),
                'sortBy' => (string)($row['sort_by'] ?? 'sorting'),
                'cards' => $cards,
                'cardsCount' => count($cards),
                ...$this->buildPagination($row, $layout, count($cards)),
                'domId' => 'mpc-vidply-row-' . $rowUid,
            ];
        }
        return $out;
    }

    /**
     * @param list<array<string, mixed>> $mediaRecords
     * @return list<array<string, mixed>>
     */
    private function buildCards(
        array $mediaRecords,
        ContentObjectRenderer $cObj,
        int $detailPageUid,
        int $languageId
    ): array {
        $posters = $this->fileReferencePrefetcher->prefetchPosters($mediaRecords);
        $categoryMap = $this->mediaCategoryResolver->fetchForMediaRecords($mediaRecords, $languageId);

        $cards = [];
        foreach ($mediaRecords as $media) {
            $uid = (int)($media['uid'] ?? 0);
            if ($uid <= 0) {
                continue;
            }
            $card = $this->cardBuilder->build($media, $posters[$uid] ?? null, $cObj, $detailPageUid, $languageId);
            $cards[] = $card + [
                'crdate' => (int)($media['crdate'] ?? 0),
                'description' => (string)($media['description'] ?? ''),
                'longDescription' => (string)($media['long_description'] ?? ''),
                'isExternal' => MediaType::tryFrom($card['mediaType'])?->isExternal() ?? false,
                'categories' => $this->mediaCategoryResolver->resolveForMedia($media, $categoryMap),
            ];
        }

        return $cards;
    }

    /**
     * Only grids paginate, and only when the cards do not fit on one page.
     *
     * @param array<string, mixed> $row
     * @return array{
     *     paginationEnabled: bool,
     *     paginationPerPage: int,
     *     paginationActive: bool,
     *     paginationTotalPages: int
     * }
     */
    private function buildPagination(array $row, string $layout, int $cardsCount): array
    {
        $perPage = max(1, min(200, (int)($row['pagination_per_page'] ?? 12)));
        $enabled = $layout === 'grid' && (int)($row['enable_pagination'] ?? 1) === 1;
        $active = $enabled && $cardsCount > $perPage;

        return [
            'paginationEnabled' => $enabled,
            'paginationPerPage' => $perPage,
            'paginationActive' => $active,
            'paginationTotalPages' => $active ? (int)ceil($cardsCount / $perPage) : 0,
        ];
    }

    /**
     * @param list<string> $allowed
     */
    private function allowedValue(mixed $value, array $allowed, string $default): string
    {
        $value = (string)($value ?? $default);

        return in_array($value, $allowed, true) ? $value : $default;
    }

    private function resolveHeadlineLink(string $value, ContentObjectRenderer $cObj): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }
        try {
            return (string)$cObj->typoLink_URL(['parameter' => $value]);
        } catch (\Throwable) {
            return '';
        }
    }
}
