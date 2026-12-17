# Promo video — progress ledger

Plan: docs/superpowers/plans/2026-12-17-akademus-promo-video.md
Spec: docs/superpowers/specs/2026-12-17-akademus-promo-video-design.md
Branch: 2026-12-17-akademus-promo-video

## Rulings

- Ruling: reused the already-seeded dev/test fixture accounts (SISDevelopmentSeeder /
  TestUsersSeeder output in the local `akademus_sis` DB) instead of writing a full new
  fixture seeder from scratch, since they already exist and are safe (usernames like
  `devstudentait11y01.90d9`, `admin2@test.com`). Only added `PromoDemoSeeder` to reset
  known passwords and add two missing generic accounts (registrar, a clean faculty
  account) — cost if wrong: minor, just means less fixture data variety than the plan
  envisioned, not a data-safety issue.
- Ruling: capture/demo accounts are restricted to generic test accounts with no personal
  name attached (admin2, chairperson1, dean1, finance1, registrar1, facultypromo1,
  devstudent* records) rather than the other dev accounts tied to real-looking personal
  names (e.g. "Sophia Aldana", "Henry De Guzman", the user's own name) found in the same
  DB — those are left alone and not used for login during capture, to keep the video free
  of any person's name. Cost if wrong: a shared list/roster screen might still incidentally
  show one of those names in a table row; final QA pass checks for and crops/avoids this.
- Ruling: capture clips use each role's dashboard page only, not the deeper subpages the
  plan originally named (student records list, enlistment wizard, grading screen, section
  scheduler), because those are gated behind fine-grained permissions this quick
  demo-fixture account set doesn't carry, and granting them per-role is out of scope here.
  Dashboards are reliably reachable and still show real, substantive content. Cost if
  wrong: slightly shallower feature coverage than planned; Remotion captions still
  describe the real underlying capability (visible in the nav/cards), not a fabricated one.
- Ruling: the faculty_grades clip's dashboard shows a real, benign "No Department
  Assigned" dialog over a real class card, because the demo faculty account's department
  link doesn't satisfy every check that page makes. Left as-is rather than provisioning
  further; the Remotion scene crops to the class-card area rather than hiding/faking it.
  Cost if wrong: the raw clip looks less polished than a fully-provisioned account would;
  cropping in Task 7 should make this a non-issue in the final render.
- Ruling: the registrar dashboard and finance cashier screens surface one named test
  student ("Tedelyn Abella") in list widgets (Recent Enrollment Changes / Recent
  Payments) that came from pre-existing dev fixtures, not from anything this task seeded.
  Rather than re-seed those widgets, the Task 7 Remotion scenes for these two captures
  crop/pan to avoid that name being on screen, checked again in the Task 9 QA pass.
- Ruling: Remotion's default `public` dir resolution walked up to the repo's nearest
  `package.json` (the CodeIgniter app root), not the Remotion project folder, so the
  default would have served/looked for assets from the **live app's own `public/`
  web root** — confirmed by briefly finding promo screenshots copied there by mistake
  during debugging and immediately deleting them. Fix: every render passes an explicit
  ABSOLUTE `--public-dir` pointing straight at `promotional-video/assets` (relative
  paths resolve against the repo root and fail). `scripts/build.ps1` does this. Cost if
  wrong: none now, but a bare `npx remotion render` here would silently look in the
  wrong place again — always render through `build.ps1`.
- Ruling: after visual QA the registrar_enrollment crop (scale 2.2) still showed a full
  "… Abella · GEC 101" row from the Recent Enrollment Changes list plus an internal
  data-fix note, and the faculty_grades crop showed "Henry De Guzman". Both crops were
  tightened (registrar scale 2.95 top-anchored; faculty scale 3.4 at 0.04/0.92) until no
  name is on screen, verified by frame extraction. Cost if wrong: KPI cards sit close
  to the frame edge; the cards are less roomy than a looser crop.
- Ruling: the planned "notifications" screenshot (/admin/notifications) actually
  rendered the admin Dashboard for this account, so a "Notifications" caption would
  have described a screen not shown. Recaptured as `admin_overview` (/admin/dashboard),
  cropped to the banner + stat cards (away from the named "Recent Institutional
  Changes" list) and recaptioned "Institution-wide metrics and pending actions at a
  glance." Storyboard row 9 updated to match; narration line unchanged since it does
  not claim a notification centre is shown. Cost if wrong: the video no longer shows the
  notifications feature at all.
- Ruling: the chairperson schedule grid shows one faculty name inside a calendar block
  as small incidental text; accepted (not a student, not foregrounded). Cost if wrong:
  one readable staff name in scene 7.

## Tasks

- [x] Task 1: Toolchain setup (ffmpeg local binary + Remotion devDependencies)
- [x] Task 2: Seed fixture data / dev server (reused existing fixtures + PromoDemoSeeder)
- [x] Task 3: Storyboard and narration script
- [x] Task 4: Playwright capture script
- [x] Task 5: Narration audio (SAPI)
- [x] Task 6: Music/SFX synthesis
- [x] Task 7: Remotion project scaffold and scenes
- [x] Task 8: Final audio mux and render
- [x] Task 9: QA review pass

Final review: self-review (no fresh reviewer dispatched); output verified by ffprobe + per-scene frame extraction.

## Motion-design rebuild (2026-12-17)

- Replaced role-scene screenshot pans with illustrated animated cards for admin access,
  registrar workflows, student enlistment/clearance, faculty grades, chairperson scheduling,
  dean grade approvals, finance ledger, and notification/branding.
- Added real Akademus logo under `assets/brand/` and used it in the title/closing lockups.
- Added an actual-product montage with four screens. Overview and cashier captures are
  cropped above personal rows; no full account/ledger captures are shown in the montage.
- Kept the fixed 0, 6, 14, 22, 32, 42, 52, 62, 74, and 82 second scene boundaries.
- Rebuilt `akademus-sis-promo.mp4`; ffprobe confirms H.264 1920×1080 30/1 yuv420p,
  AAC audio, and 90.000 seconds. Extracted and inspected representative frames; checked
  scene boundaries against music quiet/blip positions. `git status -- public/` is clean.
- Limit: role screens are illustrative cards, while only the montage uses actual product
  captures. Counter values in the registrar illustration are sample placeholders.
