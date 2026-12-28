<?php

declare(strict_types=1);

namespace Mpc\MpcVidply\Backend\Preview;

use TYPO3\CMS\Core\Resource\FileReference;
use TYPO3\CMS\Core\Resource\ProcessedFile;

/**
 * Image URL of a poster for the page module previews.
 */
final class PosterThumbnail
{
    /**
     * The public URL of the file, or a processed copy for files of a storage
     * without public URLs. Null when the poster is missing or not an image.
     *
     * Exceptions of the file abstraction layer are left to the caller.
     */
    public static function resolveUrl(FileReference $poster): ?string
    {
        $file = $poster->getOriginalFile();
        if (!$file->exists() || !$file->isImage()) {
            return null;
        }

        $url = (string)$file->getPublicUrl();
        if ($url === '') {
            $url = (string)$file->process(
                ProcessedFile::CONTEXT_IMAGEPREVIEW,
                ['width' => 200, 'height' => 150]
            )->getPublicUrl();
        }

        return $url !== '' ? $url : null;
    }
}
