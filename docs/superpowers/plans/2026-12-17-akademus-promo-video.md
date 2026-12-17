# Akademus SIS Promotional Video Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Produce a 90-second, 1920x1080/30fps H.264 promo video for Akademus SIS at
`/promotional-video/akademus-sis-promo.mp4`, built from real captured app screens, a
Remotion composition, SAPI narration, and synthesized music/SFX.

**Architecture:** Playwright drives a local CI4 dev server against seeded fixture data to
capture screenshots/clips. A Remotion (React/TS) project composes those assets into
timed scenes. PowerShell/SAPI renders narration; ffmpeg synthesizes a music/SFX bed.
ffmpeg does the final render + mux into one MP4.

**Tech Stack:** Node 22, Remotion, Playwright (already a devDependency), ffmpeg (to
install), PowerShell `System.Speech` SAPI, CodeIgniter 4 dev server, SQLite fixture DB.

**Spec:** `docs/superpowers/specs/2026-12-17-akademus-promo-video-design.md`

## Global Constraints
- Output: 1920x1080, 30fps, H.264 MP4, ~90 seconds, at `/promotional-video/akademus-sis-promo.mp4`.
- Audio: Windows SAPI narration + ffmpeg-synthesized music/SFX only — no stock/licensed audio.
- No real student/faculty data in any captured asset — fixture/seeded data only.
- No invented UI or features — every shot is a real captured screen.
- Deliverables alongside the MP4: Remotion source project, storyboard, narration script, raw assets.

## Review Focus
- Narration script runs long/short for its scene's screen time — each scene's audio duration must be checked against its allotted seconds, not assumed from word count alone.
- Seeded fixture data accidentally resembling real people (real names/IDs from the live DB) — must use obviously-fake names/IDs.
- Final mux desyncs video and audio (narration starting late/early relative to the scene it describes) — checked in the QA pass, not just at render time.
- Total rendered duration drifts from 90s after concatenating independently-rendered scenes — must be checked against the frame count, not estimated.
- ffmpeg synthesized "music" clipping/distorting when mixed under narration — levels must be checked, not assumed safe.

---

### Task 1: Toolchain setup

**Files:**
- Modify: `package.json` (add `remotion`, `@remotion/cli`, `@remotion/renderer` devDependencies)

**Interfaces:**
- Produces: working `ffmpeg` on PATH, working `npx remotion render`.

- [ ] **Step 1:** Install ffmpeg as a local static Windows binary (no system-wide install) under `promotional-video/tools/ffmpeg/`, and confirm `./promotional-video/tools/ffmpeg/ffmpeg.exe -version` prints a version.
- [ ] **Step 2:** `npm install -D remotion @remotion/cli @remotion/renderer` from the project root.
- [ ] **Step 3:** Verify: `npx remotion versions` runs without error.
- [ ] **Step 4:** Commit `package.json`/`package-lock.json` changes.

```bash
git add package.json package-lock.json
git commit -m "chore(promo-video): add Remotion devDependencies"
```

---

### Task 2: Seed fixture data and run the dev server

**Files:**
- Create: `app/Database/Seeds/PromoDemoSeeder.php`
- Create: `promotional-video/scripts/start-dev-server.ps1`

**Interfaces:**
- Produces: a running CI4 dev server at a known local URL (e.g. `http://localhost:8080`)
  with at least one seeded account per role (admin, registrar, faculty, chairperson, dean,
  finance, student), all using obviously-fake names (e.g. "Juan Dela Cruz Jr. (Demo)") and
  fake IDs, and sample courses/sections/enrollment/grades/documents records so each
  module's screens have real content to show.

- [ ] **Step 1:** Write `PromoDemoSeeder.php` inserting the fixture rows described above, reusing existing model classes under `app/Models`.
- [ ] **Step 2:** Run `php spark db:seed PromoDemoSeeder` against a disposable local SQLite/MySQL DB and verify rows exist via `php spark db:table <table>` for each seeded table.
- [ ] **Step 3:** Write `start-dev-server.ps1` that runs `php spark serve` and confirm `curl http://localhost:8080` returns 200.
- [ ] **Step 4:** Commit the seeder (not the running server, not the DB file).

```bash
git add app/Database/Seeds/PromoDemoSeeder.php promotional-video/scripts/start-dev-server.ps1
git commit -m "feat(promo-video): add demo fixture seeder for screen capture"
```

---

### Task 3: Storyboard and narration script

**Files:**
- Create: `promotional-video/storyboard.md`
- Create: `promotional-video/script.md`

**Interfaces:**
- Produces: a scene table (scene name, start second, duration in seconds, on-screen
  module/action, narration line) covering exactly 90 seconds across ~8-10 scenes
  (title, problem framing, one scene per module group, closing CTA), and a narration
  script whose per-scene line count is written to fit a ~150 words/minute spoken pace
  for that scene's duration.

- [ ] **Step 1:** Write `storyboard.md` with the full scene table, durations summing to exactly 90.0 seconds.
- [ ] **Step 2:** Write `script.md` with one narration line per scene, each annotated with its target duration and word count (words ≈ duration_seconds * 2.5).
- [ ] **Step 3:** Verify: sum of scene durations in `storyboard.md` equals 90, and each script.md line's word count is within ±15% of its target.
- [ ] **Step 4:** Commit.

```bash
git add promotional-video/storyboard.md promotional-video/script.md
git commit -m "docs(promo-video): add storyboard and narration script"
```

---

### Task 4: Playwright capture script

**Files:**
- Create: `promotional-video/scripts/capture.ts`
- Produces assets under: `promotional-video/assets/screenshots/<scene-id>.png` and `promotional-video/assets/clips/<scene-id>.webm`

**Interfaces:**
- Consumes: scene IDs and module/action list from `promotional-video/storyboard.md`
  (hardcode the same scene IDs in `capture.ts`).
- Produces: one screenshot (and, for scenes marked "clip" in the storyboard, one short
  screen-recording) per scene, matching the storyboard's scene IDs exactly, saved to the
  paths above, for the Remotion composition to consume in Task 6.

- [ ] **Step 1:** Write `capture.ts` using Playwright to log into the dev server (from Task 2) per role and navigate to each storyboard scene's screen, taking a full-page screenshot and, where the storyboard calls for motion, a short `page.video()` recording.
- [ ] **Step 2:** Run `npx tsx promotional-video/scripts/capture.ts` against the running dev server and verify every scene ID in `storyboard.md` has a corresponding file under `promotional-video/assets/`.
- [ ] **Step 3:** Manually eyeball each screenshot/clip to confirm no real data leaked in (should be impossible since only fixture data exists, but verify).
- [ ] **Step 4:** Commit the script only (not the captured binary assets, which are regenerable).

```bash
git add promotional-video/scripts/capture.ts
git commit -m "feat(promo-video): add Playwright capture script for real app screens"
```

---

### Task 5: Narration audio (SAPI)

**Files:**
- Create: `promotional-video/scripts/render-narration.ps1`
- Produces: `promotional-video/assets/audio/narration.wav` (full 90s track, one line concatenated per scene with silence-padding to match each scene's storyboard duration)

**Interfaces:**
- Consumes: `promotional-video/script.md`'s per-scene lines and durations.
- Produces: `narration.wav`, a single 90.0-second (±0.2s) WAV at 44.1kHz used by Task 7.

- [ ] **Step 1:** Write `render-narration.ps1` using `System.Speech.Synthesis.SpeechSynthesizer` to render each scene's line to its own WAV, then pad/trim each to its storyboard duration (via the local ffmpeg from Task 1) and concatenate in scene order.
- [ ] **Step 2:** Run it and verify via `ffmpeg -i narration.wav` that total duration is 90.0s ± 0.2s.
- [ ] **Step 3:** Commit the script (not the generated WAV).

```bash
git add promotional-video/scripts/render-narration.ps1
git commit -m "feat(promo-video): add SAPI narration rendering script"
```

---

### Task 6: Music/SFX synthesis

**Files:**
- Create: `promotional-video/scripts/render-music.ps1`
- Produces: `promotional-video/assets/audio/music.wav` (90.0s ambient bed + a couple of short UI SFX cues mixed in at their storyboard timestamps)

**Interfaces:**
- Produces: `music.wav`, a single 90.0-second (±0.2s) WAV, peak level at least 6dB below
  narration's peak level (checked via `ffmpeg -af volumedetect`), for Task 8's mux.

- [ ] **Step 1:** Write `render-music.ps1` using the local ffmpeg's `sine`/`anoisesrc`/`aevalsrc` filters to layer 2-3 low, slow sine tones into a 90s ambient pad, and 2-3 short higher-pitched blips at the storyboard's scene-transition timestamps.
- [ ] **Step 2:** Run it, verify duration is 90.0s ± 0.2s via `ffprobe`, and verify via `ffmpeg -af volumedetect -f null -` that its max volume is at least 6dB quieter than narration.wav's max volume (apply gain reduction if not).
- [ ] **Step 3:** Commit the script (not the generated WAV).

```bash
git add promotional-video/scripts/render-music.ps1
git commit -m "feat(promo-video): add synthesized music/SFX rendering script"
```

---

### Task 7: Remotion project scaffold and scenes

**Files:**
- Create: `promotional-video/project/package.json`, `remotion.config.ts`, `src/Root.tsx`
- Create: `promotional-video/project/src/scenes/<SceneName>.tsx` (one per storyboard scene)
- Create: `promotional-video/project/src/Main.tsx` (sequences all scenes by their storyboard start/duration)

**Interfaces:**
- Consumes: `promotional-video/assets/screenshots/*.png`, `promotional-video/assets/clips/*.webm` (Task 4), scene timings from `storyboard.md` (Task 3).
- Produces: a `Main` composition, `durationInFrames = 2700` (90s * 30fps), `fps = 30`, `width = 1920`, `height = 1080`, registered in `Root.tsx`, consumed by Task 8's render.

- [ ] **Step 1:** Scaffold the Remotion project (`npx create-video@latest` equivalent, or manual `package.json`/`remotion.config.ts`) inside `promotional-video/project/`.
- [ ] **Step 2:** For each storyboard scene, write a `<SceneName>.tsx` component that renders its screenshot/clip with a Ken-Burns pan/zoom or slide-in transition and a lower-third caption matching that scene's narration line.
- [ ] **Step 3:** Write `Main.tsx` using Remotion's `<Sequence>` to place each scene at its storyboard `from`/`durationInFrames` (seconds * 30), and register it in `Root.tsx` as a `<Composition id="Main" durationInFrames={2700} fps={30} width={1920} height={1080}>`.
- [ ] **Step 4:** Verify: `npx remotion render Main promotional-video/assets/video/silent.mp4` completes and `ffprobe` on the output reports 1920x1080, 30fps, 2700 frames.
- [ ] **Step 5:** Commit the Remotion project source (not rendered video output).

```bash
git add promotional-video/project
git commit -m "feat(promo-video): add Remotion composition for all storyboard scenes"
```

---

### Task 8: Final audio mux and render

**Files:**
- Produces: `promotional-video/akademus-sis-promo.mp4`

**Interfaces:**
- Consumes: `promotional-video/assets/video/silent.mp4` (Task 7), `narration.wav` (Task 5), `music.wav` (Task 6).
- Produces: the final deliverable MP4.

- [ ] **Step 1:** Use the local ffmpeg to mix `narration.wav` and `music.wav` into one stereo audio track, mux it against `silent.mp4`, and encode to H.264 at `promotional-video/akademus-sis-promo.mp4`.
- [ ] **Step 2:** Verify via `ffprobe`: video stream 1920x1080 @30fps, audio stream present, total duration 90.0s ± 0.3s.
- [ ] **Step 3:** Commit nothing here (binary output is a build artifact, not source) — note the output path in the PR/summary instead.

---

### Task 9: QA review pass

**Files:**
- Modify: whichever of Task 3-8's files need fixes found during review.

**Interfaces:**
- Consumes: `promotional-video/akademus-sis-promo.mp4`.
- Produces: a corrected final MP4 addressing anything found below.

- [ ] **Step 1:** Extract frames at each scene boundary timestamp (`ffmpeg -ss <t> -frames:v 1`) and visually check for layout glitches, cut-off text, or mismatched captions.
- [ ] **Step 2:** Listen through the muxed audio for the desync, clipping, and level issues named in Review Focus; fix via re-running the relevant Task 5/6/8 script and re-rendering if any are found.
- [ ] **Step 3:** Re-verify final duration/resolution/audio presence as in Task 8 Step 2 after any fix.
- [ ] **Step 4:** Commit any source fixes (scenes, scripts); the final MP4 itself is not committed to git — report its path to the user.

```bash
git add -u promotional-video
git commit -m "fix(promo-video): QA pass corrections"
```
