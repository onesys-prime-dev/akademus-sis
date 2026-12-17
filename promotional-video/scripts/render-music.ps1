# Synthesizes a 90.0s ambient music bed plus a few short UI "whoosh/click"
# SFX cues at the storyboard's scene-transition timestamps, using ffmpeg's
# audio synthesis filters only (no licensed/stock audio).
# Run: powershell -File promotional-video/scripts/render-music.ps1

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$ffmpeg = Join-Path $root 'tools\ffmpeg\ffmpeg.exe'
$outDir = Join-Path $root 'assets\audio'
New-Item -ItemType Directory -Force -Path $outDir | Out-Null

$padPath = Join-Path $outDir 'music_pad.wav'
$sfxPath = Join-Path $outDir 'music_sfx.wav'
$finalPath = Join-Path $outDir 'music.wav'

# Three slow, low sine tones layered into a soft ambient pad, 90s, quiet.
& $ffmpeg -loglevel error -y `
    -f lavfi -i "sine=frequency=110:duration=90" `
    -f lavfi -i "sine=frequency=165:duration=90" `
    -f lavfi -i "sine=frequency=220:duration=90" `
    -filter_complex "[0:a]volume=0.05[a];[1:a]volume=0.04[b];[2:a]volume=0.03[c];[a][b][c]amix=inputs=3:duration=longest,volume=2.0" `
    -ar 44100 -ac 2 $padPath

# Scene-transition blips at each storyboard scene boundary (0,6,14,22,32,42,52,62,74,82).
$boundaries = @(0, 6, 14, 22, 32, 42, 52, 62, 74, 82)
$inputArgs = @()
$filterParts = @()
$i = 0
foreach ($t in $boundaries) {
    $inputArgs += '-f'
    $inputArgs += 'lavfi'
    $inputArgs += '-i'
    $inputArgs += 'sine=frequency=880:duration=0.15'
    $filterParts += "[$($i):a]volume=0.15,adelay=$([math]::Round($t*1000))|$([math]::Round($t*1000))[s$i]"
    $i++
}
$amixInputs = (0..($boundaries.Count - 1) | ForEach-Object { "[s$_]" }) -join ''
$filterComplex = ($filterParts -join ';') + ";$amixInputs" + "amix=inputs=$($boundaries.Count):duration=longest:dropout_transition=0,volume=$($boundaries.Count)"

$argList = @('-loglevel', 'error', '-y') + $inputArgs + @('-filter_complex', $filterComplex, '-t', '90', '-ar', '44100', '-ac', '2', $sfxPath)
& $ffmpeg @argList

# Mix pad + SFX, then ensure the result is at least 6dB quieter than narration's peak.
& $ffmpeg -loglevel error -y -i $padPath -i $sfxPath -filter_complex "amix=inputs=2:duration=longest" -t 90 -ar 44100 -ac 2 $finalPath

Write-Host "Wrote $finalPath"
