# Developer Quickstart

Quick reference for developers working with VidPly. For detailed docs, see individual files.

---

## Installation

```bash
composer require mpc/mpc-vidply
```

Then:
1. **Database Update** → Admin Tools → Maintenance → Analyze Database Structure
2. **Include Site Set** → Site Management → Sites → Your Site → Sets → Add `mpc/mpc-vidply`
3. **Clear Caches**

**Requirements:** TYPO3 Core, Fluid, and Extbase only — `fluid_styled_content` is **not** required. The extension ships its own `lib.mpcVidplyContentElement` renderer and Default layout (frame wrapper + `tt_content` header/subheader).

**Optional theming:** If your site package or `fluid_styled_content` ships custom frame/header partials, you can point VidPly at them:

```typoscript
lib.mpcVidplyContentElement.layoutRootPaths.10 = {$styles.templates.layoutRootPath}
lib.mpcVidplyContentElement.partialRootPaths.10 = {$styles.templates.partialRootPath}
```

---

## Directory Structure

```
mpc_vidply/
├── Classes/
│   ├── Backend/
│   │   ├── Controller/           # MediaImportAjaxController (URL import)
│   │   └── Preview/              # Page module previews (player, listview)
│   ├── Command/                  # mpc-vidply:convert-srt-to-vtt
│   ├── DataProcessing/           # VidPly, Listview, Detail, breadcrumb, structured data
│   ├── EventListener/            # CSP, preview links, poster previews, icons
│   ├── Form/                     # Import from URL field (Element, FormDataProvider)
│   ├── Hooks/                    # DataHandler hooks (translations, SRT, posters)
│   ├── OnlineMedia/Helpers/      # HLS, DASH, external audio/video, SoundCloud
│   ├── PageTitle/                # Media title as page title on detail pages
│   ├── Repository/               # MediaRepository
│   ├── Routing/Aspect/           # Slug aspect for detail URLs
│   ├── Service/                  # Shared services (cards, sites, cache tags, import, …)
│   │   └── Player/               # Player assembly (tracks, options, downloads, …)
│   ├── Upgrades/                 # Upgrade wizards
│   └── Utility/                  # RecordLanguage, HttpUrlGuard, …
├── Configuration/
│   ├── Sets/mpc-vidply/          # Site Set (TYPO3 13.4.29+)
│   ├── TCA/
│   │   ├── tx_mpcvidply_media.php # Media record TCA
│   │   └── Overrides/
│   │       └── tt_content.php    # Content element TCA
│   ├── TypoScript/
│   │   └── Helper/ContentElement.typoscript  # lib.mpcVidplyContentElement
│   ├── ContentSecurityPolicies.php
│   ├── Icons.php
│   ├── JavaScriptModules.php
│   └── Services.yaml
├── Resources/
│   ├── Private/
│   │   ├── Language/             # XLF translations (en, de)
│   │   ├── Partials/VidPly/      # Modular template partials
│   │   ├── Layouts/              # Default content element layout
│   │   └── Templates/            # Main VidPly.html template
│   └── Public/
│       ├── Css/vidply.min.css
│       ├── Icons/
│       └── JavaScript/
│           ├── hls.min.js        # HLS streaming (loaded only when needed)
│           ├── dash.all.min.js   # DASH streaming (loaded only when needed)
│           ├── PlaylistInit.js   # Playlist logic
│           ├── PrivacyLayer.js   # GDPR consent (YouTube/Vimeo/SoundCloud)
│           └── vidply/           # Core player (compiled from TypeScript, ESM, code-split)
└── Documentation/
    ├── README.md                 # Documentation index (start here)
    ├── AssetLoading.md
    ├── Editors-Guide.md
    ├── HLS-Implementation.md
    ├── Integrations.md           # Vue/Swiper, CSP, mp-core JSON-LD
    ├── Listview.md
    ├── Partials.md
    ├── PrivacyLayer.md
    └── SettingsArchitecture.md
```

---

## Site Set

Enable in `config/sites/<site>/config.yaml`:

```yaml
dependencies:
  - mpc/mpc-vidply
```

Or via Backend: Site Management → Sites → Sets → Add VidPly.

---

## Database Tables

### `tx_mpcvidply_media`

Media library records with types: `video`, `audio`, `youtube`, `vimeo`, `soundcloud`

**Key columns:**

| Column | Type | Description |
|--------|------|-------------|
| `media_type` | string | Type discriminator |
| `media_file` | file | File references (video/audio, HLS/DASH, YouTube/Vimeo/SoundCloud via FAL online-media helpers) |
| `title` | string | Display title |
| `artist` | string | Creator name |
| `poster` | file | Thumbnail image |
| `captions` | file | WebVTT / SubRip caption files (SRT auto-converts to VTT on save) |
| `chapters` | file | WebVTT / SubRip chapter files (SRT auto-converts to VTT on save) |
| `audio_description` | file | Described video (MP4/WebM) for source swap |
| `audio_description_mode` | select | `auto`, `swap`, or `vtt_speech` — see Audio Description modes below |
| `audio_description_duration` | int | Described version duration in seconds (playlist UI) |
| `sign_language` | file | Sign language video(s); multiple references → `signLanguageMediaSources` (MP4/WebM) |
| `sign_language_display_mode` | select | `pip` \| `main` \| `both` → `signLanguageDisplayMode` |
| `enable_transcript` | bool | Show transcript panel |

**Audio description — player option mapping**

`VidPlyProcessor` maps media fields to VidPly `data-vidply-options`:

| Media field | Player option |
|-------------|---------------|
| `audio_description` (first file) | `audioDescriptionSrc` |
| `audio_description_mode` | `audioDescriptionMode` (`auto` \| `swap` \| `vtt_speech`) |
| `audio_description_duration` | `audioDescriptionDuration` |
| Captions with `tx_track_kind = descriptions` | `<track kind="descriptions">` |

**Fallback hierarchy** when `audioDescriptionMode` is `auto`:

1. Described video swap if `audio_description` is set
2. Else VTT speech if a descriptions VTT track exists
3. Else AD button hidden (no spoken AD)

The AD button is enabled when either a described video or a descriptions VTT track is present.

**Sign language — player option mapping**

| Media field | Player option |
|-------------|---------------|
| `sign_language` (all file references) | `signLanguageMediaSources` (`{ src, type }` per file) |
| First `sign_language` file | `signLanguageSrc` (canonical / download URL) |
| `sign_language_display_mode` | `signLanguageDisplayMode` |

`TrackAssembler` prefetches every `sign_language` reference; `SingleTrackDataExtractor` merges overrides into `data-vidply-options`. Matches VidPly `signLanguageMediaSources` / main-view swap behaviour in [VidPly USAGE](https://github.com/MatthiasPeltzer/vidply/blob/main/docs/USAGE.md#sign-language-pip-main-view-formats).

### SRT → WebVTT conversion

VidPly playback and transcripts require **WebVTT**. The extension accepts **SubRip (`.srt`)** uploads for captions, chapters, and audio-description alternate tracks (`tx_desc_src_file`).

| Trigger | Behavior |
|---------|----------|
| Save `tx_mpcvidply_media` in the backend | Linked `.srt` files are converted in place to `.vtt`; editors receive a flash message |
| Upgrade wizard (no shell) | **Admin Tools → Upgrade → Upgrade Wizards → VidPly: Convert SRT caption files to WebVTT** |
| CLI (optional, DDEV/CI) | `vendor/bin/typo3 mpc-vidply:convert-srt-to-vtt [--dry-run] [--limit=N]` |

Implementation: `SrtToVttConverter`, `SrtCaptionMigrationService`, `SrtCaptionConversionHook`, `ConvertSrtCaptionsUpgradeWizard`.

### `tx_mpcvidply_content_media_mm`

MM relation between `tt_content` and `tx_mpcvidply_media`.

### `tx_mpcvidply_privacy_settings`

Site-wide privacy layer configuration for external services (YouTube, Vimeo, SoundCloud).

**Key columns:**

| Column | Type | Description |
|--------|------|-------------|
| `youtube_headline` | varchar(255) | Optional headline |
| `youtube_intro_text` | text | Intro text before link |
| `youtube_outro_text` | text | Outro text after link |
| `youtube_policy_link` | varchar(255) | Privacy policy URL |
| `youtube_link_text` | varchar(255) | Link text |
| `youtube_button_label` | varchar(255) | Button aria-label |
| `vimeo_*` | (same fields) | Vimeo settings |
| `soundcloud_*` | (same fields) | SoundCloud settings |
| `sys_language_uid` | int | Language ID (multilingual) |

---

## Extension Configuration

Global UI and security defaults: **Admin → Settings → Extension Configuration → mpc_vidply** (`ext_conf_template.txt`).

| Setting | Purpose |
|---------|---------|
| `allowedVideoDomains` / `allowedAudioDomains` | Allow-list for external MP4/WebM URLs |
| `playIcon` / `playPosition` / `allowedPlayIconDomains` | Custom privacy/play overlay icon |
| `useCssIcons` | CSS-based control-bar icons |
| `theme` / `themeSyncEnabled` | Dark/light player + page theme sync |

Full reference: [SettingsArchitecture.md → Extension Configuration](SettingsArchitecture.md#extension-configuration-global).

---

## Dynamic content & integrations

Vue, Swiper, CSP, mp-core JSON-LD merge, theme API: **[Integrations.md](Integrations.md)**.

Quick API after `PlaylistInit.js` loads:

```javascript
window.VidPlyInit.scan(rootElement);
window.VidPlyInit.pauseOutside(activeSlide);
document.dispatchEvent(new CustomEvent('mpc:dynamic-content:ready', { detail: { root } }));
```

---

## Content Element

### CType: `mpc_vidply`

**TCA fields:**

| Field | Type | Description |
|-------|------|-------------|
| `tx_mpcvidply_media_items` | group | Media record selection (MM) |
| `tx_mpcvidply_layout` | select | `default`, `card`, `episodes` |
| `tx_mpcvidply_playlist_position` | select | `below` (default) or `right` — desktop playlist panel placement |
| `tx_mpcvidply_options` | check | Bitmask options (autoplay, loop, muted, controls, captions, keyboard, auto-advance) |
| `tx_mpcvidply_resume_playback` | check (toggle) | Resume playback for this content element |
| `tx_mpcvidply_show_track_info` | check (toggle) | Show in-player track info for single media |
| `tx_mpcvidply_volume` | decimal | Default volume (0-1) |
| `tx_mpcvidply_playback_speed` | decimal | Default speed (0.25-2.0) |
| `tx_mpcvidply_language` | select | Force UI language |

### Options Bitmask

```php
const AUTOPLAY        = 1;    // Auto-start playback
const LOOP            = 2;    // Loop content
const MUTED           = 4;    // Start muted
const CONTROLS        = 8;    // Show controls
const CAPTIONS_DEFAULT = 16;  // Captions on by default
const KEYBOARD        = 32;   // Enable keyboard shortcuts
const AUTO_ADVANCE    = 64;   // Auto-play next in playlist

// Default: 104 = CONTROLS + KEYBOARD + AUTO_ADVANCE
```

**Notes:**
- Responsive sizing is always enabled (no toggle).
- Transcript is controlled per media record (`tx_mpcvidply_media.enable_transcript`).

**Check option in Fluid** (decoded by `VidPlyProcessor`):

```html
<f:if condition="{vidply.options.controls}">
    <!-- Controls enabled -->
</f:if>
```

---

## Data Processing

### VidPlyProcessor

Processes media items for frontend rendering. The processor orchestrates only;
the work lives in `Classes/Service/Player/`:

| Service | Responsibility |
|---------|----------------|
| `TrackAssembler` | Media records → player tracks, incl. captions, chapters, audio description and sign language |
| `PlayerOptionsBuilder` | Option bitmask, track-dependent overrides, playlist payload, play icon and theme |
| `EpisodeListBuilder` | Server-rendered episode metadata, sorting and pagination settings |
| `DownloadResolver` | Download target, format label and file size of a track or episode row |
| `MediaFileRegistry` | The `sys_file_reference` lookups of one assembly, prefetched in a single query |
| `SingleTrackDataExtractor` | Sources, captions, chapters and accessibility data of a single media item |
| `RenderDecisionResolver` | Template branch (`renderMode`) and the assets to load |
| `PlayerTemplateDataBuilder` | Merges the results into the `vidply` array for Fluid |
| `InlineSvgProvider` / `UrlSanitizer` / `LocaleFormatter` | Sanitized inline SVG, URL guards, localized dates and file sizes |

**TypoScript:**

```typoscript
tt_content.mpc_vidply =< lib.mpcVidplyContentElement
tt_content.mpc_vidply {
    templateName = VidPly
    dataProcessing {
        10 = Mpc\MpcVidply\DataProcessing\VidPlyProcessor
    }
}
```

**Available in template:** everything is in the `vidply` array, for example:

```html
{vidply.renderMode}        <!-- video, audio, privacy or mixedPlaylist -->
{vidply.tracks}            <!-- Player tracks of all media records -->
{vidply.playlistData}      <!-- Playlist payload, empty for a single item -->
{vidply.serviceType}       <!-- youtube, vimeo or soundcloud for a single external item -->
{vidply.hasExternalMedia}  <!-- Has YouTube/Vimeo/SoundCloud tracks -->
{vidply.options}           <!-- Player options -->
{vidply.privacySettings}   <!-- Privacy layer settings per service -->
{vidply.poster}            <!-- Poster URL of a single item -->
```

`PlayerTemplateDataBuilder::build()` contains the complete list.

### Listview & detail (Mediathek-style CEs)

- **`ListviewProcessor`** — `mpc_vidply_listview`; builds `listview.rows` with
  cards, pagination flags, sort defaults, etc. See
  `Documentation/Listview.md` (routing, i18n, editor fields).
- **`DetailProcessor`** — `mpc_vidply_detail`; builds `detail.*` and player
  data for the detail page. Template: `Detail.html` + `Listview` CSS when
  shared. The related shelf is loaded only if `tt_content.tx_mpcvidply_show_related`
  is enabled (default `1`); when off, `detail.related` is empty.

**Templates / partials:** `Templates/Listview.html`, `Partials/Listview/*`.

`MediaCardBuilder` builds the card data for both, so listview cards and related
media share the same fields.

### Shared services

| Service | Responsibility |
|---------|----------------|
| `MediaCardBuilder` | Card data (title, poster, duration, detail link) |
| `FileReferencePrefetcher` | Loads file references in one query, incl. the default-language poster for translations |
| `SiteRecordScope` | Limits media and detail pages to the current site |
| `MediaCacheTagger` | Tags pages so they are updated when media or privacy settings change, and respects start and end times |
| `TitleComparator` | Sorts titles by the rules of the site language |

**Use dependency injection.** The services require their constructor arguments,
so `new MediaRepository()` without arguments fails. Let TYPO3 inject them:

```php
final class MyService
{
    public function __construct(
        private readonly MediaRepository $mediaRepository,
    ) {}
}
```

Most services are private in the container, so `GeneralUtility::makeInstance()`
does not provide their dependencies either.

---

## Template Structure

### Main Template

`Resources/Private/Templates/VidPly.html`

### Partials

| Partial | Purpose |
|---------|---------|
| `VidPly/Assets.html` | Conditional asset registration |
| `VidPly/MediaPlayer.html` | The `<video>` / `<audio>` element (`mediaKind`) |
| `VidPly/VideoSources.html` | `<source>` elements for video |
| `VidPly/AudioSources.html` | `<source>` elements for audio |
| `VidPly/Tracks.html` | Caption/chapter `<track>` elements |
| `VidPly/MetadataScripts.html` | JSON-LD accessibility metadata |
| `VidPly/PrivacyLayer.html` | GDPR consent overlay |

### Customization

Override templates in your sitepackage:

```typoscript
tt_content.mpc_vidply {
    templateRootPaths.20 = EXT:my_sitepackage/Resources/Private/Templates/
    partialRootPaths.20 = EXT:my_sitepackage/Resources/Private/Partials/
}
```

---

## JavaScript Architecture

### Conditional Loading

VidPly only loads JavaScript needed for current media types:

| Scenario | Assets Loaded |
|----------|---------------|
| Single SoundCloud, or YouTube/Vimeo with `embedChrome: provider` | `PrivacyLayer.min.js` + `privacy-layer.min.css` |
| Single YouTube/Vimeo (default `embedChrome: vidply`) | `PlaylistInit.min.js` (imports the player + chunks), `privacy-layer.min.css` |
| Local video/audio or playlist | `PlaylistInit.min.js` (imports the player + chunks) |
| HLS streaming | Also `hls.min.js` |
| DASH streaming | Also `dash.all.min.js` |

The standalone external-service path avoids the player bundle. Measure current transfer sizes in the browser Network
panel; code-split chunks depend on the active renderer. See [AssetLoading.md](AssetLoading.md) for the full matrix.

### Files

| File | Purpose |
|------|---------|
| `PrivacyLayer.min.js` | GDPR consent for single external services without the player |
| `PlaylistInit.min.js` | Player initialization, playlist UI and external-service privacy flow |
| `hls.min.js` | hls.js **1.7.4** for adaptive HLS streaming (Chrome / Firefox / Edge / desktop Safari) |
| `dash.all.min.js` | dash.js **5.3.0** (modern UMD) for MPEG-DASH streaming |
| `vidply/*.js` | Core player (compiled TypeScript → ESM, code-split; see the bundled entry's version banner) |

### Player Initialization

```javascript
// This is roughly what `PlaylistInit.js` does internally:
import { Player, PlaylistManager } from './vidply/vidply.esm.min.js';

const player = new Player('#my-player', {
    controls: true,
    keyboard: true,
    responsive: true,
});

// Optional: attach a playlist
const playlist = new PlaylistManager(player, { autoAdvance: true });
```

---

## Privacy Layer

### Implementation

External services (YouTube, Vimeo, SoundCloud) show consent overlay:

1. `PrivacySettingsService` fetches settings from `tx_mpcvidply_privacy_settings` table
2. Template renders poster + play button (no iframe) with database settings
3. `PrivacyLayer.js` / `PlaylistInit.js` handles click
4. On consent: YouTube / Vimeo load inside the VidPly player through its renderers (site setting `mpcVidply.embedChrome: vidply`, default — also for single items); SoundCloud, and YouTube / Vimeo with `embedChrome: provider`, get the provider's own iframe
5. No tracking until user explicitly clicks play

`RenderDecisionResolver::isSingleEmbedInPlayer()` decides the single-item case; the setting reaches the player as the `embedChrome` option (`PlayerOptionsBuilder`). See [SettingsArchitecture.md](SettingsArchitecture.md#controls-for-youtube-and-vimeo-mpcvidplyembedchrome).

### Privacy Settings Service

`Classes/Service/PrivacySettingsService.php` provides:

```php
$privacySettings = $privacySettingsService->getSettingsForService('youtube', $languageId);
// Returns: ['headline', 'intro_text', 'outro_text', 'policy_link', 'link_text', 'button_label']
```

Settings fall back to language file translations if database fields are empty.

### Customize Privacy Notice

**Recommended:** Configure via backend (List Module → Privacy Layer Settings)

**Or override template:** copy `Partials/VidPly/PrivacyLayer.html` to your site package and adapt it. Shortened:

```html
<f:variable name="settings" value="{privacySettings.{service}}" />
<div class="vidply-privacy-layer vidply-privacy-{service}"
     data-vidply-privacy="{service}"
     data-vidply-url="{videoUrl}"
     data-vidply-id="{uniqueId}"
     <f:if condition="{poster}">data-vidply-poster="{poster}"</f:if>>
    <button type="button" class="vidply-privacy-button" aria-label="{settings.button_label}">
        <!-- play icon -->
    </button>
    <div class="vidply-privacy-text">
        <f:if condition="{settings.headline}">
            <h3 class="vidply-privacy-headline">{settings.headline}</h3>
        </f:if>
        <p>
            {settings.intro_text}
            <a href="{settings.policy_link}" class="vidply-privacy-link">{settings.link_text}</a>
            {settings.outro_text}
        </p>
    </div>
</div>
```

Keep the `data-vidply-*` attributes and the class `vidply-privacy-button`. `PrivacyLayer.js` needs them to load the media after the click. `button_label` can be empty; the shipped partial then uses a translated default.

This partial is used for a single SoundCloud item, and for YouTube / Vimeo with `embedChrome: provider`. In the VidPly player and in playlists, `PlaylistInit.js` builds the overlay.

---

## HLS & DASH Streaming

HLS and DASH are not separate media types. Streaming sources (.m3u8 / .mpd) are added as files within the **Video** or **Audio** media type alongside progressive fallbacks.

### Upgrading the bundled player or streaming libraries

Player behaviour and CDN pins are developed in **`.libs/vidply`**. After player changes:

1. `npm run build` in `.libs/vidply`
2. `npm run ship:mpc-vidply` (copies `dist/prod/*.js` and CSS into this extension — do not hand-edit shipped chunks under `Resources/Public/JavaScript/vidply/`)

When bumping **hls.js** or **dash.js**, copy the published release artifacts into:

- `Resources/Public/JavaScript/hls.min.js`
- `Resources/Public/JavaScript/dash.all.min.js`

Then update the CDN pin + Subresource Integrity defaults in `.libs/vidply` (`HLSRenderer.ts` / `DASHRenderer.ts`), rebuild, and ship again. See [HLS-Implementation.md](HLS-Implementation.md) for version details and standalone CDN fallbacks.

### How It Works

**HLS:**
1. Detects `.m3u8` source in media file references (by MIME type or extension)
2. Includes `hls.min.js` (only when needed) — the VidPly bundle uses it on Chrome / Firefox / Edge / desktop Safari for full feature parity
3. On iOS / iPadOS Safari (where MSE is unavailable), VidPly automatically falls back to **native HLS** and bridges the browser's `TextTrack` API into the VidPly captions, transcript and quality menus — no separate code path required
4. Provides quality switching UI
5. Embedded captions from HLS manifest used by default; local VTT files override
6. The HLS renderer also reacts to `Hls.Events.SUBTITLE_FRAG_PROCESSED`, so the interactive transcript stays in sync as new subtitle fragments are loaded for long / live streams

**DASH:**
1. Detects `.mpd` source in media file references (by MIME type or extension)
2. Includes `dash.all.min.js` (only when needed)
3. Initializes dash.js on video/audio element
4. Provides adaptive quality, TTML and WebVTT subtitle support
5. Embedded subtitles from DASH manifest used by default; local VTT files override

**Source priority:** DASH → HLS → progressive (MP4/WebM/MP3/OGG)

### CSP Configuration

`Configuration/ContentSecurityPolicies.php` whitelists streaming domains and the schemes used by `hls.js` / `dash.js`.

**Media and streaming hosts:** add them to `allowedVideoDomains` / `allowedAudioDomains` in the extension configuration. VidPly then adds them to `media-src` and `connect-src`.

**Other sources:** add a `Configuration/ContentSecurityPolicies.php` to your site package:

```php
<?php

use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Directive;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Mutation;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\MutationCollection;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\MutationMode;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\Scope;
use TYPO3\CMS\Core\Security\ContentSecurityPolicy\UriValue;
use TYPO3\CMS\Core\Type\Map;

return Map::fromEntries([
    Scope::frontend(),
    new MutationCollection(
        new Mutation(
            MutationMode::Extend,
            Directive::FrameSrc,
            new UriValue('https://player.example.com')
        ),
    ),
]);
```

> `blob:` is required because `hls.js` / `dash.js` set a `blob:` URL on `<video>.src` while playing. `data:` is required because some HLS variants embed init segments / subtitles inline as data URIs.

---

## Extending VidPly

### Add Custom Media Type

1. **Extend TCA** (`Configuration/TCA/Overrides/tx_mpcvidply_media.php`):

```php
$GLOBALS['TCA']['tx_mpcvidply_media']['columns']['media_type']['config']['items'][] = [
    'label' => 'My Service',
    'value' => 'myservice',
];

$GLOBALS['TCA']['tx_mpcvidply_media']['types']['myservice'] = [
    'showitem' => '...',
];
```

2. **Update DataProcessor** to handle new type

3. **Create Partial** for rendering

### Custom Player Options

Prefer dedicated `checkboxToggle` fields on `tt_content` for new on/off player
settings. In a `type=check` field, the position of an item decides its bit, not
its `value`. The seven shipped items use the bits 1 to 64, so an eighth item gets
128:

```php
$GLOBALS['TCA']['tt_content']['columns']['tx_mpcvidply_options']['config']['items'][] = [
    'label' => 'My Option',
    'value' => 128,  // 2 ** 7, the eighth item
];
```

`PlayerOptionsBuilder` only knows the shipped options. Read your own bit from
`data.tx_mpcvidply_options` in your own DataProcessor.

---

## Debugging

### Common Issues

| Issue | Solution |
|-------|----------|
| Media not showing | Check `tx_mpcvidply_media` record not hidden |
| MM relation broken | Check `tx_mpcvidply_content_media_mm` table |
| JS not loading | Check browser console; verify TypoScript |
| HLS not working | Check CORS headers on .m3u8; verify source file is in media record |
| DASH not working | Check CORS headers on .mpd; verify source file is in media record; verify dash.js loads |
| Privacy layer stuck | Clear caches; check PrivacyLayer.js |

### Useful Queries

```sql
-- Check media records
SELECT uid, title, media_type, hidden FROM tx_mpcvidply_media;

-- Check MM relations
SELECT * FROM tx_mpcvidply_content_media_mm WHERE uid_local = [tt_content.uid];

-- Check file references
SELECT * FROM sys_file_reference WHERE tablenames = 'tx_mpcvidply_media';
```

### Debug Mode

Enable TYPO3 debug mode to see detailed errors:

```php
$GLOBALS['TYPO3_CONF_VARS']['BE']['debug'] = true;
$GLOBALS['TYPO3_CONF_VARS']['FE']['debug'] = true;
```

---

## Structured data (JSON-LD)

VidPly emits `schema.org` structured data for its media so pages are eligible for
Google video/audio rich results. The output is built in the page `<head>`, not in
the content element template.

- **What is emitted**
  - Detail views and single-media pages: one `VideoObject` (or `AudioObject` for
    `audio`/`soundcloud`).
  - Gallery pages with several distinct media: an `ItemList` of embedded
    `VideoObject`/`AudioObject` nodes. Inline `mpc_vidply` players (including
    playlists) and `mpc_vidply_listview` shelves are both included and deduplicated
    by their default-language media UID.
  - Fields map from the media record: `name`, `description`, `duration` (ISO 8601),
    `thumbnailUrl`, `uploadDate`, plus `contentUrl`/`embedUrl` resolved per media type.

- **`contentUrl` and adaptive streaming**: HLS/DASH manifests are not progressive
  files, so no `contentUrl` is emitted for HLS/DASH-only sources (the `embedUrl`
  still points at the watch page). Progressive MP4/WebM/MP3/OGG sources are used
  when available.

- **Watch URL resolution** (in priority order): the detail page configured on a
  listview (`tx_mpcvidply_detail_page`), a `mpc_vidply_detail` element on the same
  page, then the first detail page of the site; otherwise a `#media-<uid>` fragment on
  the current page.

- **With and without mp-core**
  - Standalone: a dedicated `<script type="application/ld+json">` is rendered from
    `page.headerData` using a CSP nonce.
  - With `mp_core` loaded: the node is merged into mp-core's `@graph` and linked via
    `WebPage.mainEntity`, so only a single JSON-LD script is output. If mp-core
    produces no usable `@graph`, VidPly falls back to a standalone document.

- **Disabling**: set the site setting `structuredDataEnabled` to `false` to suppress
  all VidPly JSON-LD for that site (defaults to enabled). Add to
  `config/sites/<site>/config.yaml` if your Site Set does not define it.

- **With mp-core**: when mp-core emits JSON-LD, VidPly merges into its `@graph`.
  mp-core may also require `seo.schema.enabled` — both toggles must be true for
  mp-core's global structured-data path. See [Integrations.md → Structured data](Integrations.md#structured-data-json-ld-with-mp-core).

---

## Automated Tests

The extension ships a PHPUnit suite built on `typo3/testing-framework`:

- **Unit tests** (`Tests/Unit/`, config `phpunit.xml.dist`) — fast, no database.
- **Functional tests** (`Tests/Functional/`, config `Build/FunctionalTests.xml`) — exercise the database/FAL code (repository, services, processors, previews) and the frontend output. They use SQLite unless you configure another database.
- **JavaScript tests** (`Tests/JavaScript/`) — run with Vitest.

### Setup (once)

Install the extension's own dev dependencies into a self-contained `.Build/` tree (from the **extension root** — the directory containing this package's `composer.json`):

```bash
# From the mpcore project root on the host
ddev composer install --working-dir=packages/mpc-vidply
```

SQLite needs no further setup. To run the functional tests against the DDEV database instead, allow the `db` user once to create throwaway `db_*` databases:

```bash
ddev exec 'mysql -uroot -proot -e "GRANT ALL ON \`db_%\`.* TO \`db\`@\`%\`; FLUSH PRIVILEGES;"'
```

### Run

```bash
# From the mpcore project root on the host
ddev exec 'cd packages/mpc-vidply && composer test:unit'
ddev exec 'cd packages/mpc-vidply && composer test:functional'

# Optional: functional tests against the DDEV `db` service
ddev exec 'cd packages/mpc-vidply && \
  typo3DatabaseDriver=mysqli typo3DatabaseHost=db typo3DatabaseName=db \
  typo3DatabaseUsername=db typo3DatabasePassword=db \
  .Build/bin/phpunit -c Build/FunctionalTests.xml'
```

JavaScript tests run from the extension root with `npm test`.

### Coverage

Enable a coverage driver (`ddev xdebug on`, or install pcov) and add a coverage flag:

```bash
ddev exec 'cd packages/mpc-vidply && XDEBUG_MODE=coverage .Build/bin/phpunit -c phpunit.xml.dist --coverage-text --coverage-html .Build/coverage'
```

---

## Further reading

Audience-based navigation and the full document list: **[Documentation/README.md](README.md)**.

---

## External Resources

- [TYPO3 Documentation](https://docs.typo3.org/)
- [HLS.js](https://github.com/video-dev/hls.js/)
- [dash.js](https://github.com/Dash-Industry-Forum/dash.js/)
- [WebVTT Validator](https://quuz.org/webvtt/)
- [WCAG 2.2 Media Guidelines](https://www.w3.org/WAI/media/av/)

---

## Quick Reference

### Install

```bash
composer require mpc/mpc-vidply
# → Database update → Include Site Set → Clear caches
```

### Key Files

| What | Where |
|------|-------|
| Media TCA | `Configuration/TCA/tx_mpcvidply_media.php` |
| Content TCA | `Configuration/TCA/Overrides/tt_content.php` |
| DataProcessor | `Classes/DataProcessing/VidPlyProcessor.php` |
| Player services | `Classes/Service/Player/` |
| Privacy Service | `Classes/Service/PrivacySettingsService.php` |
| Main Template | `Resources/Private/Templates/VidPly.html` |
| Privacy JS | `Resources/Public/JavaScript/PrivacyLayer.js` |
| Privacy CSS | `Resources/Public/Css/privacy-layer.css` |

### Database

```sql
-- Tables
tx_mpcvidply_media          -- Media library
tx_mpcvidply_content_media_mm -- Content-to-media relation
tx_mpcvidply_privacy_settings -- Privacy layer configuration
tx_mpcvidply_listview_row   -- Listview rows (shelves)
tx_mpcvidply_listview_row_media_mm -- Manually selected media of a row
```

---

**Requirements:** TYPO3 `^13.4.29 || ^14.3` | PHP `>=8.3 <8.7`. See `composer.json` for the current extension version and the bundled player's entry banner for its version.

