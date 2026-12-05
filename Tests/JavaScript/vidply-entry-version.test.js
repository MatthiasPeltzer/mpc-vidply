import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';
import { javaScriptDir, versionedVidplyEntry } from '../../Build/vidply-entry-version.mjs';

describe('PlaylistInit.min.js', () => {
    it('imports the shipped vidply entry with its current content hash', () => {
        const bundle = readFileSync(join(javaScriptDir, 'PlaylistInit.min.js'), 'utf8');
        const specifiers = [...bundle.matchAll(/from\s*"(\.\/vidply\/vidply\.esm\.min\.js[^"]*)"/g)].map(
            (match) => match[1],
        );

        // Rebuild with `npm run build:js` after shipping a new vidply player.
        expect(specifiers).toEqual([versionedVidplyEntry()]);
    });
});
