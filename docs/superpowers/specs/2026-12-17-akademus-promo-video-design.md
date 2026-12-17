# Akademus SIS Promotional Video — Design

## Intent / Why
Produce a 90-second enterprise-style promotional video for Akademus SIS (a CodeIgniter 4
school Student Information System) suitable for school administrators and institutional
partners, showcasing real screens/workflows rather than invented UI.

## Goals
- 1920x1080, 30fps, H.264 MP4 final output at `/promotional-video/akademus-sis-promo.mp4`.
- Showcases real screens from existing modules: Admin, Registrar, Faculty, Chairperson,
  Dean, Finance, Student (enrollment, enlistment, clearance, grades, documents),
  teaching loads, notifications, branding.
- Ships with editable Remotion source, storyboard, narration script, and raw assets.
- Has a voiceover narration track and a background music/SFX bed.

## Non-goals
- Not a pixel-perfect broadcast production. Client chose approach **B**: Windows SAPI
  text-to-speech for narration and procedurally synthesized (non-licensed) tones for
  music/SFX, accepting lower audio polish in exchange for not needing external
  services/API keys/licensed assets.
- Not using any real student/faculty personal data.

## Anti-goals
- No fabricated features or screens that don't exist in the app.
- No real student records, credentials, or other sensitive data anywhere in captured
  footage or screenshots.

## Constraints
- No internet-sourced stock music/SFX (no licensing path available here) — audio must be
  generated locally (SAPI voice, ffmpeg-synthesized tones).
- ffmpeg and Remotion are not yet installed in this project; both are added as this task's
  tooling (ffmpeg as a system binary, Remotion as an npm devDependency).
- Screenshot/recording capture uses a local dev server + seeded throwaway fixture data,
  never production data.

## Approaches considered
1. **Fully synthetic UI mockups** (no real app) — rejected: user explicitly requires real
   screenshots/branding, no invented capabilities.
2. **Manual screen recording by the user** — rejected for this pass: user wants the agent
   to capture footage directly via Playwright, which is already a project devDependency.
3. **Playwright-captured real footage + Remotion composition + SAPI/synthesized audio**
   (chosen) — reuses existing devDependency, produces real screens, keeps the whole
   pipeline local with no external services or credentials.

## Decided
- Audio: Option B (SAPI narration + synthesized placeholder music/SFX), confirmed by user.
- Data: throwaway seeded fixture data for screenshots, not real records (assumed per
  user's own "never expose real data" requirement; not separately re-confirmed).

## Left to the builder
- Exact storyboard scene count/order within the 90s budget and exact narration wording,
  as long as it only describes real, existing features.
- Exact visual transition/motion style in Remotion, as long as it reads as professional
  enterprise SaaS (clean typography, smooth transitions, no garish effects).
