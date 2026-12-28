<?php

declare(strict_types=1);

namespace Mpc\MpcVidply\Backend\Preview;

use Mpc\MpcVidply\Service\FileReferencePrefetcher;
use Mpc\MpcVidply\Service\ListviewMediaResolver;
use Mpc\MpcVidply\Utility\RecordLanguage;
use TYPO3\CMS\Backend\Preview\StandardContentPreviewRenderer;
use TYPO3\CMS\Backend\Utility\BackendUtility;
use TYPO3\CMS\Backend\View\BackendLayout\Grid\GridColumnItem;
use TYPO3\CMS\Core\Database\Connection;
use TYPO3\CMS\Core\Database\ConnectionPool;
use TYPO3\CMS\Core\Localization\LanguageService;
use TYPO3\CMS\Core\Resource\FileReference;

final class ListviewPreviewRenderer extends StandardContentPreviewRenderer
{
    private const LLL = 'LLL:EXT:mpc_vidply/Resources/Private/Language/locallang_be.xlf:';

    private const PREVIEW_MAX_ITEMS_PER_ROW = 36;

    public function __construct(
        private readonly ConnectionPool $connectionPool,
        private readonly ListviewMediaResolver $mediaResolver,
        private readonly FileReferencePrefetcher $fileReferencePrefetcher,
    ) {}

    public function renderPageModulePreviewContent(GridColumnItem $item): string
    {
        $record = $this->withTranslationFields(ContentElementPreviewRecord::fromGridColumnItem($item));
        $languageId = (int)($record['sys_language_uid'] ?? 0);

        $rows = $this->mediaResolver->resolveRows(
            (int)($record['uid'] ?? 0),
            RecordLanguage::contentElementSourceUid($record),
            $languageId
        );

        $html = '<div class="mpc-vidply-listview-preview w-100 mt-2">';
        if ($rows === []) {
            $html .= $this->renderEmptyState();
        } else {
            $summary = sprintf(
                $this->label('preview.listview.summary', '%d listview row(s) configured'),
                count($rows)
            );
            $html .= '<div class="d-block w-100 small fw-bold mb-2">' . htmlspecialchars($summary) . '</div>';
            foreach ($rows as $row) {
                $html .= $this->renderRow($row, $languageId);
            }
        }
        $html .= $this->renderDetailPageNotice(
            $this->resolveDetailPageUid($record['tx_mpcvidply_detail_page'] ?? null)
        );
        $html .= '</div>';

        return $html;
    }

    /**
     * The grid / Record payload can omit l18n_parent. Without it we only query
     * parentid = uid and miss rows that hang off the translation source, so the
     * preview falsely shows "no rows". Always merge DB.
     *
     * @param array<string, mixed> $record
     * @return array<string, mixed>
     */
    private function withTranslationFields(array $record): array
    {
        $contentUid = (int)($record['uid'] ?? 0);
        if ($contentUid <= 0) {
            return $record;
        }

        // Comma-separated field list: TYPO3 13.4 getRecord() accepts string only;
        // array support was added in TYPO3 14 (see BackendUtility::getRecord).
        $row = BackendUtility::getRecord('tt_content', $contentUid, 'uid,l18n_parent,sys_language_uid');

        return is_array($row) ? array_replace($record, $row) : $record;
    }

    private function renderEmptyState(): string
    {
        $warning = $this->label('preview.listview.empty', 'No listview rows configured yet');
        $hint = $this->label('preview.listview.empty.hint', 'Add at least one row to this listview element');

        return '<div class="callout callout-warning"><div class="callout-body">'
            . '<strong>' . htmlspecialchars($warning) . '</strong><br>'
            . '<small class="text-muted">' . htmlspecialchars($hint) . '</small>'
            . '</div></div>';
    }

    /**
     * @param array<string, mixed> $row
     */
    private function renderRow(array $row, int $languageId): string
    {
        $headline = trim((string)($row['headline'] ?? ''));
        $selectionMode = (string)($row['selection_mode'] ?? 'manual');
        $itemCount = $this->countItems($this->mediaResolver->resolveRelationRowUid($row), $selectionMode);
        $mediaRecords = $this->loadMediaForListviewRow($row, $languageId);

        $layoutLabel = ($row['layout'] ?? 'shelf') === 'grid'
            ? $this->label('preview.listview.layout.grid', 'Grid')
            : $this->label('preview.listview.layout.shelf', 'Shelf');
        $selectionLabel = $selectionMode === 'category'
            ? $this->label('preview.listview.selection.category', 'By category')
            : $this->label('preview.listview.selection.manual', 'Manual');

        $html = '<div class="callout callout-default mpc-vidply-listview-row w-100 my-1 p-2">';
        $html .= '<div class="container-fluid px-0">';
        $html .= '<div class="row g-0 gy-2">';

        $html .= '<div class="col-12">';
        $html .= '<div class="mpc-vidply-listview-row__headline w-100">';
        $html .= '<strong>' . htmlspecialchars($headline !== '' ? $headline : 'Untitled row') . '</strong>';
        $html .= '</div></div>';

        $html .= '<div class="col-12">';
        $html .= '<div class="mpc-vidply-listview-row__media w-100">';
        $html .= $this->renderMediaTiles($mediaRecords);
        $html .= '</div></div>';

        $html .= '<div class="col-12">';
        $html .= '<div class="mpc-vidply-listview-row__meta w-100 lh-sm">';
        $html .= '<span class="badge text-bg-info">' . htmlspecialchars($layoutLabel) . '</span>';
        $html .= ' <span class="badge text-bg-secondary ms-1">' . htmlspecialchars($selectionLabel) . '</span>';
        $html .= ' <span class="text-muted small ms-1">(' . $itemCount . ' items)</span>';
        $html .= $this->renderRowHint($selectionMode, $itemCount, count($mediaRecords));
        $html .= '</div></div>';

        $html .= '</div></div></div>';

        return $html;
    }

    private function renderDetailPageNotice(int $detailPageUid): string
    {
        if ($detailPageUid > 0) {
            $label = sprintf($this->label('preview.listview.detail_page', 'Detail page: PID %d'), $detailPageUid);

            return '<p class="small text-muted w-100 mb-0 mt-2">' . htmlspecialchars($label) . '</p>';
        }

        $warning = $this->label(
            'preview.listview.detail_page.missing',
            'No detail page selected — card links will not be generated'
        );

        return '<div class="callout callout-warning w-100 mt-2"><div class="callout-body">'
            . '<small class="text-body-secondary">' . htmlspecialchars($warning) . '</small></div></div>';
    }

    private function countItems(int $rowUid, string $selectionMode): int
    {
        if ($rowUid <= 0) {
            return 0;
        }
        if ($selectionMode === 'category') {
            $qb = $this->connectionPool->getQueryBuilderForTable('sys_category_record_mm');
            $count = $qb
                ->count('uid_local')
                ->from('sys_category_record_mm')
                ->where(
                    $qb->expr()->eq('tablenames', $qb->createNamedParameter('tx_mpcvidply_listview_row')),
                    $qb->expr()->eq('fieldname', $qb->createNamedParameter('categories')),
                    $qb->expr()->eq('uid_foreign', $qb->createNamedParameter($rowUid, Connection::PARAM_INT))
                )
                ->executeQuery()
                ->fetchOne();
            return (int)$count;
        }

        $qb = $this->connectionPool->getQueryBuilderForTable('tx_mpcvidply_listview_row_media_mm');
        $count = $qb
            ->count('uid_foreign')
            ->from('tx_mpcvidply_listview_row_media_mm')
            ->where(
                $qb->expr()->eq('uid_local', $qb->createNamedParameter($rowUid, Connection::PARAM_INT))
            )
            ->executeQuery()
            ->fetchOne();
        return (int)$count;
    }

    /**
     * @param list<array<string, mixed>> $mediaRecords
     */
    private function renderMediaTiles(array $mediaRecords): string
    {
        if ($mediaRecords === []) {
            return '<div class="row g-0 mx-0 w-100"><div class="col-12 small text-muted">'
                . htmlspecialchars($this->label('preview.listview.row_items_empty', 'No items in this row'))
                . '</div></div>';
        }

        $posters = $this->fileReferencePrefetcher->prefetchPosters($mediaRecords);

        $html = '<div class="mpc-vidply-listview-row-items row g-2 mx-0 w-100 align-items-start justify-content-start">';
        foreach ($mediaRecords as $media) {
            $uid = (int)($media['uid'] ?? 0);
            if ($uid > 0) {
                $html .= $this->renderMediaTile($uid, (string)($media['title'] ?? ''), $posters[$uid] ?? null);
            }
        }
        $html .= '</div>';

        return $html;
    }

    private function renderMediaTile(int $uid, string $title, ?FileReference $poster): string
    {
        $imageUrl = $poster !== null ? $this->resolvePosterUrl($poster) : null;

        $html = '<div class="col-auto">';
        $html .= '<div class="mpc-vidply-listview-tile text-center" style="width:6.25rem;max-width:100%;">';
        if ($imageUrl !== null) {
            $alt = trim((string)$poster?->getAlternative());
            $html .= '<div class="w-100 rounded-1 overflow-hidden bg-light" style="height:3.5rem;">';
            $html .= '<img class="w-100 h-100 object-fit-cover" src="' . htmlspecialchars($imageUrl) . '" alt="'
                . htmlspecialchars($alt !== '' ? $alt : $title) . '" loading="lazy" width="100" height="56" />';
            $html .= '</div>';
        } else {
            $html .= '<div class="d-flex w-100 align-items-center justify-content-center small text-muted'
                . ' bg-light rounded-1" style="height:3.5rem;">'
                . htmlspecialchars($title !== '' ? mb_substr($title, 0, 1) : '—') . '</div>';
        }
        $html .= '<div class="w-100 small text-break mt-1 lh-sm">'
            . htmlspecialchars($title !== '' ? $title : '#' . $uid) . '</div>';
        $html .= '</div></div>';

        return $html;
    }

    private function resolvePosterUrl(FileReference $poster): ?string
    {
        try {
            return PosterThumbnail::resolveUrl($poster);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * Truncation / cap note placed after the media area with the other row meta.
     */
    private function renderRowHint(string $selectionMode, int $itemCount, int $shownCount): string
    {
        if ($selectionMode === 'manual') {
            if ($itemCount <= $shownCount) {
                return '';
            }
            $hint = sprintf(
                $this->label('preview.listview.row_items_truncated', '%1$d of %2$d items shown'),
                $shownCount,
                $itemCount
            );
        } else {
            if ($shownCount < self::PREVIEW_MAX_ITEMS_PER_ROW) {
                return '';
            }
            $hint = sprintf(
                $this->label('preview.listview.row_items_capped', 'Preview shows at most %d items per row'),
                self::PREVIEW_MAX_ITEMS_PER_ROW
            );
        }

        return '<div class="d-block w-100 small text-muted mt-1">' . htmlspecialchars($hint) . '</div>';
    }

    /**
     * Resolves the same media set as the frontend listview for one row, capped for backend preview.
     *
     * @param array<string, mixed> $row
     * @return list<array<string, mixed>>
     */
    private function loadMediaForListviewRow(array $row, int $languageId): array
    {
        $limitConfig = max(1, (int)($row['limit_items'] ?? 12));
        $limit = min(self::PREVIEW_MAX_ITEMS_PER_ROW, $limitConfig);
        $mediaRecords = $this->mediaResolver->resolveMediaRecordsForRow($row, $languageId);

        return array_slice($mediaRecords, 0, $limit);
    }

    /**
     * Normalize the `tx_mpcvidply_detail_page` field value which can arrive as:
     *  - int (legacy DB row array)
     *  - numeric string like "42" (old-style CSV / single group value)
     *  - `LazyRecordCollection` / iterable of Record objects (TYPO3 14 Record API)
     *  - Record / RecordInterface object (single relation)
     */
    private function resolveDetailPageUid(mixed $value): int
    {
        if (is_iterable($value)) {
            // The field holds a single page, so the first entry is the one.
            foreach ($value as $entry) {
                return $this->resolvePageUid($entry);
            }
            return 0;
        }

        return $this->resolvePageUid($value);
    }

    private function resolvePageUid(mixed $page): int
    {
        return match (true) {
            is_object($page) => method_exists($page, 'getUid') ? (int)$page->getUid() : 0,
            is_array($page) => (int)($page['uid'] ?? 0),
            // The cast reads the first uid of a list like "42,43".
            is_scalar($page) => (int)$page,
            default => 0,
        };
    }

    /**
     * Backend label with an English fallback.
     */
    private function label(string $key, string $fallback): string
    {
        return $this->getLanguageService()->sL(self::LLL . $key) ?: $fallback;
    }

    protected function getLanguageService(): LanguageService
    {
        return $GLOBALS['LANG'];
    }
}
