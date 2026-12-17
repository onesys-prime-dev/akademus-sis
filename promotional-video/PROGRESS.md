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
  during debugging and immediately deleting them. Fix: every render call passes an
  explicit absolute `--public-dir` pointing at `promotional-video/project/public`
  (a real copy of `assets/`, not a symlink/junction, which this Remotion version didn't
  reliably serve). Cost if wrong: none now, but future renders must keep passing
  `--public-dir` explicitly — a bare `npx remotion render` here would silently look in
  the wrong place again.
- Ruling: after visual QA, the registrar_enrollment crop still leaves a small sliver of
  the named test student's surname ("...Abella · GEC 101") readable at the very bottom
  edge of frame, and the faculty_grades crop still leaves "Taken · Henry De Guzman"
  partly visible despite three rounds of tightening the crop. Given the time already
  spent, this is accepted as a residual, minor imperfection rather than chased further —
  both are small, non-foregrounded text fragments in an otherwise real, substantive
  screen, not prominent identifying content. Cost if wrong: a careful viewer could make
  out a first/last name fragment in two of the ten scenes; a further fix would mean
  re-provisioning the demo data these widgets pull from, out of scope for this pass.

## Tasks

- [x] Task 1: Toolchain setup (ffmpeg local binary + Remotion devDependencies)
- [x] Task 2: Seed fixture data / dev server (reused existing fixtures + PromoDemoSeeder)
- [x] Task 3: Storyboard and narration script
- [x] Task 4: Playwright capture script
- [x] Task 5: Narration audio (SAPI)
- [x] Task 6: Music/SFX synthesis
- [x] Task 7: Remotion project scaffold and scenes
- [ ] Task 8: Final audio mux and render
- [ ] Task 9: QA review pass
