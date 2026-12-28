import { afterEach, describe, expect, it } from 'vitest';
import '../../Resources/Public/JavaScript/PrivacyLayer.js';

const loadEmbed = (attributes = '') => {
    document.body.innerHTML = `
        <div data-vidply-privacy="vimeo" data-vidply-url="https://vimeo.com/123456" data-vidply-id="layer-1" ${attributes}>
            <button class="vidply-privacy-button" type="button"></button>
        </div>`;
    window.VidPlyPrivacy.scanLayers(document);
    document.querySelector('.vidply-privacy-button').click();

    return document.querySelector('iframe');
};

afterEach(() => {
    document.body.replaceChildren();
});

describe('privacy layer iframe title', () => {
    it('uses the translated title of the template', () => {
        expect(loadEmbed('data-vidply-iframe-title="Vimeo-Videoplayer"').title).toBe('Vimeo-Videoplayer');
    });

    it('falls back to English for templates without the attribute', () => {
        expect(loadEmbed().title).toBe('Vimeo video player');
    });
});
