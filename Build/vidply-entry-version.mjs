/**
 * The player entry keeps a fixed file name (its chunks are content-hashed), and
 * _assets/* is served `immutable`, so a plain import would stay cached after an
 * update. TYPO3 only cache-busts the importing <script>, hence the content hash.
 */

import { createHash } from 'node:crypto';
import { readFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const packageRoot = resolve(dirname(fileURLToPath(import.meta.url)), '..');

export const javaScriptDir = join(packageRoot, 'Resources', 'Public', 'JavaScript');

export const VIDPLY_ENTRY = './vidply/vidply.esm.min.js';

export function vidplyEntryVersion() {
    const content = readFileSync(join(javaScriptDir, VIDPLY_ENTRY));
    return createHash('sha256').update(content).digest('hex').slice(0, 12);
}

export function versionedVidplyEntry() {
    return `${VIDPLY_ENTRY}?v=${vidplyEntryVersion()}`;
}
