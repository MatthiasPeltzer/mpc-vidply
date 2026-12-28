<?php

declare(strict_types=1);

namespace Mpc\MpcVidply\Utility;

use TYPO3\CMS\Core\Localization\LanguageService;

/**
 * Translated backend messages of `locallang_be.xlf`. The English default is
 * used where no backend language is available, e.g. on the command line.
 */
final class BackendLabel
{
    private const FILE = 'LLL:EXT:mpc_vidply/Resources/Private/Language/locallang_be.xlf:';

    public static function translate(string $key, string $default, string|int ...$arguments): string
    {
        $languageService = $GLOBALS['LANG'] ?? null;
        $label = $languageService instanceof LanguageService ? $languageService->sL(self::FILE . $key) : '';
        $label = $label !== '' ? $label : $default;

        return $arguments !== [] ? vsprintf($label, array_values($arguments)) : $label;
    }
}
