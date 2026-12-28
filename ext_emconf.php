<?php

$EM_CONF['mpc_vidply'] = [
    'title' => 'VidPly - Universal, Accessible Video & Audio Player',
    'description' => 'Universal, Accessible Video & Audio Player for TYPO3. Includes support for HTML5 video/audio, YouTube, Vimeo, SoundCloud, HLS and DASH streaming, playlists, captions, transcripts, sign language, and WCAG 2.2 AA accessibility compliance.',
    'category' => 'plugin',
    'author' => 'Matthias Peltzer',
    'author_email' => 'mail@mpeltzer.de',
    'state' => 'stable',
    'version' => '1.3.5',
    'documentation' => 'Documentation/',
    'constraints' => [
        'depends' => [
            'typo3' => '13.4.29-14.99.99',
            'backend' => '13.4.29-14.99.99',
            'frontend' => '13.4.29-14.99.99',
        ],
        'conflicts' => [],
        'suggests' => [],
    ],
];
