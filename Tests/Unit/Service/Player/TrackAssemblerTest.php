<?php

declare(strict_types=1);

namespace Mpc\MpcVidply\Tests\Unit\Service\Player;

use Mpc\MpcVidply\Service\Player\DownloadResolver;
use Mpc\MpcVidply\Service\Player\LocaleFormatter;
use Mpc\MpcVidply\Service\Player\MediaFileRegistry;
use Mpc\MpcVidply\Service\Player\TrackAssembler;
use Mpc\MpcVidply\Service\Player\UrlSanitizer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Resource\FileReference;

/**
 * Only the record → track mapping is exercised here; resolving real sources
 * requires FAL and is covered by the functional suite.
 */
final class TrackAssemblerTest extends TestCase
{
    private TrackAssembler $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $files = (new \ReflectionClass(MediaFileRegistry::class))->newInstanceWithoutConstructor();

        $this->subject = new TrackAssembler(
            $files,
            new UrlSanitizer(),
            new DownloadResolver($files, new LocaleFormatter()),
            new LocaleFormatter()
        );
    }

    #[Test]
    public function buildBaseTrackDataMapsHideHelpButtonFlag(): void
    {
        $track = $this->subject->buildBaseTrackData([
            'title' => 'Example',
            'hide_help_button' => 1,
        ]);

        self::assertTrue($track['hideHelpButton']);
    }

    #[Test]
    public function buildBaseTrackDataAddsFormattedDate(): void
    {
        $track = $this->subject->buildBaseTrackData([
            'title' => 'Episode 11',
            'publish_date' => 1621296000,
            'episode_number' => ' 11 ',
        ], 'en-US');

        self::assertArrayNotHasKey('episodeNumber', $track);
        self::assertNotSame('', $track['date']);
        self::assertStringContainsString('2021', $track['date']);
    }

    #[Test]
    public function buildBaseTrackDataOmitsEmptyDate(): void
    {
        $track = $this->subject->buildBaseTrackData([
            'title' => 'Episode 11',
            'publish_date' => 0,
            'episode_number' => '   ',
        ]);

        self::assertArrayNotHasKey('date', $track);
        self::assertArrayNotHasKey('episodeNumber', $track);
    }

    #[Test]
    public function buildBaseTrackDataIncludesLongDescriptionWhenSet(): void
    {
        $track = $this->subject->buildBaseTrackData([
            'title' => 'Episode 11',
            'long_description' => '<p>Extended notes.</p>',
        ]);

        self::assertSame('<p>Extended notes.</p>', $track['longDescription']);
    }

    #[Test]
    public function buildTrackSkipsRecordsWithAnUnknownMediaType(): void
    {
        self::assertNull($this->subject->buildTrack(['uid' => 7, 'media_type' => 'not-a-real-type']));
    }

    #[Test]
    public function assembleStructuredDataTrackSkipsUnsavedRecords(): void
    {
        self::assertNull($this->subject->assembleStructuredDataTrack(['uid' => 0, 'media_type' => 'video']));
    }

    #[Test]
    public function buildTrackUsesThePosterOfTheDefaultLanguage(): void
    {
        $media = self::createStub(FileReference::class);
        $media->method('getPublicUrl')->willReturn('https://www.youtube.com/watch?v=dQw4w9WgXcQ');
        $poster = self::createStub(FileReference::class);
        $poster->method('getPublicUrl')->willReturn('/fileadmin/poster.jpg');

        $files = (new \ReflectionProperty(TrackAssembler::class, 'files'))->getValue($this->subject);
        (new \ReflectionProperty(MediaFileRegistry::class, 'referencesByMediaUid'))->setValue($files, [
            7 => ['poster' => [$poster]],
            8 => ['media_file' => [$media]] + array_fill_keys(TrackAssembler::MEDIA_FIELDS, []),
        ]);

        $track = $this->subject->buildTrack(['uid' => 8, 'l10n_parent' => 7, 'title' => 'A', 'media_type' => 'youtube']);

        self::assertSame('/fileadmin/poster.jpg', $track['poster'] ?? null);
    }

    #[Test]
    public function assembleLoadsTheFilesOfTheDefaultLanguageToo(): void
    {
        $uids = (new \ReflectionMethod(TrackAssembler::class, 'collectMediaUids'))->invoke($this->subject, [
            ['uid' => 8, 'l10n_parent' => 7],
            ['uid' => 7, 'l10n_parent' => 0],
        ]);

        self::assertSame([8, 7], $uids);
    }
}
