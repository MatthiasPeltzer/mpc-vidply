<?php

declare(strict_types=1);

namespace Mpc\MpcVidply\Tests\Unit\Utility;

use Mpc\MpcVidply\Form\Element\MediaUrlImportElement;
use Mpc\MpcVidply\Utility\BackendLabel;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Localization\LanguageService;

#[CoversClass(BackendLabel::class)]
final class BackendLabelTest extends TestCase
{
    private const EXTENSION_PATH = __DIR__ . '/../../../';

    protected function tearDown(): void
    {
        unset($GLOBALS['LANG']);
        parent::tearDown();
    }

    #[Test]
    public function usesTheDefaultWithoutABackendLanguage(): void
    {
        self::assertSame('File "a.srt"', BackendLabel::translate('any.key', 'File "%1$s"', 'a.srt'));
        self::assertSame('100 %', BackendLabel::translate('any.key', '100 %'));
    }

    #[Test]
    public function usesTheTranslationOfTheBackendUser(): void
    {
        $languageService = self::createStub(LanguageService::class);
        $languageService->method('sL')->willReturn('Datei "%1$s"');
        $GLOBALS['LANG'] = $languageService;

        self::assertSame('Datei "a.srt"', BackendLabel::translate('any.key', 'File "%1$s"', 'a.srt'));
    }

    #[Test]
    public function defaultsInTheCodeMatchTheLanguageFiles(): void
    {
        $english = $this->readLabels('locallang_be.xlf', 'source');
        $german = $this->readLabels('de.locallang_be.xlf', 'target');
        $checked = 0;

        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(
            self::EXTENSION_PATH . 'Classes',
            \FilesystemIterator::SKIP_DOTS
        ));
        foreach ($files as $file) {
            preg_match_all(
                "/BackendLabel::translate\\(\\s*'([^']+)',\\s*'((?:[^'\\\\\\\\]|\\\\\\\\.)*)'/",
                (string)file_get_contents((string)$file),
                $matches,
                PREG_SET_ORDER
            );
            foreach ($matches as [, $key, $default]) {
                self::assertSame(stripslashes($default), $english[$key] ?? null, $key);
                self::assertNotSame('', $german[$key] ?? '', $key);
                ++$checked;
            }
        }

        self::assertGreaterThan(30, $checked);
    }

    #[Test]
    public function importScriptOnlyUsesLabelsTheFormElementProvides(): void
    {
        $script = (string)file_get_contents(self::EXTENSION_PATH . 'Resources/Public/JavaScript/Backend/media-url-import.js');
        preg_match_all("/label\\(wrap, '([^']+)'\\)/", $script, $matches);
        $used = array_values(array_unique($matches[1]));
        $provided = (new \ReflectionClassConstant(MediaUrlImportElement::class, 'SCRIPT_LABELS'))->getValue();
        $english = $this->readLabels('locallang_be.xlf', 'source');
        $german = $this->readLabels('de.locallang_be.xlf', 'target');

        self::assertIsArray($provided);
        self::assertEqualsCanonicalizing($provided, $used);
        foreach ($used as $key) {
            self::assertNotSame('', $english['mediaUrlImport.js.' . $key] ?? '', $key);
            self::assertNotSame('', $german['mediaUrlImport.js.' . $key] ?? '', $key);
        }
    }

    /**
     * @return array<string, string>
     */
    private function readLabels(string $fileName, string $element): array
    {
        $xml = simplexml_load_file(self::EXTENSION_PATH . 'Resources/Private/Language/' . $fileName);
        self::assertNotFalse($xml);

        $labels = [];
        foreach ($xml->file->body->{'trans-unit'} as $unit) {
            $labels[(string)$unit['id']] = (string)$unit->{$element};
        }

        return $labels;
    }
}
