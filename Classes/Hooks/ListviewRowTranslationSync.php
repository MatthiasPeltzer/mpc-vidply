<?php

declare(strict_types=1);

namespace Mpc\MpcVidply\Hooks;

use Mpc\MpcVidply\Service\ListviewRowLocalizationService;

/**
 * Creates and maintains localized `tx_mpcvidply_listview_row` records when a
 * listview content element or one of its translations is saved or localized.
 *
 * Without localized child rows, TYPO3's inline field on a translated CE keeps
 * showing the default-language headlines and the frontend cannot overlay them.
 */
final class ListviewRowTranslationSync extends AbstractContentTranslationSyncHook
{
    private const CTYPE = 'mpc_vidply_listview';

    public function __construct(
        private readonly ListviewRowLocalizationService $localizationService,
    ) {}

    protected function getContentType(): string
    {
        return self::CTYPE;
    }

    protected function syncTranslation(int $sourceUid, int $translationUid, int $languageId): void
    {
        $this->localizationService->ensureLocalizedRowsForTranslation($sourceUid, $translationUid, $languageId);
    }
}
