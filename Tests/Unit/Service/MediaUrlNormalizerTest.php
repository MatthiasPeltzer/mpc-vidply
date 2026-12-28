<?php

declare(strict_types=1);

namespace Mpc\MpcVidply\Tests\Unit\Service;

use Mpc\MpcVidply\Service\MediaUrlNormalizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

#[CoversClass(MediaUrlNormalizer::class)]
final class MediaUrlNormalizerTest extends TestCase
{
    private MediaUrlNormalizer $subject;

    protected function setUp(): void
    {
        parent::setUp();
        $this->subject = new MediaUrlNormalizer();
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function youTubeIdProvider(): array
    {
        return [
            'watch url' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
            'shorts url' => ['https://www.youtube.com/shorts/dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
            'youtu.be' => ['https://youtu.be/dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
            'embed url' => ['https://www.youtube.com/embed/dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
            'bare id' => ['dQw4w9WgXcQ', 'dQw4w9WgXcQ'],
        ];
    }

    #[Test]
    #[DataProvider('youTubeIdProvider')]
    public function extractYouTubeIdSupportsCommonVariants(string $input, string $expected): void
    {
        self::assertSame($expected, $this->subject->extractYouTubeId($input));
    }

    #[Test]
    public function normalizeStripsTrackingParametersFromExternalUrls(): void
    {
        $normalized = $this->subject->normalize(
            'https://cdn.example.com/video.mp4?utm_source=test&token=abc123'
        );

        self::assertSame(
            'https://cdn.example.com/video.mp4?token=abc123',
            $normalized
        );
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function rawQueryProvider(): iterable
    {
        $signed = 'https://cdn.example.com/v.m3u8?Policy=abc~def_&sig.v2=a%2Fb%3D&tag=1&tag=2&flag';
        yield 'signed URL without tracking stays unchanged' => [$signed, $signed];
        yield 'the remaining pairs are kept as they are' => [
            'https://cdn.example.com/v.m3u8?utm_source=x&sig.v2=a%2Fb%3D&fbclid=1&tag=1&tag=2&flag#t=10',
            'https://cdn.example.com/v.m3u8?sig.v2=a%2Fb%3D&tag=1&tag=2&flag#t=10',
        ];
        yield 'only tracking parameters' => [
            'https://cdn.example.com:8443/v.mp4?UTM_Source=x&gclid=1',
            'https://cdn.example.com:8443/v.mp4',
        ];
        yield 'similar names are kept' => [
            'https://cdn.example.com/v.mp4?my_utm_source=x&gclid2=1',
            'https://cdn.example.com/v.mp4?my_utm_source=x&gclid2=1',
        ];
    }

    #[Test]
    #[DataProvider('rawQueryProvider')]
    public function normalizeDoesNotRewriteOtherQueryParameters(string $url, string $expected): void
    {
        self::assertSame($expected, $this->subject->normalize($url));
    }

    #[Test]
    public function normalizeAddsHttpsSchemeForDomainLikeInput(): void
    {
        self::assertSame(
            'https://youtu.be/dQw4w9WgXcQ',
            $this->subject->normalize('youtu.be/dQw4w9WgXcQ')
        );
    }

    #[Test]
    public function toCanonicalYouTubeWatchUrlNormalizesShortLinks(): void
    {
        self::assertSame(
            'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
            $this->subject->toCanonicalYouTubeWatchUrl('https://youtu.be/dQw4w9WgXcQ')
        );
    }
}
