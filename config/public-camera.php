<?php

return [
    'enabled' => env('SENTRA_PUBLIC_CAMERA', true),
    'name' => 'Simpang Gunung Agung',
    'location' => 'Denpasar · ATCS Dishub Kota Denpasar',
    'embed_url' => 'https://atcs.denpasarkota.go.id/stream/A001GUNUNGAGUNGPTZ/',
    'playlist_url' => 'https://atcs.denpasarkota.go.id/stream/A001GUNUNGAGUNGPTZ/stream.m3u8',
    'additional' => [
        ['id' => 'kapten-sujana', 'name' => 'Simpang Kapten Sujana', 'stream' => 'A002KAPTENSUJANAPTZ'],
        ['id' => 'gunung-salak', 'name' => 'Simpang Gunung Salak', 'stream' => 'A003GUNUNGSALAKPTZ'],
        ['id' => 'teuku-umar', 'name' => 'Simpang Teuku Umar 1', 'stream' => 'A004TEUKUUMARPTZ1'],
    ],
    'source_url' => 'https://atcs.denpasarkota.go.id/#cctv-live',
];
