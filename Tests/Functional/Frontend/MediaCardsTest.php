<?php

declare(strict_types=1);

namespace Mpc\MpcVidply\Tests\Functional\Frontend;

use Mpc\MpcVidply\Tests\Functional\AttachesPostersTrait;
use Mpc\MpcVidply\Tests\Functional\MpcVidplyFunctionalTestCase;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Configuration\SiteWriter;
use TYPO3\CMS\Frontend\Page\CacheHashCalculator;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

/**
 * Pins the card data the listview and the related media of the detail view hand
 * to their templates, in the default language and in a translation.
 */
final class MediaCardsTest extends MpcVidplyFunctionalTestCase
{
    use AttachesPostersTrait;

    private const POSTER_FIRST = 901;
    private const POSTER_SECOND = 902;
    private const POSTER_SECOND_TRANSLATED = 903;

    protected array $testExtensionsToLoad = ['mpc/mpc-vidply'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->importCSVDataSet(__DIR__ . '/../Fixtures/MediaCards.csv');

        $this->get(SiteWriter::class)->write('cards', [
            'rootPageId' => 1,
            'base' => 'https://cards.example/',
            'languages' => [
                [
                    'title' => 'English',
                    'enabled' => true,
                    'languageId' => 0,
                    'base' => '/',
                    'locale' => 'en_US.UTF-8',
                ],
                [
                    'title' => 'German',
                    'enabled' => true,
                    'languageId' => 1,
                    'base' => '/de/',
                    'locale' => 'de_DE.UTF-8',
                    'fallbackType' => 'fallback',
                    'fallbacks' => '0',
                ],
            ],
        ]);

        // The translation of the first clip has no poster of its own, the third
        // clip has none in any language.
        $storage = $this->createStorage();
        $this->attachPoster($storage, self::POSTER_FIRST, 103, 'first.png', 'First poster');
        $this->attachPoster($storage, self::POSTER_SECOND, 104, 'second.png', '');
        $this->attachPoster($storage, self::POSTER_SECOND_TRANSLATED, 114, 'zweites.png', 'Zweites Poster');
    }

    #[Test]
    public function listviewHandsRowsAndCardsToTheTemplate(): void
    {
        $listview = $this->renderJson('https://cards.example/list');

        self::assertSame(201, $listview['uid']);
        self::assertSame(3, $listview['detailPageUid']);
        self::assertCount(2, $listview['rows']);

        [$grid, $shelf] = $listview['rows'];
        $first = $this->firstCard() + [
            'crdate' => 30,
            'description' => 'First description',
            'longDescription' => '<p>First text</p>',
            'isExternal' => false,
            'categories' => [['uid' => 50, 'title' => 'Music']],
        ];
        $second = $this->secondCard() + [
            'crdate' => 20,
            'description' => 'Second description',
            'longDescription' => '',
            'isExternal' => true,
            'categories' => [['uid' => 50, 'title' => 'Music']],
        ];
        $third = $this->thirdCard('/detail') + [
            'crdate' => 10,
            'description' => '',
            'longDescription' => '',
            'isExternal' => false,
            'categories' => [['uid' => 50, 'title' => 'Music']],
        ];

        $this->assertSameData([
            'uid' => 20,
            'headline' => 'Newest',
            'headlineLink' => '/detail',
            'layout' => 'grid',
            'cardStyle' => 'landscape',
            'selectionMode' => 'category',
            'sortBy' => 'crdate_desc',
            'cards' => [$first, $second, $third],
            'cardsCount' => 3,
            'paginationEnabled' => true,
            'paginationPerPage' => 2,
            'paginationActive' => true,
            'paginationTotalPages' => 2,
            'domId' => 'mpc-vidply-row-20',
        ], $grid);

        // Unknown layouts and card styles fall back, and a shelf never paginates.
        $this->assertSameData([
            'uid' => 21,
            'headline' => 'Selected',
            'headlineLink' => '',
            'layout' => 'shelf',
            'cardStyle' => 'poster',
            'selectionMode' => 'manual',
            'sortBy' => 'sorting',
            'cards' => [$third, $first],
            'cardsCount' => 2,
            'paginationEnabled' => false,
            'paginationPerPage' => 1,
            'paginationActive' => false,
            'paginationTotalPages' => 0,
            'domId' => 'mpc-vidply-row-21',
        ], $shelf);
    }

    #[Test]
    public function translatedListviewFallsBackToTheDefaultLanguagePoster(): void
    {
        $listview = $this->renderJson('https://cards.example/de/liste');

        self::assertCount(2, $listview['rows']);
        $grid = $listview['rows'][0];
        self::assertSame(30, $grid['uid']);
        self::assertSame('Neueste', $grid['headline']);

        $categories = [['uid' => 51, 'title' => 'Musik']];
        $this->assertSameData([
            $this->translatedFirstCard() + [
                'crdate' => 30,
                'description' => 'Erste Beschreibung',
                'longDescription' => '<p>Erster Text</p>',
                'isExternal' => false,
                'categories' => $categories,
            ],
            $this->translatedSecondCard() + [
                'crdate' => 20,
                'description' => '',
                'longDescription' => '',
                'isExternal' => true,
                'categories' => $categories,
            ],
            $this->thirdCard('/de/detailseite') + [
                'crdate' => 10,
                'description' => '',
                'longDescription' => '',
                'isExternal' => false,
                'categories' => $categories,
            ],
        ], $grid['cards']);
    }

    #[Test]
    public function detailHandsRelatedCardsWithoutListviewOnlyFieldsToTheTemplate(): void
    {
        $detail = $this->renderJson($this->detailUrl('/detail', '105'));

        self::assertTrue($detail['found']);
        self::assertNull($detail['poster']);
        self::assertSame([['uid' => 50, 'title' => 'Music']], $detail['categories']);
        $this->assertSameData([$this->firstCard(), $this->secondCard()], $detail['related']);
    }

    #[Test]
    public function translatedDetailFallsBackToTheDefaultLanguagePoster(): void
    {
        $detail = $this->renderJson($this->detailUrl('/de/detailseite', '103'));

        self::assertSame(113, $detail['mediaUid']);
        self::assertSame('Erster Clip', $detail['title']);
        self::assertStringContainsString('first.png', $detail['poster']);
        self::assertSame($detail['poster'], $detail['ogImage']);
        $this->assertSameData(
            [$this->translatedSecondCard(), $this->thirdCard('/de/detailseite')],
            $detail['related']
        );

        $detail = $this->renderJson($this->detailUrl('/de/detailseite', '105'));
        $this->assertSameData(
            [$this->translatedFirstCard(), $this->translatedSecondCard()],
            $detail['related']
        );
    }

    #[Test]
    public function onlyListviewCardsShowCategoryChips(): void
    {
        $this->setUpTypoScript();

        self::assertStringContainsString('mpc-vidply-card__category-chip', $this->render('https://cards.example/list'));

        $detail = $this->render($this->detailUrl('/detail', '105'));
        self::assertStringContainsString('First clip', $detail);
        self::assertStringNotContainsString('mpc-vidply-card__category-chip', $detail);
    }

    /**
     * @return array<string, mixed>
     */
    private function firstCard(): array
    {
        return [
            'uid' => 103,
            'title' => 'First clip',
            'artist' => 'First artist',
            'duration' => 65,
            'durationFormatted' => '1:05',
            'slug' => 'first-clip',
            'mediaType' => 'video',
            'posterReferenceUid' => self::POSTER_FIRST,
            'poster' => 'first.png',
            'posterAlt' => 'First poster',
            'detailUrl' => '/detail?media=103',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function secondCard(): array
    {
        return [
            'uid' => 104,
            'title' => 'Second clip',
            'artist' => 'Second artist',
            'duration' => 3725,
            'durationFormatted' => '1:02:05',
            'slug' => 'second-clip',
            'mediaType' => 'youtube',
            'posterReferenceUid' => self::POSTER_SECOND,
            'poster' => 'second.png',
            'posterAlt' => 'Second clip',
            'detailUrl' => '/detail?media=104',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function thirdCard(string $detailPath): array
    {
        return [
            'uid' => 105,
            'title' => 'Third clip',
            'artist' => '',
            'duration' => 0,
            'durationFormatted' => '',
            'slug' => 'third-clip',
            'mediaType' => 'audio',
            'posterReferenceUid' => null,
            'poster' => null,
            'posterAlt' => 'Third clip',
            'detailUrl' => $detailPath . '?media=105',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function translatedFirstCard(): array
    {
        return [
            'uid' => 113,
            'title' => 'Erster Clip',
            'artist' => 'Erster Interpret',
            'duration' => 66,
            'durationFormatted' => '1:06',
            'slug' => 'erster-clip',
            'mediaType' => 'video',
            'posterReferenceUid' => self::POSTER_FIRST,
            'poster' => 'first.png',
            'posterAlt' => 'First poster',
            'detailUrl' => '/de/detailseite?media=103',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function translatedSecondCard(): array
    {
        return [
            'uid' => 114,
            'title' => 'Zweiter Clip',
            'artist' => 'Zweiter Interpret',
            'duration' => 3726,
            'durationFormatted' => '1:02:06',
            'slug' => 'zweiter-clip',
            'mediaType' => 'youtube',
            'posterReferenceUid' => self::POSTER_SECOND_TRANSLATED,
            'poster' => 'zweites.png',
            'posterAlt' => 'Zweites Poster',
            'detailUrl' => '/de/detailseite?media=104',
        ];
    }

    /**
     * Compares template data regardless of the key order; the cache hash of
     * links and the folder of posters do not matter here.
     *
     * @param array<array-key, mixed> $expected
     * @param array<array-key, mixed> $actual
     */
    private function assertSameData(array $expected, array $actual): void
    {
        self::assertSame($this->normalize($expected), $this->normalize($actual));
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    private function normalize(array $data): array
    {
        if (!array_is_list($data)) {
            ksort($data);
        }
        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $data[$key] = $this->normalize($value);
            } elseif ($key === 'poster' && is_string($value)) {
                $data[$key] = basename((string)parse_url($value, PHP_URL_PATH));
            } elseif ($key === 'detailUrl' && is_string($value)) {
                $data[$key] = preg_replace('/&cHash=[0-9a-f]+$/', '', $value);
            }
        }

        return $data;
    }

    private function setUpTypoScript(string ...$additionalSetup): void
    {
        $this->setUpFrontendRootPage(1, [
            'constants' => ['EXT:mpc_vidply/Configuration/TypoScript/constants.typoscript'],
            'setup' => [
                'EXT:mpc_vidply/Configuration/TypoScript/setup.typoscript',
                'EXT:mpc_vidply/Tests/Functional/Fixtures/Frontend.typoscript',
                ...array_values($additionalSetup),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function renderJson(string $url): array
    {
        $this->setUpTypoScript('EXT:mpc_vidply/Tests/Functional/Fixtures/CardsJson.typoscript');

        $data = json_decode($this->render($url), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);

        return $data;
    }

    private function render(string $url): string
    {
        $response = $this->executeFrontendSubRequest(new InternalRequest($url));
        self::assertSame(200, $response->getStatusCode());

        return (string)$response->getBody();
    }

    private function detailUrl(string $path, string $media): string
    {
        $query = 'media=' . $media;
        $cacheHash = $this->get(CacheHashCalculator::class)->generateForParameters('&id=3&' . $query);

        return 'https://cards.example' . $path . '?' . $query . '&cHash=' . $cacheHash;
    }
}
