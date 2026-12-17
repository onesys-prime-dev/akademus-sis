# Rebuilds promotional-video/akademus-sis-promo.mp4 from existing assets.
# Prereqs (each regenerable): capture.js -> assets/screenshots + assets/clips,
# render-narration.ps1 -> assets/audio/narration.wav,
# render-music.ps1 -> assets/audio/music.wav.
# Run from anywhere: powershell -ExecutionPolicy Bypass -File promotional-video/scripts/build.ps1

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$assets = Join-Path $root 'assets'
$ffmpeg = Join-Path $root 'tools\ffmpeg\ffmpeg.exe'
$silent = Join-Path $assets 'video\silent.mp4'
$final = Join-Path $root 'akademus-sis-promo.mp4'

# --public-dir must be absolute: Remotion otherwise resolves "public" against the
# repo's package.json root, i.e. the CodeIgniter app's live public/ web root.
Push-Location (Join-Path $root 'project')
try {
    npx remotion render src/index.ts Main $silent --public-dir=$assets
    if ($LASTEXITCODE -ne 0) { throw 'Remotion render failed' }
} finally {
    Pop-Location
}

& $ffmpeg -loglevel error -y -i $silent `
    -i (Join-Path $assets 'audio\narration.wav') `
    -i (Join-Path $assets 'audio\music.wav') `
    -filter_complex '[1:a][2:a]amix=inputs=2:duration=longest:normalize=0[aout]' `
    -map 0:v -map '[aout]' -vf 'format=yuv420p' -color_range tv -c:v libx264 -pix_fmt yuv420p -c:a aac -b:a 192k $final
if ($LASTEXITCODE -ne 0) { throw 'ffmpeg mux failed' }

Write-Host "Wrote $final"
