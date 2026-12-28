<?php

declare(strict_types=1);

namespace Mpc\MpcVidply\Tests\Functional\Service;

use Mpc\MpcVidply\Service\MediaCacheTagger;
use Mpc\MpcVidply\Tests\Functional\MpcVidplyFunctionalTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use TYPO3\CMS\Core\Cache\CacheDataCollector;
use TYPO3\CMS\Core\Http\ServerRequest;

final class MediaCacheTaggerTest extends MpcVidplyFunctionalTestCase
{
    protected array $testExtensionsToLoad = ['mpc/mpc-vidply'];

    /**
     * @return iterable<string, array{list<array<string, int>>, int}>
     */
    public static function lifetimeProvider(): iterable
    {
        yield 'no scheduled records' => [[[]], PHP_INT_MAX];
        yield 'record becomes visible' => [[['starttime' => 600]], 600];
        yield 'record expires' => [[['endtime' => 1200]], 1200];
        yield 'the next change wins' => [[['starttime' => 900, 'endtime' => 1200], ['endtime' => 300]], 300];
        yield 'past times are ignored' => [[['starttime' => -600, 'endtime' => 1800]], 1800];
        yield 'hidden and deleted records are ignored' => [
            [['starttime' => 60, 'hidden' => 1], ['endtime' => 120, 'deleted' => 1]],
            PHP_INT_MAX,
        ];
    }

    /**
     * @param list<array<string, int>> $records Times relative to now
     */
    #[Test]
    #[DataProvider('lifetimeProvider')]
    public function mediaTagExpiresWithTheNextVisibilityChange(array $records, int $expectedLifetime): void
    {
        $now = (int)$GLOBALS['EXEC_TIME'];
        $connection = $this->getConnectionPool()->getConnectionForTable('tx_mpcvidply_media');
        foreach ($records as $record) {
            foreach (['starttime', 'endtime'] as $field) {
                if (isset($record[$field])) {
                    $record[$field] += $now;
                }
            }
            $connection->insert('tx_mpcvidply_media', ['pid' => 1, 'title' => 'Clip', ...$record]);
        }

        $collector = new CacheDataCollector();
        (new MediaCacheTagger($this->getConnectionPool()))->tagMedia(
            (new ServerRequest('https://example.com/'))->withAttribute('frontend.cache.collector', $collector)
        );

        self::assertCount(1, $collector->getCacheTags());
        self::assertSame('tx_mpcvidply_media', $collector->getCacheTags()[0]->name);
        self::assertSame($expectedLifetime, $collector->resolveLifetime());
    }

    #[Test]
    public function requestWithoutCollectorIsIgnored(): void
    {
        $this->expectNotToPerformAssertions();

        $subject = new MediaCacheTagger($this->getConnectionPool());
        $subject->tagMedia(new ServerRequest('https://example.com/'));
        $subject->tagPrivacySettings(new ServerRequest('https://example.com/'));
    }
}
