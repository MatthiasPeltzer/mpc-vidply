<?php

declare(strict_types=1);

namespace Mpc\MpcVidply\Service;

use Mpc\MpcVidply\Utility\RecordLanguage;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;

/**
 * Builds the data of one media card (poster, title, duration, detail link) for
 * the listview and the related media of the detail view.
 */
final class MediaCardBuilder
{
    public function __construct(
        private readonly DetailUrlBuilder $detailUrlBuilder,
        private readonly DurationFormatter $durationFormatter,
    ) {}

    /**
     * `posterReferenceUid` is used by `<f:image treatIdAsReference="1">` so the
     * template can crop to the card's aspect ratio and generate responsive WebP
     * variants; `poster` is the plain URL as a fallback.
     *
     * @param array<string, mixed> $media
     * @return array{
     *     uid: int,
     *     title: string,
     *     artist: string,
     *     duration: int,
     *     durationFormatted: string,
     *     slug: string,
     *     mediaType: string,
     *     posterReferenceUid: ?int,
     *     poster: ?string,
     *     posterAlt: string,
     *     detailUrl: string
     * }
     */
    public function build(
        array $media,
        ?FileReference $poster,
        ContentObjectRenderer $cObj,
        int $detailPageUid,
        int $languageId
    ): array {
        $title = (string)($media['title'] ?? '');
        $duration = (int)($media['duration'] ?? 0);
        $slug = trim((string)($media['slug'] ?? ''));
        $posterUrl = (string)$poster?->getPublicUrl();
        $posterAlt = trim((string)$poster?->getAlternative());

        return [
            'uid' => (int)($media['uid'] ?? 0),
            'title' => $title,
            'artist' => (string)($media['artist'] ?? ''),
            'duration' => $duration,
            'durationFormatted' => $this->durationFormatter->format($duration),
            'slug' => $slug,
            'mediaType' => (string)($media['media_type'] ?? 'video'),
            'posterReferenceUid' => $poster?->getUid(),
            'poster' => $posterUrl !== '' ? $posterUrl : null,
            'posterAlt' => $posterAlt !== '' ? $posterAlt : $title,
            'detailUrl' => $this->detailUrlBuilder->build(
                $cObj,
                $detailPageUid,
                RecordLanguage::defaultUid($media),
                $slug,
                $languageId
            ),
        ];
    }
}
