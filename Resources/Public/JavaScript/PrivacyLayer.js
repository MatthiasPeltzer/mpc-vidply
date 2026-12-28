/**
 * VidPlay Privacy Layer
 * Handles lazy-loading of external service iframes (YouTube, Vimeo, SoundCloud)
 * for GDPR/privacy compliance.
 *
 * Only loads external content after the user consents (click).
 *
 * Also provides a shared consent state for playlist integration.
 */

import { bootstrap, resolveScope } from './shared/bootstrap.js';
import { privacyConsent } from './shared/consent.js';
import { extractMediaId } from './shared/media-services.js';
import { isIOS } from './shared/platform.js';
import { sanitizeCssUrl } from './shared/url-safety.js';
import {
    applyYoutubeEmbedReferrerPolicy,
    buildYoutubePrivacyEmbedUrl,
    createYoutubeIosLanFallback,
    shouldUseYoutubeIosLanFallback
} from './shared/youtube-embed.js';

(function () {
    'use strict';

    // Constants
    const ASPECT_RATIO_16_9 = '56.25%';
    const SAFE_ID_PATTERN = /^[a-zA-Z0-9_-]+$/;
    const YOUTUBE_ID_PATTERN = /^[a-zA-Z0-9_-]{1,20}$/;
    const initializedLayers = new WeakSet();

    /**
     * Apply the poster as a background image at runtime.
     *
     * Previously emitted as an inline style attribute in PrivacyLayer.html;
     * setting it via element.style here keeps the markup free of inline styles
     * so the CSP no longer needs style-src 'unsafe-inline'. The URL is already
     * sanitized server-side; we re-validate it client-side as defense in depth.
     */
    const applyPosterBackground = (layer) => {
        const safe = sanitizeCssUrl(layer.getAttribute('data-vidply-poster'));
        if (!safe) return;
        layer.style.setProperty('background-image', `url("${safe}")`);
        layer.style.setProperty('background-size', 'cover');
        layer.style.setProperty('background-position', 'center');
    };

    /**
     * iOS does not carry the consent click's user gesture into a freshly created
     * cross-origin iframe, so an unmuted `autoplay=1` embed is refused inside the
     * provider's frame — YouTube in particular reports that as its own error
     * panel rather than falling back to a paused player. Asking for autoplay only
     * where the browser can honour it leaves iOS visitors with a ready-to-play
     * embed they start with a second tap, which is a real in-frame gesture.
     */
    // Sandbox tokens retain only the capabilities each embed actually needs:
    // - allow-scripts + allow-same-origin: the provider's own JS runtime
    // - allow-popups + allow-popups-to-escape-sandbox: "watch on YouTube" / "open in Vimeo" links
    // We intentionally omit allow-top-navigation so a malicious embed cannot redirect the host page.
    // `allow-presentation` is deliberately absent: WebKit rejects it as an invalid
    // sandbox flag and logs a parse error for the whole attribute.
    const IFRAME_CONFIGS = {
        youtube: {
            url: (id, autoplay) => buildYoutubePrivacyEmbedUrl(id, { autoplay }),
            allow: 'accelerometer; autoplay; clipboard-write; encrypted-media; gyroscope; picture-in-picture'
            // No sandbox — YouTube’s official embed is unsandboxed; WebKit/iOS often fails inside a sandboxed YT iframe.
        },
        vimeo: {
            url: (id, autoplay) => `https://player.vimeo.com/video/${id}?autoplay=${autoplay ? 1 : 0}&title=0&byline=0&portrait=0`,
            allow: 'autoplay; fullscreen; picture-in-picture',
            sandbox: 'allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox'
        },
        soundcloud: {
            url: (url, autoplay) => `https://w.soundcloud.com/player/?url=${url}&auto_play=${autoplay ? 'true' : 'false'}&hide_related=true&show_comments=false&show_user=true&show_reposts=false&show_teaser=false&visual=true`,
            allow: 'autoplay',
            sandbox: 'allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox'
        }
    };

    /**
     * Create iframe element for a service using DOM APIs (no innerHTML)
     */
    function createIframeElement(service, mediaId, containerId) {
        const config = IFRAME_CONFIGS[service];
        if (!config) return null;

        if (containerId && !SAFE_ID_PATTERN.test(containerId)) return null;
        if (service === 'youtube' && !YOUTUBE_ID_PATTERN.test(mediaId)) return null;
        if (service === 'vimeo' && !/^\d+$/.test(mediaId)) return null;

        const iframe = document.createElement('iframe');
        if (containerId) iframe.id = containerId;
        const embedUrl = config.url(mediaId, !isIOS());
        iframe.setAttribute('allow', config.allow);
        if (config.sandbox) {
            iframe.setAttribute('sandbox', config.sandbox);
        }
        if (service === 'youtube') {
            applyYoutubeEmbedReferrerPolicy(iframe);
        } else {
            iframe.setAttribute('referrerpolicy', 'strict-origin-when-cross-origin');
        }
        // Eager load on consent click — lazy iframes can miss iOS Safari’s user-gesture window for autoplay.
        iframe.setAttribute('loading', 'eager');
        iframe.setAttribute('allowfullscreen', '');
        iframe.style.cssText = 'position:absolute;top:0;left:0;width:100%;height:100%';

        if (service === 'soundcloud') {
            iframe.setAttribute('scrolling', 'no');
            iframe.setAttribute('frameborder', 'no');
        } else {
            iframe.width = '100%';
            iframe.height = '100%';
            iframe.setAttribute('frameborder', '0');
        }

        return { iframe, embedUrl };
    }

    /**
     * Apply aspect ratio container styles
     */
    function applyAspectRatioStyles(element) {
        Object.assign(element.style, {
            position: 'relative',
            paddingBottom: ASPECT_RATIO_16_9,
            height: '0',
            width: '100%'
        });
    }


    /**
     * Handle privacy layer click
     *
     * @returns {boolean} Whether the layer was replaced by the embed. Nothing
     *     is changed (no consent stored) when the embed cannot be built, so
     *     the button keeps working.
     */
    function handlePrivacyClick(layer) {
        const service = layer.getAttribute('data-vidply-privacy');
        const url = layer.getAttribute('data-vidply-url');
        const containerId = layer.getAttribute('data-vidply-id');

        if (!url || !containerId) {
            console.error('VidPlay Privacy Layer: Missing URL or container ID');
            return false;
        }

        const mediaId = extractMediaId(url, service);
        if (!mediaId) {
            console.error('VidPlay Privacy Layer: Invalid URL for service', service);
            return false;
        }

        if (service === 'youtube' && shouldUseYoutubeIosLanFallback()) {
            privacyConsent.setConsent(service);
            applyAspectRatioStyles(layer);
            layer.replaceChildren(createYoutubeIosLanFallback(document, mediaId));
            return true;
        }

        const built = createIframeElement(service, mediaId, containerId);
        if (!built) {
            console.error('VidPlay Privacy Layer: Could not create iframe for service', service);
            return false;
        }

        privacyConsent.setConsent(service);
        applyAspectRatioStyles(layer);

        const { iframe, embedUrl } = built;
        // The template provides the translated title. The English text covers
        // site packages that override the partial without the attribute.
        const titleMap = {youtube: 'YouTube video player', vimeo: 'Vimeo video player', soundcloud: 'SoundCloud audio player'};
        iframe.title = layer.getAttribute('data-vidply-iframe-title') || titleMap[service] || 'Embedded media player';

        layer.replaceChildren(iframe);
        // Assign src after mount so WebKit ties navigation to the consent click (autoplay=1).
        iframe.src = embedUrl;
        // Do not focus the cross-origin iframe on iOS — it can swallow the next
        // tap the visitor needs on YouTube's in-frame play control.
        if (!isIOS()) {
            iframe.focus({ preventScroll: true });
        }

        return true;
    }

    /**
     * Initialize privacy layers within a DOM subtree.
     *
     * @param {ParentNode} [root=document]
     */
    function initPrivacyLayers(root = document) {
        const scope = resolveScope(root);

        scope.querySelectorAll('[data-vidply-privacy]').forEach(layer => {
            if (initializedLayers.has(layer)) return;
            initializedLayers.add(layer);

            applyPosterBackground(layer);

            const button = layer.querySelector('.vidply-privacy-button');
            if (!button) return;

            // Only a successful load locks the button; after a failure it
            // stays usable instead of going dead.
            let loaded = false;
            button.addEventListener('click', () => {
                if (loaded) return;
                loaded = handlePrivacyClick(layer);
            });
        });
    }

    window.VidPlyPrivacy = window.VidPlyPrivacy || {};
    window.VidPlyPrivacy.scanLayers = initPrivacyLayers;

    bootstrap(initPrivacyLayers);

    // Vue/Swiper containers that were already hydrated before this script ran
    // never fire the dynamic-content event, so catch up with them once.
    document.querySelectorAll('[data-container="vue"].swiper-vue-ready').forEach((root) => {
        initPrivacyLayers(root);
    });

})();
