<?php

declare(strict_types=1);

namespace Mpc\MpcVidply\Utility;

/**
 * Finds the default-language record behind a translated database row.
 */
final class RecordLanguage
{
    /**
     * Uid of the default-language record: relations, detail links and category
     * assignments all use it, also when the row itself is a translation.
     *
     * @param array<string, mixed> $record Row of a table using `l10n_parent`
     */
    public static function defaultUid(array $record): int
    {
        $parent = (int)($record['l10n_parent'] ?? 0);

        return $parent > 0 ? $parent : (int)($record['uid'] ?? 0);
    }

    /**
     * Uid of the content element a translated one was created from, or 0.
     *
     * `tt_content` uses `l18n_parent` in the database; `l10n_parent` is a legacy
     * alias in some rows.
     *
     * @param array<string, mixed> $contentElement
     */
    public static function contentElementSourceUid(array $contentElement): int
    {
        return (int)($contentElement['l18n_parent'] ?? $contentElement['l10n_parent'] ?? 0);
    }
}
