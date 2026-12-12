$ErrorActionPreference = 'Stop'
$destination = Join-Path (Split-Path $PSScriptRoot -Parent) 'storage\app\private\bin'
$binary = Join-Path $destination 'ffmpeg.exe'
if (Test-Path -LiteralPath $binary -PathType Leaf) {
    $version = & $binary -version
    if ($LASTEXITCODE -ne 0) { throw 'FFmpeg di folder Sentra gagal dijalankan.' }
    Write-Output $version[0]
    return
}
if (-not [Environment]::Is64BitOperatingSystem) { throw 'Paket ini memerlukan Windows 64-bit.' }
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
$temp = New-Item -ItemType Directory -Path (Join-Path ([IO.Path]::GetTempPath()) ('sentra-ffmpeg-' + [guid]::NewGuid().ToString('N')))
$zip = Join-Path $temp.FullName 'package.zip'
$candidate = Join-Path $temp.FullName 'ffmpeg.exe'
try {
    $metadata = Invoke-RestMethod 'https://pypi.org/pypi/imageio-ffmpeg/0.6.0/json'
    $package = $metadata.urls | Where-Object filename -eq 'imageio_ffmpeg-0.6.0-py3-none-win_amd64.whl'
    if (([uri]$package.url).Host -ne 'files.pythonhosted.org') { throw 'Alamat paket tidak sesuai.' }
    $ProgressPreference = 'SilentlyContinue'
    Invoke-WebRequest -UseBasicParsing -Uri $package.url -OutFile $zip
    if ((Get-FileHash -LiteralPath $zip -Algorithm SHA256).Hash -ne '02FA47C83703C37DF6BFE4896AAB339013F62BF02C5EBF2DCE6DA56AF04FFC0A') {
        throw 'Checksum FFmpeg tidak cocok.'
    }
    Add-Type -AssemblyName System.IO.Compression.FileSystem
    $archive = [IO.Compression.ZipFile]::OpenRead($zip)
    try {
        $entry = $archive.Entries | Where-Object FullName -Match '^imageio_ffmpeg/binaries/ffmpeg[^/]*\.exe$'
        [IO.Compression.ZipFileExtensions]::ExtractToFile($entry, $candidate)
    } finally { $archive.Dispose() }
    $version = & $candidate -version
    if ($LASTEXITCODE -ne 0) { throw 'FFmpeg gagal dijalankan.' }
    Write-Output $version[0]
    [IO.Directory]::CreateDirectory($destination) | Out-Null
    [IO.File]::Move($candidate, $binary)
    Write-Output "FFmpeg siap untuk Playback Sentra di $binary"
} finally {
    foreach ($file in @($zip, $candidate)) { if (Test-Path -LiteralPath $file) { Remove-Item -LiteralPath $file } }
    [IO.Directory]::Delete($temp.FullName)
}
