<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $camera['name'] }} · {{ $camera['source_name'] }}</title>
    <style>
        * { box-sizing: border-box; }
        html, body { width: 100%; height: 100%; margin: 0; overflow: hidden; background: #0a0f15; color: #edf2f8; font: 13px/1.6 system-ui, sans-serif; }
        video { display: block; width: 100%; height: 100%; object-fit: contain; }
        #notice { position: absolute; inset: 0; display: grid; align-content: center; justify-items: center; padding: 16px; text-align: center; background: #0a0f15dc; }
        #notice[hidden], button[hidden] { display: none; }
        p { margin: 0; }
        button { margin-top: 10px; border: 1px solid #718299; background: #28384b; color: white; padding: 8px 16px; border-radius: 6px; cursor: pointer; }
        button:focus-visible { outline: 3px solid #e7819b; outline-offset: 3px; }
    </style>
</head>
<body>
    <video id="live-video" muted autoplay playsinline controls aria-label="{{ $camera['name'] }}"></video>
    <div id="notice" role="status"><p id="message">Menghubungkan tayangan…</p><button id="retry" hidden>Putar kembali</button></div>
    <script>window.SENTRA_PUBLIC_PLAYER = {{ Illuminate\Support\Js::from(['url' => $camera['stream_url']]) }};</script>
    <script src="{{ asset('assets/hls.min.js') }}"></script>
    <script src="{{ asset('assets/public-player.js') }}?v=20261101-1"></script>
</body>
</html>
