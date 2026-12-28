import { afterEach, describe, expect, it } from 'vitest';
import { getAlivePlayers } from '../../../Resources/Public/JavaScript/playlist/player-registry.js';
import { initializePlaylistElement } from '../../../Resources/Public/JavaScript/playlist/playlist-player.js';

/** Builds its control bar from the options, like the real player. */
class FakePlayer {
    constructor(element, options) {
        this.element = element;
        this.options = { speedButton: true, helpButton: true, ...options };
        this.controlBar = {
            controls: {
                speed: this.options.speedButton ? document.createElement('button') : null,
                help: this.options.helpButton ? document.createElement('button') : null,
            },
        };
    }

    on(event, callback) {
        if (event === 'ready') {
            callback();
        }
    }

    off() {}
}

/** Replaces the player when the element type changes, like PlaylistManager. */
class FakePlaylistManager {
    constructor(player, options) {
        this.player = player;
        this.options = options;
        this.tracks = options.tracks;
        this.currentIndex = 0;
    }

    getCurrentTrack() {
        return this.tracks[this.currentIndex];
    }

    loadTrack(index) {
        const kind = (track) => track.type.split('/')[0];
        if (kind(this.tracks[index]) !== kind(this.getCurrentTrack())) {
            this.player = new this.options.PlayerClass(document.createElement('div'), { ...this.player.options });
        }
        this.currentIndex = index;
    }

    handleTrackError() {}
}

const isHidden = (button) => button === null || button.style.display === 'none';

const createPlaylist = () => {
    const tracks = [
        { src: '/a.mp3', type: 'audio/mpeg' },
        { src: '/b.mp4', type: 'video/mp4', hideSpeedButton: true, hideHelpButton: true },
        { src: '/c.mp4', type: 'video/mp4', hideSpeedButton: true },
    ];
    document.body.innerHTML = '<div class="vidply-wrapper"><audio id="player"></audio></div>';
    const element = document.getElementById('player');
    element.dataset.playlist = JSON.stringify(tracks);
    initializePlaylistElement(element, { Player: FakePlayer, PlaylistManager: FakePlaylistManager });

    return element._vidplyPlaylist;
};

afterEach(() => {
    document.body.replaceChildren();
});

describe('mixed playlists that replace the player', () => {
    it('hides the buttons of a track on the replaced player', () => {
        const playlist = createPlaylist();
        const firstPlayer = playlist.player;

        playlist.loadTrack(1);

        expect(playlist.player).not.toBe(firstPlayer);
        expect(isHidden(playlist.player.controlBar.controls.speed)).toBe(true);
        expect(isHidden(playlist.player.controlBar.controls.help)).toBe(true);
    });

    it('keeps following the current player after several replacements', () => {
        const playlist = createPlaylist();

        playlist.loadTrack(1);
        playlist.loadTrack(0);
        expect(isHidden(playlist.player.controlBar.controls.speed)).toBe(false);

        playlist.loadTrack(2);
        expect(isHidden(playlist.player.controlBar.controls.speed)).toBe(true);
        expect(isHidden(playlist.player.controlBar.controls.help)).toBe(false);
    });

    it('registers the replacement for theme sync and sliders', () => {
        const playlist = createPlaylist();

        playlist.loadTrack(1);

        expect(getAlivePlayers()).toContain(playlist.player);
    });
});
