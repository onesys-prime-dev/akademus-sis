# Renders promotional-video/script.md's per-scene narration lines to one
# 90.0s WAV using Windows SAPI, padded/trimmed to each scene's storyboard
# duration, then concatenated in scene order.
# Run: powershell -File promotional-video/scripts/render-narration.ps1

$ErrorActionPreference = 'Stop'
$root = Split-Path -Parent $PSScriptRoot
$ffmpeg = Join-Path $root 'tools\ffmpeg\ffmpeg.exe'
$outDir = Join-Path $root 'assets\audio'
New-Item -ItemType Directory -Force -Path $outDir | Out-Null
$rawDir = Join-Path $outDir 'narration_raw'
New-Item -ItemType Directory -Force -Path $rawDir | Out-Null

$scenes = @(
    @{ id = 'title';                   duration = 6.0;  line = 'Akademus SIS. One platform, built to run the entire academic life of your institution.' }
    @{ id = 'problem';                 duration = 8.0;  line = "Enrollment forms. Scattered spreadsheets. Approvals chasing signatures across offices. Every school feels this -- and it doesn't have to." }
    @{ id = 'admin_access';            duration = 8.0;  line = 'Akademus gives administrators precise, role-based control -- granting exactly the right access to exactly the right staff members.' }
    @{ id = 'registrar';               duration = 10.0; line = "Registrars manage every student's enrollment from a single unified dashboard -- reviewing academic records and processing document requests without ever touching a paper form." }
    @{ id = 'student_portal';          duration = 10.0; line = 'Students enlist in their own subjects online, track every clearance requirement in real time, and always know exactly where they stand academically.' }
    @{ id = 'faculty_grades';          duration = 10.0; line = 'Faculty see their class lists at a glance and submit grades directly into the system -- accurate, timestamped, and ready for the registrar instantly.' }
    @{ id = 'chairperson_scheduling';  duration = 10.0; line = 'Chairpersons assign teaching loads and build section schedules in one view, balancing rooms, faculty, and time slots without the spreadsheet juggling entirely.' }
    @{ id = 'dean_finance';            duration = 12.0; line = 'Deans review grade approvals and enlistment exceptions with full visibility into every request. Finance teams track tuition, fees, and payments in one running ledger -- so nothing falls through.' }
    @{ id = 'notifications_branding';  duration = 8.0;  line = "Every stakeholder stays informed through built-in notifications, on a platform that carries your institution's own name and branding." }
    @{ id = 'closing';                 duration = 8.0;  line = 'Akademus SIS. Everything your school runs on, in one place. See it for your own institution today.' }
)

Add-Type -AssemblyName System.Speech
$synth = New-Object System.Speech.Synthesis.SpeechSynthesizer
$synth.Rate = 0

$sceneFiles = @()
foreach ($scene in $scenes) {
    $rawPath = Join-Path $rawDir "$($scene.id).wav"
    $synth.SetOutputToWaveFile($rawPath)
    $synth.Speak($scene.line)
    $synth.SetOutputToNull()

    # Pad or trim to exactly the scene's storyboard duration.
    $paddedPath = Join-Path $rawDir "$($scene.id)_padded.wav"
    & $ffmpeg -loglevel error -y -i $rawPath -af "apad" -t $scene.duration -ar 44100 -ac 2 $paddedPath
    $sceneFiles += $paddedPath
}

# Concatenate all padded scene WAVs in order.
$concatListPath = Join-Path $rawDir 'concat.txt'
$concatLines = $sceneFiles | ForEach-Object { "file '$($_ -replace "'", "''")'" }
Set-Content -Path $concatListPath -Value $concatLines -Encoding ascii

$finalPath = Join-Path $outDir 'narration.wav'
& $ffmpeg -loglevel error -y -f concat -safe 0 -i $concatListPath -ar 44100 -ac 2 $finalPath

Write-Host "Wrote $finalPath"
