# Akademus SIS — Motion Design Promo Storyboard

90.0 seconds, 1920×1080, 30 fps. Scene boundaries stay locked to narration/music at
0, 6, 14, 22, 32, 42, 52, 62, 74, and 82 seconds. Role cards are illustrations labeled
as such inside the UI; only the closing product montage uses actual captures.

| # | Time | Scene | Visual direction | Supporting app route / view |
|---|---|---|---|---|
| 1 | 0–6 | Title | Akademus logo resolves over a deep navy and brand blue field; concentric outlines ease into place; tagline fades up. | Brand asset: `assets/brand/akademus-logo-with-text.png` |
| 2 | 6–14 | Problem | Paper form, spreadsheet, and approval cards drift in separately, then align with the Akademus mark. Kinetic headline frames the disconnected-workflow problem. | Conceptual problem framing; no product feature claims. |
| 3 | 14–22 | Administrator | Role access rows enter in sequence with enabled status tags and permission categories. | `/admin/access` and `/admin/roles`; `app/Views/admin/roles/index.php` |
| 4 | 22–32 | Registrar | Enrollment overview counters count up; enrollment records, document requests, and clearance queue rows reveal. All data is generic. | `/registrar/dashboard`, `/registrar/documents`, `/registrar/clearance`; `app/Views/registrar/dashboard.php` |
| 5 | 32–42 | Student | Generic subject choices tick into an enlistment list; unit summary and clearance progress bar animate. | `/student/enlistment`, `/student/clearance`; `app/Views/student/enlistment.php`, `app/Views/student/clearance.php` |
| 6 | 42–52 | Faculty | Generic class rows appear; grade-submission statuses and a simplified grade table fill progressively. | `/faculty/grading`; `app/Views/faculty` grading views |
| 7 | 52–62 | Chairperson | Week grid draws in; generic GEC 101 schedule blocks drop into days and time slots. | `/chairperson` schedule state/suggest; `app/Views/chairperson/schedule_plotting.php` |
| 8 | 62–74 | Dean + Finance | Dean approval queue status changes, followed by an illustrative student ledger with tuition, fee, payment, and balance lines. | `/dean/grade-approvals`, `/finance/cashier/student/:id`; `app/Views/dean/grade_approvals.php`, `app/Views/finance` |
| 9 | 74–82 | Notifications + branding | Generic notification toasts arrive; institution identity card resolves. From 78–82s, four fast actual product captures appear in animated browser frames; dashboard and finance captures are cropped above personal rows. | `/admin/notifications`, `/dean/grade-approvals`, `/finance/cashier`, `/admin/branding`; actual captures `admin_overview_promo.png`, `dean_grade_approvals.png`, `finance_ledger_promo.png`, `branding.png` |
| 10 | 82–90 | Closing | Logo lockup and “Everything your school runs on, in one place.” CTA settle over the brand gradient. | Brand asset and closing message. |

## Visual and data notes

- Redrawn role cards are illustrative, not literal screen captures. The interface header
  says “Illustrative interface · Akademus SIS.”
- Example labels and amounts are generic placeholders; no real person data is included.
- Brand color is `#174ea6`, matching the primary color specified for the live design system.
- Captures are loaded only from `promotional-video/assets`; no assets are copied into the
  application web root.
