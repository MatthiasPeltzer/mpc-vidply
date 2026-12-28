<?php

declare(strict_types=1);

namespace Mpc\MpcVidply\DataProcessing;

use Mpc\MpcVidply\Repository\MediaRepository;
use Mpc\MpcVidply\Service\DetailMetaTagService;
use Mpc\MpcVidply\Service\DurationFormatter;
use Mpc\MpcVidply\Service\FileReferencePrefetcher;
use Mpc\MpcVidply\Service\FrontendLanguageResolver;
use Mpc\MpcVidply\Service\MediaCacheTagger;
use Mpc\MpcVidply\Service\MediaCardBuilder;
use Mpc\MpcVidply\Service\MediaCategoryResolver;
use Mpc\MpcVidply\Service\SiteRecordScope;
use Mpc\MpcVidply\Utility\RecordLanguage;
use Psr\Http\Message\ServerRequestInterface;
use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Site\Entity\SiteInterface;
use TYPO3\CMS\Frontend\ContentObject\ContentObjectRenderer;
use TYPO3\CMS\Frontend\ContentObject\DataProcessorInterface;

/**
 * DataProcessor for the VidPly Detail content element.
 *
 * Reads the `media` query parameter (set by the Simple route enhancer from the slug)
 * and prepares the full template data: player markup, metadata, JSON-LD, and an optional
 * "next in category" row of related media.
 */
final class DetailProcessor implements DataProcessorInterface
{
    private const RELATED_LIMIT = 6;

    public function __construct(
        private readonly MediaRepository $mediaRepository,
        private readonly VidPlyProcessor $vidPlyProcessor,
        private readonly MediaCategoryResolver $mediaCategoryResolver,
        private readonly DetailMetaTagService $metaTagService,
        private readonly FileReferencePrefetcher $fileReferencePrefetcher,
        private readonly MediaCardBuilder $cardBuilder,
        private readonly DurationFormatter $durationFormatter,
        private readonly SiteRecordScope $siteRecordScope,
        private readonly MediaCacheTagger $cacheTagger,
    ) {}

    /**
     * @param array<string, mixed> $contentObjectConfiguration
     * @param array<string, mixed> $processorConfiguration
     * @param array<string, mixed> $processedData
     * @return array<string, mixed>
     */
    public function process(
        ContentObjectRenderer $cObj,
        array $contentObjectConfiguration,
        array $processorConfiguration,
        array $processedData
    ): array {
        $data = $processedData['data'];
        $request = $cObj->getRequest();
        // Before the lookup: a "not found" page must refresh once the record exists.
        $this->cacheTagger->tagMedia($request);
        $languageId = FrontendLanguageResolver::resolveLanguageId($request, $data);

        $media = $this->resolveMediaRecord($request, $languageId);

        if ($media === null) {
            $processedData['detail'] = [
                'found' => false,
                'title' => '',
                'description' => '',
                'longDescription' => '',
                'artist' => '',
                'duration' => 0,
                'durationFormatted' => '',
                'categories' => [],
                'related' => [],
            ];
            $processedData['vidply'] = null;
            return $processedData;
        }

        // Override description + OpenGraph/Twitter meta tags with the media
        // element's own title/description/poster (the HTML <title> is handled by
        // VidPlyDetailPageTitleProvider). Runs before EXT:seo's meta tag hook.
        $posterReference = $this->fileReferencePrefetcher->prefetchPosters([$media])[(int)$media['uid']] ?? null;
        $this->metaTagService->applyForMedia($media, $posterReference);

        // Delegate the full player assembly to the existing VidPlyProcessor so we inherit
        // every capability (privacy layer, playlist detection, HLS/DASH, etc.) without duplication.
        $vidply = $this->vidPlyProcessor->assembleForMediaRecords(
            [$media],
            $data,
            $request,
            $languageId
        );
        // The detail template hides the content element header; the media
        // title is the <h1>, so a privacy headline is the next level.
        $vidply['privacyHeadlineLevel'] = 2;
        $processedData['vidply'] = $vidply;

        $detail = $this->assembleDetailData($media, $languageId, $posterReference);
        $showRelated = (int)($data['tx_mpcvidply_show_related'] ?? 1) === 1;
        if ($showRelated) {
            // Categories are stored on the default-language record.
            $relatedRaw = $this->mediaRepository->findNextInCategory(
                RecordLanguage::defaultUid($media),
                $languageId,
                self::RELATED_LIMIT,
                $this->resolveSite($request)
            );
            $detail['related'] = $this->buildRelatedCards($relatedRaw, $cObj, (int)($data['pid'] ?? 0), $languageId);
        } else {
            $detail['related'] = [];
        }

        $processedData['detail'] = $detail;

        return $processedData;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveMediaRecord(ServerRequestInterface $request, int $languageId): ?array
    {
        $site = $this->resolveSite($request);
        $queryParams = $request->getQueryParams();
        $mediaParam = $queryParams['media'] ?? null;

        $media = null;
        if (is_numeric($mediaParam)) {
            $media = $this->mediaRepository->findByUid((int)$mediaParam, $languageId);
        } elseif (is_string($mediaParam) && trim($mediaParam) !== '') {
            $media = $this->mediaRepository->findBySlug(trim($mediaParam), $languageId, $site);
        }

        return $this->siteRecordScope->scopeRecord($media, $site);
    }

    private function resolveSite(ServerRequestInterface $request): ?SiteInterface
    {
        $site = $request->getAttribute('site');

        return $site instanceof SiteInterface ? $site : null;
    }

    /**
     * @param array<string, mixed> $media
     * @return array<string, mixed>
     */
    private function assembleDetailData(array $media, int $languageId, ?FileReference $posterReference): array
    {
        $mediaUid = (int)($media['uid'] ?? 0);
        $title = (string)($media['title'] ?? '');
        $description = (string)($media['description'] ?? '');
        $longDescription = (string)($media['long_description'] ?? '');
        $artist = (string)($media['artist'] ?? '');
        $duration = (int)($media['duration'] ?? 0);
        $mediaType = (string)($media['media_type'] ?? 'video');

        $posterUrl = $posterReference !== null ? (string)$posterReference->getPublicUrl() : '';
        $posterUrl = $posterUrl !== '' ? $posterUrl : null;

        $categories = $this->mediaCategoryResolver->fetchForMedia($media, $languageId);

        return [
            'found' => true,
            'mediaUid' => $mediaUid,
            'slug' => (string)($media['slug'] ?? ''),
            'title' => $title,
            'description' => $description,
            'longDescription' => $longDescription,
            'artist' => $artist,
            'duration' => $duration,
            'durationFormatted' => $this->durationFormatter->format($duration),
            'mediaType' => $mediaType,
            'poster' => $posterUrl,
            'ogImage' => $posterUrl,
            'categories' => $categories,
        ];
    }

    /**
     * @param list<array<string, mixed>> $relatedRaw
     * @return list<array<string, mixed>>
     */
    private function buildRelatedCards(array $relatedRaw, ContentObjectRenderer $cObj, int $currentPid, int $languageId): array
    {
        $posters = $this->fileReferencePrefetcher->prefetchPosters($relatedRaw);

        $cards = [];
        foreach ($relatedRaw as $media) {
            $uid = (int)($media['uid'] ?? 0);
            if ($uid > 0) {
                $cards[] = $this->cardBuilder->build($media, $posters[$uid] ?? null, $cObj, $currentPid, $languageId);
            }
        }

        return $cards;
    }
}
