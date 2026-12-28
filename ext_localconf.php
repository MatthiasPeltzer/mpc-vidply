<?php

declare(strict_types=1);

use Mpc\MpcVidply\Form\Element\MediaUrlImportElement;
use Mpc\MpcVidply\Form\FormDataProvider\MediaUrlImportFormDataProvider;
use Mpc\MpcVidply\Hooks\ListviewRowTranslationSync;
use Mpc\MpcVidply\Hooks\MediaPosterThumbnailHook;
use Mpc\MpcVidply\Hooks\MediaUrlImportPosterPersistHook;
use Mpc\MpcVidply\Hooks\SrtCaptionConversionHook;
use Mpc\MpcVidply\Hooks\VidPlyPlaylistTranslationSync;
use Mpc\MpcVidply\OnlineMedia\Helpers\DashHelper;
use Mpc\MpcVidply\OnlineMedia\Helpers\ExternalAudioHelper;
use Mpc\MpcVidply\OnlineMedia\Helpers\ExternalVideoHelper;
use Mpc\MpcVidply\OnlineMedia\Helpers\HlsHelper;
use Mpc\MpcVidply\OnlineMedia\Helpers\SoundCloudHelper;
use Mpc\MpcVidply\Routing\Aspect\VidPlyMediaRouteAspect;
use Mpc\MpcVidply\Service\DetailMetaTagService;
use TYPO3\CMS\Backend\Form\FormDataProvider\DatabaseRecordTypeValue;
use TYPO3\CMS\Backend\Form\FormDataProvider\DatabaseRowDefaultAsReadonly;
use TYPO3\CMS\Core\Configuration\ExtensionConfiguration;
use TYPO3\CMS\Core\Utility\ExtensionManagementUtility;
use TYPO3\CMS\Core\Utility\GeneralUtility;

defined('TYPO3') or die('Access denied.');

// Standalone content rendering bootstrap (normally provided by fluid_styled_content).
$GLOBALS['TYPO3_CONF_VARS']['FE']['contentRenderingTemplates'][] = 'mpc_vidply/Configuration/TypoScript/';

// VidPly debug overlay (`?vidplyDebug=1`) is read by the player from `location.search`
// only; the server output never depends on it, so it can bypass the cHash.
$GLOBALS['TYPO3_CONF_VARS']['FE']['cacheHash']['excludedParameters'][] = 'vidplyDebug';

$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass'][] = VidPlyPlaylistTranslationSync::class;
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass'][] = ListviewRowTranslationSync::class;
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass'][] = SrtCaptionConversionHook::class;
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass'][] = MediaUrlImportPosterPersistHook::class;
// After MediaUrlImportPosterPersistHook: it may still attach the imported poster.
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processDatamapClass'][] = MediaPosterThumbnailHook::class;
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processCmdmapClass'][] = VidPlyPlaylistTranslationSync::class;
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processCmdmapClass'][] = ListviewRowTranslationSync::class;
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['t3lib/class.t3lib_tcemain.php']['processCmdmapClass'][] = MediaPosterThumbnailHook::class;

// Custom route aspect for `route-enhancers.yaml` (slug optional → query fallback).
$GLOBALS['TYPO3_CONF_VARS']['SYS']['routing']['aspects']['MpcVidplyMediaRoute'] = VidPlyMediaRouteAspect::class;

// Replace the OpenGraph image on VidPly detail views with the media poster.
// og:image allows multiple occurrences, so it must run after EXT:seo (registered
// earlier as a system extension) to replace the page-record image rather than
// emit a second tag. The poster is resolved during the detail data flow (see
// DetailProcessor → DetailMetaTagService).
$GLOBALS['TYPO3_CONF_VARS']['SC_OPTIONS']['TYPO3\\CMS\\Frontend\\Page\\PageGenerator']['generateMetaTags']['mpcVidplyDetailOgImage']
    = DetailMetaTagService::class . '->replaceOpenGraphImage';

$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['nodeRegistry'][1740000001] = [
    'nodeName' => 'vidplyMediaUrlImport',
    'priority' => 40,
    'class' => MediaUrlImportElement::class,
];

$GLOBALS['TYPO3_CONF_VARS']['SYS']['formEngine']['formDataGroup']['tcaDatabaseRecord'][MediaUrlImportFormDataProvider::class] = [
    'depends' => [
        DatabaseRowDefaultAsReadonly::class,
    ],
    'before' => [
        DatabaseRecordTypeValue::class,
    ],
];

// Register custom Online Media helpers (Add media by URL)
// Only register if the corresponding allow-list is configured to avoid advertising providers that would always reject URLs.
try {
    $extConf = GeneralUtility::makeInstance(ExtensionConfiguration::class)->get('mpc_vidply');
} catch (\Throwable) {
    $extConf = [];
}

// The extension must also be a media file extension, so the file list renders thumbnails
// for the online media container file.
$registerOnlineMediaHelper = static function (string $fileExtension, string $helperClass): void {
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['fal']['onlineMediaHelpers'][$fileExtension] ??= $helperClass;

    $mediaExt = GeneralUtility::trimExplode(',', (string)($GLOBALS['TYPO3_CONF_VARS']['SYS']['mediafile_ext'] ?? ''), true);
    if (!in_array($fileExtension, $mediaExt, true)) {
        $mediaExt[] = $fileExtension;
        $GLOBALS['TYPO3_CONF_VARS']['SYS']['mediafile_ext'] = implode(',', $mediaExt);
    }
};

// HLS / DASH before external audio: `.m3u8` is valid for both, but TV streams
// should default to the video helpers when no record media type is available.
if (trim((string)($extConf['allowedVideoDomains'] ?? '')) !== '') {
    $registerOnlineMediaHelper('hls', HlsHelper::class);
    $registerOnlineMediaHelper('dash', DashHelper::class);
    $registerOnlineMediaHelper('externalvideo', ExternalVideoHelper::class);
}

if (trim((string)($extConf['allowedAudioDomains'] ?? '')) !== '') {
    $registerOnlineMediaHelper('externalaudio', ExternalAudioHelper::class);
}

// SoundCloud is safe to advertise unconditionally: URLs are validated by host/scheme.
$registerOnlineMediaHelper('soundcloud', SoundCloudHelper::class);

$textFileExt = GeneralUtility::trimExplode(',', (string)($GLOBALS['TYPO3_CONF_VARS']['SYS']['textfile_ext'] ?? ''), true);
if (!in_array('vtt', $textFileExt, true)) {
    $textFileExt[] = 'vtt';
    $GLOBALS['TYPO3_CONF_VARS']['SYS']['textfile_ext'] = implode(',', $textFileExt);
}

// Optional mp-core integration: merge VideoObject into mp-core's page @graph instead
// of emitting a second JSON-LD script. Standalone output remains the default when
// mp-core is not installed (see setup.typoscript headerData.2042).
if (ExtensionManagementUtility::isLoaded('mp_core')) {
    ExtensionManagementUtility::addTypoScriptSetup(<<<'TS'
page.headerData.2041.dataProcessing.45 = Mpc\MpcVidply\DataProcessing\VidPlyStructuredDataProcessor
page.headerData.2041.dataProcessing.45 {
    mode = merge
}
TS);
}
