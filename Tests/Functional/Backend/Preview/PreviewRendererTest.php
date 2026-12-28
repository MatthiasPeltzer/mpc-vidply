<?php

declare(strict_types=1);

namespace Mpc\MpcVidply\Tests\Functional\Backend\Preview;

use Mpc\MpcVidply\Backend\Preview\ListviewPreviewRenderer;
use Mpc\MpcVidply\Backend\Preview\VidPlyPreviewRenderer;
use Mpc\MpcVidply\Tests\Functional\AttachesPostersTrait;
use Mpc\MpcVidply\Tests\Functional\MpcVidplyFunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Backend\View\BackendLayout\Grid\GridColumnItem;
use TYPO3\CMS\Core\Domain\RecordInterface;
use TYPO3\CMS\Core\Information\Typo3Version;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;

/**
 * Pins the page module previews of the player and the listview.
 */
final class PreviewRendererTest extends MpcVidplyFunctionalTestCase
{
    use AttachesPostersTrait;

    protected array $testExtensionsToLoad = ['mpc/mpc-vidply'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../../Fixtures/MediaCards.csv');
        $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->create('default');

        $storage = $this->createStorage();
        $this->attachPoster($storage, 901, 103, 'first.png', 'First poster');
        $this->attachPoster($storage, 902, 104, 'second.png', '');
        $this->attachPoster($storage, 903, 114, 'zweites.png', 'Zweites Poster');
    }

    #[Test]
    public function listviewPreviewShowsRowsWithTheirMedia(): void
    {
        $html = $this->renderListview(['uid' => 201, 'tx_mpcvidply_detail_page' => 3]);

        self::assertStringContainsString('2 listview row(s) configured', $html);
        self::assertStringContainsString('<strong>Newest</strong>', $html);
        self::assertStringContainsString('<strong>Selected</strong>', $html);
        self::assertStringContainsString('<span class="badge text-bg-info">Grid</span>', $html);
        self::assertStringContainsString('<span class="badge text-bg-info">Shelf</span>', $html);
        self::assertStringContainsString('(1 items)', $html);
        self::assertStringContainsString('(2 items)', $html);
        self::assertMatchesRegularExpression('/src="[^"]*first\.png[^"]*" alt="First poster"/', $html);
        self::assertMatchesRegularExpression('/src="[^"]*second\.png[^"]*" alt="Second clip"/', $html);
        self::assertMatchesRegularExpression('/bg-light rounded-1" style="height:3.5rem;">T<\/div>/', $html);
        self::assertStringContainsString('PID 3', $html);
    }

    #[Test]
    public function translatedListviewPreviewShowsTranslatedMedia(): void
    {
        $html = $this->renderListview(['uid' => 202, 'tx_mpcvidply_detail_page' => 3]);

        self::assertStringContainsString('<strong>Neueste</strong>', $html);
        // No poster of its own: the default-language poster is shown, as on the website.
        self::assertMatchesRegularExpression('/src="[^"]*first\.png[^"]*" alt="First poster"/', $html);
        self::assertStringContainsString('Erster Clip', $html);
        self::assertMatchesRegularExpression('/src="[^"]*zweites\.png[^"]*" alt="Zweites Poster"/', $html);
    }

    #[Test]
    public function listviewPreviewWarnsAboutMissingRowsAndDetailPage(): void
    {
        $html = $this->renderListview(['uid' => 999, 'tx_mpcvidply_detail_page' => 0]);

        self::assertStringNotContainsString('listview row(s) configured', $html);
        self::assertSame(2, substr_count($html, 'callout callout-warning'));
    }

    /**
     * @return iterable<string, array{mixed, int}>
     */
    public static function detailPageValueProvider(): iterable
    {
        $record = new class () {
            public function getUid(): int
            {
                return 7;
            }
        };

        yield 'null' => [null, 0];
        yield 'empty string' => ['', 0];
        yield 'false' => [false, 0];
        yield 'integer' => [7, 7];
        yield 'numeric string' => ['7', 7];
        yield 'uid list' => ['7,8', 7];
        yield 'record' => [$record, 7];
        yield 'collection of records' => [new \ArrayIterator([$record]), 7];
        yield 'collection of rows' => [new \ArrayIterator([['uid' => 7]]), 7];
        yield 'collection of uids' => [new \ArrayIterator(['7']), 7];
        yield 'empty collection' => [new \ArrayIterator([]), 0];
        yield 'list of records' => [[$record], 7];
        yield 'list of rows' => [[['uid' => 7]], 7];
        yield 'list of uids' => [['7'], 7];
        yield 'empty list' => [[], 0];
        yield 'other object' => [new \stdClass(), 0];
    }

    #[Test]
    #[DataProvider('detailPageValueProvider')]
    public function listviewPreviewReadsTheDetailPageFromEveryRecordFormat(mixed $value, int $expected): void
    {
        $html = $this->renderListview(['uid' => 999, 'tx_mpcvidply_detail_page' => $value]);

        self::assertSame($expected > 0, str_contains($html, 'PID ' . $expected));
    }

    #[Test]
    public function playerPreviewShowsPlaylistItems(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_mpcvidply_content_media_mm');
        foreach ([103 => 1, 105 => 2] as $mediaUid => $sorting) {
            $connection->insert(
                'tx_mpcvidply_content_media_mm',
                ['uid_local' => 500, 'uid_foreign' => $mediaUid, 'sorting' => $sorting]
            );
        }

        $html = $this->render(VidPlyPreviewRenderer::class, ['uid' => 500]);

        self::assertStringContainsString('Playlist with 2 items', $html);
        self::assertMatchesRegularExpression('/src="[^"]*first\.png[^"]*" alt="Poster for &quot;First clip&quot;"/', $html);
        self::assertStringContainsString('– First artist', $html);
        self::assertStringContainsString('>AUDIO</span>', $html);
        self::assertSame(1, substr_count($html, 'role="presentation"'));
    }

    #[Test]
    public function playerPreviewWarnsAboutMissingMedia(): void
    {
        $html = $this->render(VidPlyPreviewRenderer::class, ['uid' => 999]);

        self::assertStringContainsString('callout callout-warning', $html);
    }

    /**
     * @param array<string, mixed> $row
     */
    private function renderListview(array $row): string
    {
        return $this->render(ListviewPreviewRenderer::class, $row);
    }

    /**
     * @param class-string<ListviewPreviewRenderer|VidPlyPreviewRenderer> $className
     * @param array<string, mixed> $row
     */
    private function render(string $className, array $row): string
    {
        $record = $row;
        // TYPO3 14 hands a record object to the preview, TYPO3 13 the plain row.
        if ((new Typo3Version())->getMajorVersion() >= 14) {
            $record = $this->createMock(RecordInterface::class);
            $record->method('toArray')->willReturn($row);
        }
        $item = $this->createMock(GridColumnItem::class);
        $item->method('getRecord')->willReturn($record);

        return $this->get($className)->renderPageModulePreviewContent($item);
    }
}
