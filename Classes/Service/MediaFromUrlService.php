<?php

declare(strict_types=1);

namespace Mpc\MpcVidply\Service;

use Mpc\MpcVidply\Dto\MediaImportResult;
use Mpc\MpcVidply\Enums\MediaType;
use Mpc\MpcVidply\Utility\BackendLabel;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Resource\Exception\ExistingTargetFileNameException;
use TYPO3\CMS\Core\Resource\Exception\OnlineMediaAlreadyExistsException;
use TYPO3\CMS\Core\Resource\File;
use TYPO3\CMS\Core\Resource\Folder;
use TYPO3\CMS\Core\Resource\FolderInterface;
use TYPO3\CMS\Core\Resource\OnlineMedia\Helpers\OnlineMediaHelperInterface;
use TYPO3\CMS\Core\Resource\OnlineMedia\Helpers\OnlineMediaHelperRegistry;
use TYPO3\CMS\Core\Utility\GeneralUtility;

final class MediaFromUrlService
{
    /** @var array<string, MediaType> */
    private const EXTENSION_TO_MEDIA_TYPE = [
        'youtube' => MediaType::YouTube,
        'vimeo' => MediaType::Vimeo,
        'soundcloud' => MediaType::SoundCloud,
        'externalaudio' => MediaType::Audio,
        'hls' => MediaType::Video,
        'dash' => MediaType::Video,
        'externalvideo' => MediaType::Video,
    ];

    public function __construct(
        private readonly MediaUrlNormalizer $urlNormalizer,
        private readonly OnlineMediaHelperRegistry $onlineMediaHelperRegistry,
        private readonly ExtensionConfiguration $extensionConfiguration,
        private readonly MediaOEmbedMetadataService $oEmbedMetadataService,
        private ?RemoteContentFetcher $remoteContentFetcher = null,
    ) {}

    public function import(string $url, Folder $targetFolder, ?MediaType $preferredMediaType = null): MediaImportResult
    {
        $normalizedUrl = $this->urlNormalizer->normalize($url);
        if ($normalizedUrl === null) {
            return MediaImportResult::fail(
                BackendLabel::translate('mediaUrlImport.error.invalidUrl', 'The URL is empty or invalid. Paste a full http(s) link to a supported media source.')
            );
        }

        $file = $this->transformUrlToFile($normalizedUrl, $targetFolder, $preferredMediaType);
        if ($file === null) {
            return MediaImportResult::fail($this->buildFailureMessage($normalizedUrl));
        }

        return $this->buildResultFromFile($file, $normalizedUrl);
    }

    /**
     * Whether the file is an online-media container this service can import
     * or refresh (YouTube, Vimeo, SoundCloud, external/streaming URLs).
     */
    public function isOnlineMediaFile(File $file): bool
    {
        return isset(self::EXTENSION_TO_MEDIA_TYPE[$file->getExtension()]);
    }

    /**
     * Re-fetch oEmbed/metadata for an existing online-media sys_file.
     */
    public function refreshMetadata(File $file, ?MediaType $currentMediaType = null): MediaImportResult
    {
        $helper = $this->onlineMediaHelperRegistry->getOnlineMediaHelper($file);
        if (!$helper instanceof OnlineMediaHelperInterface) {
            return MediaImportResult::fail(BackendLabel::translate('mediaUrlImport.error.notOnlineMedia', 'This file is not an online-media reference that supports metadata import.'));
        }

        $detectedType = $this->resolveMediaType($file);
        if ($detectedType === null) {
            return MediaImportResult::fail(BackendLabel::translate('mediaUrlImport.error.unknownMediaType', 'Could not determine the media type for this file.'));
        }

        $metadata = $this->oEmbedMetadataService->resolveForFile($file, $helper);

        $thumbnailUrl = $this->resolvePosterThumbnailUrl($file, $helper, $metadata['thumbnailUrl'], null);
        $posterFileUid = $this->resolvePosterFileUid(
            $helper,
            $file,
            $file->getParentFolder(),
            $thumbnailUrl,
        );

        $typeMismatchWarning = null;
        if ($currentMediaType !== null && $currentMediaType !== $detectedType) {
            $typeMismatchWarning = BackendLabel::translate(
                'mediaUrlImport.warning.typeMismatch',
                'The URL matches type "%1$s", but this record is set to "%2$s". The media type was not changed.',
                $detectedType->value,
                $currentMediaType->value
            );
        }

        return new MediaImportResult(
            success: true,
            mediaType: $detectedType->value,
            mediaFileUid: $file->getUid(),
            title: $metadata['title'],
            artist: $metadata['artist'],
            description: $metadata['description'],
            duration: $metadata['duration'],
            posterFileUid: $posterFileUid,
            detectedLabel: $this->describeSource($file->getExtension()),
            typeMismatchWarning: $typeMismatchWarning,
        );
    }

    private function transformUrlToFile(string $url, Folder $targetFolder, ?MediaType $preferredMediaType = null): ?File
    {
        try {
            $preferredExtensions = $this->resolveAllowedHelperExtensions($preferredMediaType);
            $file = $this->onlineMediaHelperRegistry->transformUrlToFile($url, $targetFolder, $preferredExtensions);
            // The record type only breaks ties; a URL of the other media family
            // (e.g. SoundCloud on a new record that defaults to "video") still imports.
            if ($file === null && $preferredExtensions !== []) {
                $file = $this->onlineMediaHelperRegistry->transformUrlToFile($url, $targetFolder, []);
            }
            return $file;
        } catch (OnlineMediaAlreadyExistsException $exception) {
            return $exception->getOnlineMedia();
        }
    }

    /**
     * Online-media helpers tried first for a URL import.
     *
     * `.m3u8` is accepted by both HlsHelper and ExternalAudioHelper. When both
     * audio and video domain allow-lists include the same host, the helper order
     * alone is ambiguous — the record's media type picks the importer that wins.
     * All helpers are tried afterwards when none of these accepts the URL.
     *
     * @return list<string>
     */
    private function resolveAllowedHelperExtensions(?MediaType $preferredMediaType): array
    {
        if ($preferredMediaType === null) {
            return [];
        }

        if ($preferredMediaType->isAudioOnly()) {
            return ['soundcloud', 'externalaudio'];
        }

        return ['youtube', 'vimeo', 'hls', 'dash', 'externalvideo'];
    }

    private function buildResultFromFile(File $file, ?string $sourceUrl = null): MediaImportResult
    {
        $mediaType = $this->resolveMediaType($file);
        if ($mediaType === null) {
            return MediaImportResult::fail(BackendLabel::translate('mediaUrlImport.error.unmappedMediaType', 'The URL was recognized but the media type could not be mapped.'));
        }

        $helper = $this->onlineMediaHelperRegistry->getOnlineMediaHelper($file);
        $metadata = $this->oEmbedMetadataService->resolveForFile(
            $file,
            $helper instanceof OnlineMediaHelperInterface ? $helper : null
        );

        $posterFileUid = 0;
        if ($helper instanceof OnlineMediaHelperInterface) {
            $thumbnailUrl = $this->resolvePosterThumbnailUrl(
                $file,
                $helper,
                $metadata['thumbnailUrl'],
                $sourceUrl,
            );
            $posterFileUid = $this->resolvePosterFileUid(
                $helper,
                $file,
                $file->getParentFolder(),
                $thumbnailUrl,
            );
        }

        return MediaImportResult::ok(
            mediaType: $mediaType->value,
            mediaFileUid: $file->getUid(),
            title: $metadata['title'],
            artist: $metadata['artist'],
            description: $metadata['description'],
            duration: $metadata['duration'],
            posterFileUid: $posterFileUid,
            detectedLabel: $this->describeSource($file->getExtension()),
        );
    }

    private function describeSource(string $extension): string
    {
        return match ($extension) {
            'youtube' => 'YouTube',
            'vimeo' => 'Vimeo',
            'soundcloud' => 'SoundCloud',
            'externalaudio' => BackendLabel::translate('mediaUrlImport.source.externalaudio', 'External audio'),
            'hls' => BackendLabel::translate('mediaUrlImport.source.hls', 'HLS stream'),
            'dash' => BackendLabel::translate('mediaUrlImport.source.dash', 'DASH stream'),
            'externalvideo' => BackendLabel::translate('mediaUrlImport.source.externalvideo', 'External video'),
            default => $extension,
        };
    }

    private function resolveMediaType(File $file): ?MediaType
    {
        return self::EXTENSION_TO_MEDIA_TYPE[$file->getExtension()] ?? null;
    }

    private function resolvePosterFileUid(
        OnlineMediaHelperInterface $helper,
        File $file,
        FolderInterface $targetFolder,
        string $thumbnailUrl,
    ): int {
        // The helper's preview is a local file (core helpers download the
        // provider thumbnail to typo3temp). Placeholders such as the extension
        // icon SVG fail the image type check and are skipped.
        $previewPath = (string)$helper->getPreviewImage($file);
        if ($previewPath !== '' && is_file($previewPath)) {
            $binary = file_get_contents($previewPath);
            $extension = is_string($binary) ? RemoteContentFetcher::detectImageExtension($binary) : null;
            if (is_string($binary) && $extension !== null) {
                $posterFile = $this->importPosterBinary($targetFolder, $binary, $extension, $file);
                if ($posterFile instanceof File) {
                    return $posterFile->getUid();
                }
            }
        }

        if ($thumbnailUrl !== '') {
            $image = $this->getRemoteContentFetcher()->fetchThumbnail($thumbnailUrl);
            if ($image !== null) {
                $posterFile = $this->importPosterBinary($targetFolder, $image['binary'], $image['extension'], $file);
                if ($posterFile instanceof File) {
                    return $posterFile->getUid();
                }
            }
        }

        return 0;
    }

    private function resolvePosterThumbnailUrl(
        File $file,
        OnlineMediaHelperInterface $helper,
        string $metadataThumbnailUrl,
        ?string $sourceUrl,
    ): string {
        if ($metadataThumbnailUrl !== '') {
            return $metadataThumbnailUrl;
        }

        $mediaId = trim((string)$helper->getOnlineMediaId($file));
        if ($mediaId === '' && $sourceUrl !== null) {
            $mediaId = $this->urlNormalizer->extractYouTubeId($sourceUrl)
                ?? $this->urlNormalizer->extractVimeoId($sourceUrl)
                ?? '';
        }

        if ($mediaId === '') {
            return '';
        }

        return match ($file->getExtension()) {
            'youtube' => sprintf(
                'https://i.ytimg.com/vi/%s/hqdefault.jpg',
                rawurlencode($mediaId)
            ),
            'vimeo' => sprintf(
                'https://vumbnail.com/%s.jpg',
                rawurlencode($mediaId)
            ),
            default => '',
        };
    }

    /**
     * Store the poster next to the media file. A poster with identical content
     * from an earlier import or refresh is reused instead of piling up
     * `-poster_N` copies, and a file whose write failed is removed again.
     */
    private function importPosterBinary(FolderInterface $targetFolder, string $binary, string $extension, File $sourceFile): ?File
    {
        if ($binary === '' || !$targetFolder instanceof Folder) {
            return null;
        }

        $baseName = $this->buildPosterBaseName($sourceFile);
        $sha1 = sha1($binary);

        for ($attempt = 1; $attempt <= 20; ++$attempt) {
            $fileName = $attempt === 1
                ? $baseName . '-poster.' . $extension
                : $baseName . '-poster_' . $attempt . '.' . $extension;

            try {
                $existing = $targetFolder->getFile($fileName);
            } catch (\Throwable) {
                $existing = null;
            }
            if ($existing instanceof File) {
                if ($existing->getSha1() === $sha1) {
                    return $existing;
                }
                continue;
            }

            $posterFile = null;
            try {
                $posterFile = $targetFolder->createFile($fileName);
                $posterFile->setContents($binary);

                return $posterFile;
            } catch (ExistingTargetFileNameException) {
                continue;
            } catch (\Throwable) {
                if ($posterFile instanceof File) {
                    try {
                        $posterFile->delete();
                    } catch (\Throwable) {
                    }
                }

                return null;
            }
        }

        return null;
    }

    private function getRemoteContentFetcher(): RemoteContentFetcher
    {
        return $this->remoteContentFetcher ??= GeneralUtility::makeInstance(RemoteContentFetcher::class);
    }

    private function buildPosterBaseName(File $file): string
    {
        $baseName = preg_replace('/[^a-zA-Z0-9._-]+/', '_', pathinfo($file->getName(), PATHINFO_FILENAME)) ?? 'poster';
        $baseName = trim((string)$baseName, '._-');

        return $baseName !== '' ? $baseName : 'poster';
    }

    private function buildFailureMessage(string $url): string
    {
        $parts = parse_url($url);
        $host = is_array($parts) ? strtolower((string)($parts['host'] ?? '')) : '';
        $path = is_array($parts) ? strtolower((string)($parts['path'] ?? '')) : '';
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        if ($this->urlNormalizer->extractYouTubeId($url) !== null) {
            return BackendLabel::translate('mediaUrlImport.error.youtube', 'YouTube import failed. Check that the video URL is valid and reachable.');
        }

        if ($this->urlNormalizer->extractVimeoId($url) !== null) {
            return BackendLabel::translate('mediaUrlImport.error.vimeo', 'Vimeo import failed. Check that the video URL is valid and reachable.');
        }

        if (str_contains($host, 'soundcloud.com') || $host === 'on.soundcloud.com') {
            return BackendLabel::translate('mediaUrlImport.error.soundcloud', 'SoundCloud import failed. Use a public track or playlist URL on soundcloud.com.');
        }

        if ($extension === 'm3u8' || str_ends_with($path, '.m3u8')) {
            return $this->buildDomainAllowListMessage('allowedVideoDomains', BackendLabel::translate('mediaUrlImport.allowList.hls', 'HLS (.m3u8) streaming'));
        }

        if ($extension === 'mpd' || str_ends_with($path, '.mpd')) {
            return $this->buildDomainAllowListMessage('allowedVideoDomains', BackendLabel::translate('mediaUrlImport.allowList.dash', 'DASH (.mpd) streaming'));
        }

        if (in_array($extension, ['mp4', 'webm', 'ogv', 'm4v'], true)) {
            return $this->buildDomainAllowListMessage('allowedVideoDomains', BackendLabel::translate('mediaUrlImport.allowList.video', 'External MP4/WebM video'));
        }

        if (in_array($extension, ['mp3', 'ogg', 'm4a', 'aac', 'flac', 'oga', 'wav'], true)) {
            return $this->buildDomainAllowListMessage('allowedAudioDomains', BackendLabel::translate('mediaUrlImport.allowList.audio', 'External audio'));
        }

        return BackendLabel::translate('mediaUrlImport.error.unsupported', 'Unsupported URL. Supported sources: YouTube, Vimeo, SoundCloud, .m3u8, .mpd, and allowlisted MP4/MP3 URLs.');
    }

    private function buildDomainAllowListMessage(string $configKey, string $sourceLabel): string
    {
        try {
            $configured = trim((string)($this->extensionConfiguration->get('mpc_vidply')[$configKey] ?? ''));
        } catch (\Throwable) {
            $configured = '';
        }

        if ($configured === '') {
            return BackendLabel::translate(
                'mediaUrlImport.error.allowListMissing',
                '%1$s URLs require an allow-list. Configure "%2$s" in Admin Tools → Settings → Extension Configuration → mpc_vidply.',
                $sourceLabel,
                $configKey
            );
        }

        return BackendLabel::translate(
            'mediaUrlImport.error.hostNotAllowed',
            '%1$s URL rejected. The host is not in the configured "%2$s" allow-list (Extension Configuration → mpc_vidply).',
            $sourceLabel,
            $configKey
        );
    }
}
