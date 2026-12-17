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

## Tasks

- [x] Task 1: Toolchain setup (ffmpeg local binary + Remotion devDependencies)
- [x] Task 2: Seed fixture data / dev server (reused existing fixtures + PromoDemoSeeder)
- [ ] Task 3: Storyboard and narration script
- [ ] Task 4: Playwright capture script
- [ ] Task 5: Narration audio (SAPI)
- [ ] Task 6: Music/SFX synthesis
- [ ] Task 7: Remotion project scaffold and scenes
- [ ] Task 8: Final audio mux and render
- [ ] Task 9: QA review pass
