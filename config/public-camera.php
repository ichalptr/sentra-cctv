<?php

return [
    'enabled' => env('SENTRA_PUBLIC_CAMERA', true),
    'id' => 'semarang-thamrin',
    'name' => 'Thamrin Pandanaran 360',
    'location' => 'Semarang · Pantau Semar',
    'source_name' => 'Pantau Semar · Pemkot Semarang',
    'timezone' => 'Asia/Jakarta',
    'max_age_seconds' => 240,
    'stream_url' => 'https://livepantau.semarangkota.go.id/9d5b529f-2f1b-4f33-b341-8757d116223d/index.m3u8',
    'playlist_url' => 'https://livepantau.semarangkota.go.id/9d5b529f-2f1b-4f33-b341-8757d116223d/video1_stream.m3u8',
    'additional' => [
        [
            'id' => 'semarang-ki-mangun', 'name' => 'Ki Mangun Sarkoro',
            'stream_url' => 'https://livepantau.semarangkota.go.id/05cafa69-46a0-45d0-8423-5d5e3360a068/index.m3u8',
            'playlist_url' => 'https://livepantau.semarangkota.go.id/05cafa69-46a0-45d0-8423-5d5e3360a068/video1_stream.m3u8',
        ],
        [
            'id' => 'semarang-bangkong', 'name' => 'Simpang Bangkong',
            'stream_url' => 'https://livepantau.semarangkota.go.id/b8b3b3e3-f64a-41ca-87b5-719e8287be67/index.m3u8',
            'playlist_url' => 'https://livepantau.semarangkota.go.id/b8b3b3e3-f64a-41ca-87b5-719e8287be67/video1_stream.m3u8',
        ],
        [
            'id' => 'semarang-milo', 'name' => 'Simpang Milo',
            'stream_url' => 'https://livepantau.semarangkota.go.id/8823c298-10f2-4e8f-8dc0-354be591d4de/index.m3u8',
            'playlist_url' => 'https://livepantau.semarangkota.go.id/8823c298-10f2-4e8f-8dc0-354be591d4de/video1_stream.m3u8',
        ],
    ],
    'source_url' => 'https://pantausemar.semarangkota.go.id/dashboard?uuid=fc3ed271-787c-4191-a7dd-fc84314a9f71',
];
