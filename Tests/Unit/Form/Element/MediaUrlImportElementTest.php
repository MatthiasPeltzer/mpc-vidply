<?php

declare(strict_types=1);

namespace Mpc\MpcVidply\Tests\Unit\Form\Element;

use Mpc\MpcVidply\Form\Element\MediaUrlImportElement;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Localization\LanguageService;

#[CoversClass(MediaUrlImportElement::class)]
final class MediaUrlImportElementTest extends TestCase
{
    protected function tearDown(): void
    {
        unset($GLOBALS['LANG']);
        parent::tearDown();
    }

    #[Test]
    public function passesTranslatedLabelsToTheImportScript(): void
    {
        $languageService = self::createStub(LanguageService::class);
        $languageService->method('sL')->willReturnCallback(
            static fn (string $key): string => 'Größe "' . substr($key, (int)strrpos($key, '.') + 1) . '" & <mehr>'
        );
        $GLOBALS['LANG'] = $languageService;

        $subject = new MediaUrlImportElement();
        $subject->setData([
            'databaseRow' => ['uid' => 5, 'pid' => 1, 'media_type' => 'video'],
            'fieldName' => 'media_url_import',
            'parameterArray' => ['itemFormElName' => 'data[tx_mpcvidply_media][5][media_url_import]'],
        ]);

        self::assertSame(1, preg_match('/data-labels="([^"]*)"/', $subject->render()['html'], $matches));
        $labels = json_decode(htmlspecialchars_decode($matches[1]), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame('Größe "importing" & <mehr>', $labels['importing']);
    }
}
