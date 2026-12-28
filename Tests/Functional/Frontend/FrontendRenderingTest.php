<?php

declare(strict_types=1);

namespace Mpc\MpcVidply\Tests\Functional\Frontend;

use Mpc\MpcVidply\Tests\Functional\MpcVidplyFunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\Backend\Typo3DatabaseBackend;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Core\DataHandling\DataHandler;
use TYPO3\CMS\Core\Localization\LanguageServiceFactory;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Frontend\Page\CacheHashCalculator;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

/**
 * Renders the content elements through the real frontend, with the page cache
 * switched on and two sites that share a category and a media slug.
 */
final class FrontendRenderingTest extends MpcVidplyFunctionalTestCase
{
    protected array $testExtensionsToLoad = ['mpc/mpc-vidply'];

    protected array $configurationToUseInTestInstance = [
        'SYS' => [
            'caching' => [
                'cacheConfigurations' => [
                    // The testing framework disables this cache by default.
                    'pages' => ['backend' => Typo3DatabaseBackend::class],
                ],
            ],
        ],
    ];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/FrontendTwoSites.csv');

        foreach (['alpha' => 1, 'beta' => 11] as $identifier => $rootPageId) {
            $this->get(SiteWriter::class)->write($identifier, [
                'rootPageId' => $rootPageId,
                'base' => 'https://' . $identifier . '.example/',
                'languages' => [
                    [
                        'title' => 'English',
                        'enabled' => true,
                        'languageId' => 0,
                        'base' => '/',
                        'locale' => 'en_US.UTF-8',
                    ],
                ],
            ]);
            $this->setUpFrontendRootPage($rootPageId, [
                'constants' => ['EXT:mpc_vidply/Configuration/TypoScript/constants.typoscript'],
                'setup' => [
                    'EXT:mpc_vidply/Configuration/TypoScript/setup.typoscript',
                    'EXT:mpc_vidply/Tests/Functional/Fixtures/Frontend.typoscript',
                ],
            ]);
        }
    }

    #[Test]
    public function cachedListviewShowsTheNewTitleAfterAMediaRecordWasSaved(): void
    {
        self::assertStringContainsString('Alpha second clip', $this->render('https://alpha.example/list'));

        $this->saveMedia(104, ['title' => 'Renamed clip']);

        $html = $this->render('https://alpha.example/list');
        self::assertStringContainsString('Renamed clip', $html);
        self::assertStringNotContainsString('Alpha second clip', $html);
    }

    #[Test]
    public function cachedNotFoundDetailPageShowsMediaOnceItBecomesVisible(): void
    {
        $this->saveMedia(104, ['hidden' => 1]);
        $url = $this->detailUrl('alpha', 3, 'alpha-only');
        self::assertStringContainsString('mpc-vidply-detail--not-found', $this->render($url));

        $this->saveMedia(104, ['hidden' => 0]);

        self::assertStringContainsString('Alpha second clip', $this->render($url));
    }

    #[Test]
    public function onlyPagesWithMediaAreFlushedByAMediaChange(): void
    {
        $this->render('https://alpha.example/list');
        $this->render('https://alpha.example/plain');

        self::assertSame(1, $this->countCachedPages(2));
        self::assertSame(1, $this->countCachedPages(5));

        $this->saveMedia(104, ['title' => 'Renamed clip']);

        self::assertSame(0, $this->countCachedPages(2));
        self::assertSame(1, $this->countCachedPages(5));
    }

    /**
     * @return iterable<string, array{string, int, string}>
     */
    public static function sharedSlugProvider(): iterable
    {
        yield 'alpha' => ['alpha', 3, 'Alpha shared clip'];
        yield 'beta' => ['beta', 13, 'Beta shared clip'];
    }

    #[Test]
    #[DataProvider('sharedSlugProvider')]
    public function detailPageShowsTheRecordOfItsOwnSiteForASharedSlug(string $site, int $pageId, string $title): void
    {
        self::assertStringContainsString(
            '<h1 class="mpc-vidply-detail__title">' . $title . '</h1>',
            $this->render($this->detailUrl($site, $pageId, 'shared-clip'))
        );
    }

    #[Test]
    public function categoryShelfIsFilledWithMediaOfItsOwnSite(): void
    {
        $html = $this->render('https://alpha.example/list');

        self::assertStringContainsString('Alpha shared clip', $html);
        self::assertStringContainsString('Alpha second clip', $html);
        self::assertStringNotContainsString('Beta', $html);
    }

    #[Test]
    public function relatedMediaBelongToTheSameSite(): void
    {
        $html = $this->render($this->detailUrl('alpha', 3, 'shared-clip'));

        self::assertStringContainsString('Alpha second clip', $html);
        self::assertStringNotContainsString('Beta', $html);
    }

    private function render(string $url): string
    {
        $response = $this->executeFrontendSubRequest(new InternalRequest($url));
        self::assertSame(200, $response->getStatusCode());

        return (string)$response->getBody();
    }

    private function detailUrl(string $site, int $pageId, string $slug): string
    {
        $query = 'media=' . $slug;
        $cacheHash = $this->get(CacheHashCalculator::class)->generateForParameters('&id=' . $pageId . '&' . $query);

        return 'https://' . $site . '.example/detail?' . $query . '&cHash=' . $cacheHash;
    }

    /**
     * @param array<string, int|string> $fields
     */
    private function saveMedia(int $uid, array $fields): void
    {
        if (!isset($GLOBALS['BE_USER'])) {
            $backendUser = $this->setUpBackendUser(1);
            $GLOBALS['LANG'] = $this->get(LanguageServiceFactory::class)->createFromUserPreferences($backendUser);
        }

        $dataHandler = GeneralUtility::makeInstance(DataHandler::class);
        $dataHandler->start(['tx_mpcvidply_media' => [$uid => $fields]], []);
        $dataHandler->process_datamap();
        self::assertSame([], $dataHandler->errorLog);
    }

    private function countCachedPages(int $pageId): int
    {
        return $this->getConnectionPool()
            ->getConnectionForTable('cache_pages_tags')
            ->count('*', 'cache_pages_tags', ['tag' => 'pageId_' . $pageId]);
    }
}
