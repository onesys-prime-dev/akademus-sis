# Akademus SIS — 90s Promo Storyboard

Scene durations are in seconds and sum to exactly 90.0s @ 30fps (frames = seconds * 30).
`capture` names the scene ID used by `promotional-video/scripts/capture.ts` and the
Remotion scene component in `promotional-video/project/src/scenes/`.

| # | Scene ID | Start | Dur | Visual | capture |
|---|----------|-------|-----|--------|---------|
| 1 | title | 0.0 | 6.0 | Akademus SIS logo on dark enterprise gradient, tagline fade-in | none (motion graphics only) |
| 2 | problem | 6.0 | 8.0 | Split-screen: scattered paper forms / spreadsheets dissolving into one dashboard | none (motion graphics only) |
| 3 | admin_access | 14.0 | 8.0 | Admin access-control panel: user roster, per-user access/role editor | screenshot: admin_access |
| 4 | registrar | 22.0 | 10.0 | Registrar dashboard → student records list | clip: registrar_enrollment |
| 5 | student_portal | 32.0 | 10.0 | Student dashboard → enlistment wizard → clearance checklist | clip: student_enlistment |
| 6 | faculty_grades | 42.0 | 10.0 | Faculty dashboard → class list → grading screen | clip: faculty_grades |
| 7 | chairperson_scheduling | 52.0 | 10.0 | Chairperson sections screen → offerings/scheduling screen | clip: chairperson_scheduling |
| 8 | dean_finance | 62.0 | 12.0 | Dean grade-approvals screen → Finance cashier/student ledger | screenshot: dean_grade_approvals, screenshot: finance_ledger |
| 9 | notifications_branding | 74.0 | 8.0 | Admin overview (metrics + pending actions) → branding/customization settings | screenshot: admin_overview, screenshot: branding |
| 10 | closing | 82.0 | 8.0 | Logo lockup, tagline, call to action text | none (motion graphics only) |

Total: 90.0s.

## Capture notes
- All screens are captured against local dev-fixture accounts only (see
  `promotional-video/scripts/capture.ts`); no real student/staff data appears anywhere.
- "clip" scenes get a short (3-6s) screen recording of one real interaction (e.g.
  scrolling a class list, clicking into a record); "screenshot" scenes use a single
  full-page capture animated with a pan/zoom in Remotion.
