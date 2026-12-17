# Conditional Asset Loading

VidPly intelligently loads only the JavaScript assets needed for your specific media types, improving performance by avoiding unnecessary downloads.

## How It Works

The DataProcessor analyzes media items and sets flags indicating which assets are required (`RenderDecisionResolver::resolveAssetFlags()`):

| Flag | Loads | When |
|------|-------|------|
| `needsPrivacyLayer` | `privacy-layer.min.css`; `PrivacyLayer.min.js` only without `needsPlaylist` | YouTube, Vimeo, or SoundCloud present |
| `needsVidPlay` | Player imported by `PlaylistInit.min.js` (`vidply/vidply.esm.min.js` + code-split chunks) | Local video or audio, every playlist, and single YouTube / Vimeo items while `mpcVidply.embedChrome` is `vidply` (default) |
| `needsPlaylist` | `PlaylistInit.min.js` (imports the player) | Whenever the VidPly core is needed (player initialization, playlists) |
| `needsHLS` | hls.js **1.7.4** (`hls.min.js`) | HLS source (.m3u8) detected in media files |
| `needsDASH` | dash.js **5.3.0** (`dash.all.min.js`, modern UMD) | DASH source (.mpd) detected in media files |

The episode layouts add two more assets, loaded by `VidPly/EpisodeLayout.html`
rather than by a flag: `episode.min.css` and `EpisodeInit.min.js` (wires the
card's play button to the player). They are only emitted when the content
element's Layout field is `card` or `episodes`.

**CSS always loads** — `vidply.min.css` is included for consistent styling. It also contains the styles for the centered buffering spinner (`.vidply-loading` / `.vidply-buffering`) and the download button.

**YouTube and Vimeo play inside the VidPly player by default** — Single YouTube / Vimeo items load the VidPly core through `PlaylistInit.min.js`, which handles the privacy overlay, so they get the VidPly control bar, captions and transcript after consent. Set the site setting `mpcVidply.embedChrome` to `provider` to keep them on the lighter privacy-layer-only path with the provider's own player (see [SettingsArchitecture.md](SettingsArchitecture.md#controls-for-youtube-and-vimeo-mpcvidplyembedchrome)).

**SoundCloud uses the privacy-layer path by default** — Single SoundCloud media items load `PrivacyLayer.min.js` + `privacy-layer.min.css` (not the VidPly core), because the SoundCloud Widget iframe brings its own UI. Playlists with SoundCloud load `PlaylistInit.min.js`, which handles their external-service privacy flow. See [PrivacyLayer.md → Switch SoundCloud to Renderer Mode](PrivacyLayer.md#switch-soundcloud-to-renderer-mode-advanced) for opting in.

## Examples

### Single YouTube / Vimeo Item (default, `embedChrome: vidply`)
**Loaded:**
- vidply.min.css
- privacy-layer.min.css
- VidPly player (`vidply/vidply.esm.min.js` + chunks; the YouTube / Vimeo renderer is loaded after consent)
- PlaylistInit.min.js (player initialization and privacy overlay)

**Not Loaded:**
- hls.js
- dash.js

### Single SoundCloud Item, or Single YouTube / Vimeo with `embedChrome: provider`
**Loaded:**
- vidply.min.css (styling, incl. spinner & download button styles)
- privacy-layer.min.css (privacy layer styles)
- PrivacyLayer.min.js (consent handling, mounts the service iframe after consent)

**Not Loaded:**
- VidPly player core (and therefore not the bundled `SoundCloudRenderer` either — see [PrivacyLayer.md](PrivacyLayer.md#switch-soundcloud-to-renderer-mode-advanced) for the renderer-mode opt-in)
- PlaylistInit.min.js
- hls.js
- dash.js

### Single Local MP4 Video
**Loaded:**
- vidply.min.css
- VidPly player (`vidply/vidply.esm.min.js` + chunks)
- PlaylistInit.min.js (imports and initializes the player)

**Not Loaded:**
- PrivacyLayer.min.js
- hls.js

### Video with HLS Source
**Loaded:**
- vidply.min.css
- VidPly player
- PlaylistInit.min.js
- hls.js (adaptive streaming)

**Not Loaded:**
- PrivacyLayer.min.js
- dash.js

### Video with DASH Source
**Loaded:**
- vidply.min.css
- VidPly player
- PlaylistInit.min.js
- dash.js (MPEG-DASH streaming)

**Not Loaded:**
- PrivacyLayer.min.js
- hls.js

### Playlist with 3 MP4 Videos
**Loaded:**
- vidply.min.css
- VidPly player
- PlaylistInit.min.js (playlist + player)

**Not Loaded:**
- PrivacyLayer.min.js
- hls.js

### Mixed Playlist (YouTube + Vimeo + SoundCloud)
**Loaded:**
- vidply.min.css
- privacy-layer.min.css
- VidPly player (playlist UI; YouTube / Vimeo tracks play through its renderers)
- PlaylistInit.min.js (playlist management and external-service privacy flow)

**Not Loaded:**
- hls.js
- dash.js

### Mixed Playlist (Local MP4 + YouTube)
**Loaded:**
- vidply.min.css
- privacy-layer.min.css
- VidPly core (for the MP4 item — also brings the buffering spinner, download button and SoundCloud renderer along, even though they aren't all used)
- PlaylistInit.min.js (also handles privacy for the YouTube item)

## Performance Impact

The privacy-layer-only path avoids the player bundle. Local playback loads the player without streaming libraries;
HLS and DASH add their respective vendored libraries when required. For current transfer sizes, inspect the browser
Network panel with compression enabled: the player imports different chunks depending on the active renderer, and
the totals change when the player is rebuilt.

## Implementation

### DataProcessor (VidPlyProcessor.php → RenderDecisionResolver.php)

```php
// $serviceType: 'youtube' | 'vimeo' | 'soundcloud' for a single external item, null otherwise.
// $singleEmbedInPlayer: true for a single YouTube/Vimeo item while embedChrome is 'vidply'
// (always false for SoundCloud, whose chrome is fixed to 'provider').
$isPlaylist = $trackResult['isPlaylist'];
$needsPrivacyLayer = $serviceType !== null || ($isPlaylist && $trackResult['hasExternalMedia']);
$needsVidPlay = $isPlaylist || $serviceType === null || $singleEmbedInPlayer;
$needsPlaylist = $isPlaylist || $needsVidPlay;

// HLS and DASH streams are detected by MIME type on every track and its sources
// (MediaMimeType::isHls() / MediaMimeType::isDash()).
```

### Template (Partials/VidPly/Player.html)

```html
<f:render partial="VidPly/Assets" arguments="{
    needsPrivacyLayer: vidply.needsPrivacyLayer,
    needsVidPlay: vidply.needsVidPlay,
    needsPlaylist: vidply.needsPlaylist,
    needsHLS: vidply.needsHLS,
    needsDASH: vidply.needsDASH
}" />
```

### Assets Partial (VidPly/Assets.html)

```html
<!-- Privacy Layer JS is emitted only for external services without PlaylistInit -->
<f:if condition="{needsPrivacyLayer}">
    <f:asset.css identifier="vidplyPrivacyLayerCSS" href="EXT:mpc_vidply/Resources/Public/Css/privacy-layer.min.css"/>
    <f:if condition="!{needsPlaylist}">
        <f:asset.script identifier="vidPlyPrivacy" src="EXT:mpc_vidply/Resources/Public/JavaScript/PrivacyLayer.min.js" defer="true"/>
    </f:if>
</f:if>

<!-- HLS.js 1.7.4 - only for HLS streams -->
<f:if condition="{needsHLS}">
    <f:asset.script identifier="vidPlyHLS" src="EXT:mpc_vidply/Resources/Public/JavaScript/hls.min.js" defer="true"/>
</f:if>

<!-- dash.js 5.3.0 (modern UMD) - only for DASH streams -->
<f:if condition="{needsDASH}">
    <f:asset.script identifier="vidPlyDASH" src="EXT:mpc_vidply/Resources/Public/JavaScript/dash.all.min.js" defer="true"/>
</f:if>

<!-- PlaylistInit imports the VidPly core and handles playlists and player initialization -->
<f:if condition="{needsPlaylist}">
    <f:asset.script identifier="playlistInit" src="EXT:mpc_vidply/Resources/Public/JavaScript/PlaylistInit.min.js" type="module"/>
</f:if>
```

## Benefits

1. **Faster Page Load** - Especially for SoundCloud and for YouTube / Vimeo with `embedChrome: provider`
2. **Reduced Bandwidth** - Users only download what they need
3. **Better Caching** - Unused scripts don't pollute browser cache
4. **Automatic** - No configuration needed, works based on media types
5. **Smart Detection** - Per-page optimization based on actual content

## Browser Compatibility

All major browsers support conditional asset loading through TYPO3's Asset API:
- Chrome/Edge 100+
- Firefox 100+
- Safari 15+
- Mobile browsers

## Testing

To verify conditional loading:

1. Open browser DevTools → Network tab
2. Create page with a single SoundCloud item
3. Reload page, check PrivacyLayer.min.js loads (no VidPly core)
4. Create page with a single YouTube video
5. Reload, verify PlaylistInit.min.js imports the VidPly core, while PrivacyLayer.min.js is absent — and no request to YouTube before you click play
6. Create page with local MP4
7. Reload, verify the VidPly core loads but PrivacyLayer.min.js doesn't

## Troubleshooting

**Assets not loading:**
- Clear all TYPO3 caches
- Check browser console for errors
- Verify DataProcessor is registered

**Wrong assets loading:**
- Check media type detection in DataProcessor
- Verify flags are passed to template
- Clear template cache

**External services broken:**
- For a single provider-controlled item, ensure PrivacyLayer.min.js loads; for a playlist or VidPly-controlled item, check PlaylistInit.min.js instead
- Check browser console for JavaScript errors

## Future Enhancements

Potential future optimizations:
- Lazy load CSS (currently always loads)
- Split VidPly core into smaller modules (the SoundCloud renderer, download button and buffering spinner are already lazy-loadable as separate chunks via TypeScript dynamic `import()`s — exposing per-feature flags to the DataProcessor would let us drop them when not needed)
- Preload critical assets based on above-the-fold content
- Service worker for offline caching

