<?php

namespace App\Controllers;

use App\Controllers\BaseController;
use App\Libraries\ChairpersonBadgeCounts;
use App\Libraries\ScheduleOverlap;
use App\Libraries\SchedulingConflictService;
use App\Models\AcademicYearModel;
use App\Models\CourseOfferingModel;
use App\Libraries\TermCurriculum;
use App\Libraries\SchedulingAuthorization;
use App\Models\CollegeModel;
use App\Models\EnrollmentModel;
use App\Models\FacultyAssignmentModel;
use App\Models\FacultyAvailabilityModel;
use App\Models\FacultyChangeRequestModel;
use App\Models\FacultyDepartmentModel;
use App\Models\FacultyOverrideModel;
use App\Models\FacultySubjectPreferenceModel;
use App\Models\NotificationModel;
use App\Models\OfferingPlacementRequestModel;
use App\Models\PlottedScheduleModel;
use App\Models\RoomModel;
use App\Libraries\ScheduleSuggester;
use App\Libraries\SectionBalancer;
use App\Libraries\SectionsExporter;
use App\Libraries\SectionsImportParser;
use App\Libraries\StudentWelcomeMailer;
use App\Models\AuditLogModel;
use App\Models\CapacityPolicyModel;
use App\Models\SectionModel;
use App\Models\StudentModel;
use App\Models\SubjectModel;
use App\Models\SwapRequestModel;

class ChairpersonController extends BaseController
{
    private const FILTERS = [
        'year_level' => ['1st Year', '2nd Year', '3rd Year', '4th Year'],
    ];

    /** A subject can meet at most this many times per week. */
    private const MAX_MEETINGS = 3;

    /** Meeting lengths a subject may have, in hours. */
    private const ALLOWED_DURATIONS = [1.0, 1.5, 2.0, 2.5, 3.0];

    /** Block accent colors, assigned per subject by a stable hash. */
    private const COLORS = ['blue', 'purple', 'cyan', 'red', 'green', 'yellow'];

    /**
     * Every department this chairperson is authorized for — their own home
     * department PLUS any delegated to them. The single-department
     * CollegeModel::subDeptOfUser() undercounts a delegated chairperson
     * (see the Dashboard "my CS department doesn't show up" fix); this is
     * the one correct source of truth, already used by Subject Ownership /
     * Curriculum Builder, and now by every method below that used to read
     * subDeptOfUser() alone.
     */
    private function authorizedSubDeptIds(): array
    {
        return (new SchedulingAuthorization())->authorizedSubDeptIds((int) auth()->id());
    }

    /** Every active program across every department this chairperson is authorized for. */
    private function authorizedPrograms(): array
    {
        $deptModel = new CollegeModel();
        $programs  = [];

        foreach ($this->authorizedSubDeptIds() as $id) {
            $programs = array_merge($programs, $deptModel->programsOfSubDept($id));
        }

        return array_values(array_unique($programs));
    }

    /** dept_id => name for every department this chairperson is authorized for. */
    private function authorizedDeptNames(): array
    {
        $ids = $this->authorizedSubDeptIds();

        if ($ids === []) {
            return [];
        }

        $names = [];

        foreach (db_connect()->table('departments')->whereIn('dept_id', $ids)->orderBy('name')->get()->getResultArray() as $row) {
            $names[(int) $row['dept_id']] = $row['name'];
        }

        return $names;
    }

    /**
     * Department -> program list, for a Department-then-Program cascade.
     * Today every department this chairperson is delegated across has
     * exactly one program, but the schema (and programsOfSubDept()) already
     * supports several — this stays correct once that stops being true,
     * instead of a flat program list a chairperson managing several
     * departments has to decode by name alone.
     *
     * @return list<array{name: string, programs: list<string>}>
     */
    private function authorizedDeptPrograms(): array
    {
        $deptModel = new CollegeModel();
        $out       = [];

        foreach ($this->authorizedDeptNames() as $subDeptId => $name) {
            $out[] = ['name' => $name, 'programs' => $deptModel->programsOfSubDept($subDeptId)];
        }

        return $out;
    }

    /**
     * "{Dept Name} - " prefix for the topbar role label, or just blank when
     * delegated across more than one department — a joined list wouldn't
     * fit, and "Chairperson" alone reads fine there.
     */
    private function chairpersonRoleLabel(): string
    {
        $names = $this->authorizedDeptNames();

        return (count($names) === 1 ? reset($names) . ' - ' : '') . 'Chairperson';
    }

    /** Display string for every authorized department: the one name, a comma-joined list, or null if none. */
    private function authorizedDeptNamesJoined(): ?string
    {
        $names = $this->authorizedDeptNames();

        if ($names === []) {
            return null;
        }

        return count($names) === 1 ? reset($names) : implode(', ', $names);
    }

    /**
     * One deterministic department id to key department-level SETTINGS by
     * (e.g. the scheduling assistant's rules) — unlike data that's safe to
     * union across departments, a single stored setting can't be merged
     * from several departments at once. A chairperson delegated across more
     * than one department shares one set of assistant rules between them
     * (the lowest id, stable across requests) rather than being blocked
     * outright, which is what subDeptOfUser() alone did for anyone without
     * a home department. Null only when authorized for no department at all.
     */
    private function primaryAuthorizedSubDeptId(): ?int
    {
        $ids = $this->authorizedSubDeptIds();

        return $ids === [] ? null : min($ids);
    }

    /**
     * Subject catalog from the subjects table (active rows only), scoped to
     * the logged-in chairperson's own department AND to one specific
     * program ("course"). A subject only ever belongs to one course — browse
     * a different course (even within the same department) and the catalog
     * goes blank rather than leaking another course's subjects. Year level
     * is not filtered here; a course's subjects span every year level unless
     * a curriculum preset narrows them further.
     */
    private function catalog(?string $programName = null): array
    {
        $subDept = (new CollegeModel())->subDeptOfUser((int) auth()->id());

        $query = (new SubjectModel())->where('is_active', 1);

        // No department, or browsing a course this chairperson doesn't
        // own, means no catalog to show — never fall back to everything.
        if ($subDept === null) {
            $query = $query->where('department_id', -1);
        } else {
            $query = $query->where('department_id', (int) $subDept['dept_id']);

            $programId = $programName === null ? null : CollegeModel::programIdOfName($programName);

            $query = $programId === null
                ? $query->where('program_id', -1)
                : $query->where('program_id', $programId);
        }

        $rows = $query->orderBy('subject_code')->findAll();

        return array_map([self::class, 'formatCatalogSubject'], $rows);
    }

    /**
     * Shared row->catalog-item shape, used both by catalog() (this
     * program's own subjects) and subjectByCode() (a cross-program lookup
     * for subjects another department already owns).
     */
    private static function formatCatalogSubject(array $row): array
    {
        $units    = (float) $row['units'];
        $duration = (float) $row['contact_hours'];

        $fmt = static fn (float $n): string => $n == (int) $n ? (string) (int) $n : (string) $n;

        return [
            'subject_id'   => (int) $row['subject_id'],
            'code'         => $row['subject_code'],
            'title'        => $row['subject_name'],
            'units'        => $fmt($units) . ' Units',
            'hours'        => $fmt($duration) . ' hours',
            'duration'     => $duration,
            'weekly_hours' => (float) ($row['weekly_hours'] ?? 0),
            'is_lab'       => (bool) $row['is_laboratory'],
            'pair_id'      => isset($row['pair_subject_id']) && $row['pair_subject_id'] !== null ? (int) $row['pair_subject_id'] : null,
            'color'        => self::COLORS[array_sum(array_map('ord', str_split($row['subject_code']))) % count(self::COLORS)],
        ];
    }

    /**
     * Any ACTIVE subject by code, regardless of which program/department
     * owns its catalog entry — used to find a subject that's genuinely
     * shared across programs (e.g. ITE 101, a core course required by both
     * BSCS and BSIT) so it can be reused rather than duplicated or blocked.
     */
    private function subjectByCode(string $code): ?array
    {
        $row = (new SubjectModel())->where('subject_code', $code)->where('is_active', 1)->first();

        return $row === null ? null : self::formatCatalogSubject($row);
    }

    /**
     * The catalog subjects valid for one context, with `is_lab` reflecting
     * THIS curriculum's assignment. An unconfigured (academic_year, program,
     * year_level) — e.g. a semester whose curriculum hasn't been built yet —
     * returns empty rather than falling back to the full program-wide
     * catalog: that fallback previously made an unconfigured semester show
     * subjects that actually only belong to a different semester's
     * curriculum (see the semester-isolation fix on the Curriculum page).
     * Shared by index() (the plotting rail) and sync() (block validation) so
     * both always agree on a subject's curriculum-specific classification.
     * The published curriculum (`curriculum`/`curriculum_subjects`) is the
     * sole source of truth; a program/term with no published curriculum
     * simply offers nothing yet.
     */
    private function contextSubjects(string $academicYear, string $program, string $yearLevel): array
    {
        $term = (new TermCurriculum())->forContext($academicYear, $program, $yearLevel);

        return $term === null ? [] : $term['subjects'];
    }

    /**
     * Subject codes offered in one context, or null when no published
     * curriculum governs this program/term. An empty list means "offers
     * nothing"; null means "not configured at all".
     *
     * @return list<string>|null
     */
    private function termSubjectCodes(array $context): ?array
    {
        $term = (new TermCurriculum())->forContext($context['academic_year'], $context['program'], $context['year_level']);

        return $term === null ? null : array_column($term['subjects'], 'code');
    }

    /**
     * Rooms grouped by floor, sourced from the admin-managed rooms table
     * (active rooms only) so the plotting grid always reflects what
     * Admin > Facilities currently has on record.
     */
    private function rooms(): array
    {
        $rows = (new RoomModel())
            ->where('is_active', 1)
            ->orderBy('floor')
            ->orderBy('name')
            ->findAll();

        return array_map(static fn (array $row): array => [
            'name'          => $row['name'],
            'floor'         => $row['floor'] . ' Floor',
            'type'          => $row['type'],
            'capacity'      => (int) $row['capacity'],
            'is_laboratory' => (bool) $row['is_laboratory'],
        ], $rows);
    }

    /**
     * Academic year + semester combinations sourced from the admin-managed
     * academic_years table, formatted to match the "AY 2025 - 2026 · 1st
     * Semester" strings stored on scheduling rows. One distinct entry per
     * (label, semester) row — this is what makes semester a real scheduling
     * dimension, not just a display label — with the active term first.
     */
    /**
     * Just the active term + the upcoming one (AcademicYearModel::
     * upcomingTerm() — same "term being planned for" concept faculty
     * availability already uses) — the only terms it ever makes sense to
     * create a NEW section under. academicYears() itself stays the full
     * history for pages that legitimately need it (filtering/browsing
     * existing sections, curriculum).
     */
    private function creatableAcademicYears(): array
    {
        $years = new AcademicYearModel();
        $rows  = array_filter([$years->activeRow(), $years->upcomingTerm()]);

        $formatted = [];

        foreach ($rows as $row) {
            $label = AcademicYearModel::format($row['label'], $row['semester']);

            if (! in_array($label, $formatted, true)) {
                $formatted[] = $label;
            }
        }

        return $formatted;
    }

    /**
     * Label-only counterpart to creatableAcademicYears() — the set of
     * school years a NEW section may be created under (active + upcoming),
     * deduped by year since sections no longer have a separate row per
     * semester within the same year.
     */
    private function creatableSectionYears(): array
    {
        $years = new AcademicYearModel();
        $rows  = array_filter([$years->activeRow(), $years->upcomingTerm()]);

        $labels = [];

        foreach ($rows as $row) {
            $label = AcademicYearModel::format($row['label']);

            if (! in_array($label, $labels, true)) {
                $labels[] = $label;
            }
        }

        return $labels;
    }

    private function academicYears(): array
    {
        $rows = (new AcademicYearModel())
            ->orderBy('is_active', 'desc')
            ->orderBy('label', 'desc')
            ->orderBy('semester', 'asc')
            ->findAll();

        $formatted = [];

        foreach ($rows as $row) {
            $label = AcademicYearModel::format($row['label'], $row['semester']);

            if (! in_array($label, $formatted, true)) {
                $formatted[] = $label;
            }
        }

        return $formatted;
    }

    /**
     * Distinct academic year labels only (no semester) — backs the
     * "Academic Year" select on plotting/curriculum, paired with a separate
     * fixed Semester select so the two combine into one of the values
     * academicYears() produces.
     */
    private function academicYearLabels(): array
    {
        $rows = (new AcademicYearModel())
            ->orderBy('is_active', 'desc')
            ->orderBy('label', 'desc')
            ->findAll();

        $labels = [];

        foreach ($rows as $row) {
            if (! in_array($row['label'], $labels, true)) {
                $labels[] = $row['label'];
            }
        }

        return $labels;
    }

    /**
     * Only the admin-flagged active academic year accepts new plots, presets,
     * or swap decisions. Any other term is read-only from this controller.
     */
    private function isActiveYear(string $academicYear): bool
    {
        return $academicYear === (new AcademicYearModel())->activeFormatted();
    }

    /**
     * Year-only counterpart to isActiveYear() — for values read off a
     * `sections` row (e.g. SectionBalancer's rebalance group), which is
     * year-scoped now and never equal to the term-scoped string
     * isActiveYear() compares against.
     */
    private function isActiveSchoolYear(string $academicYear): bool
    {
        $active = (new AcademicYearModel())->activeFormatted();

        return $active !== null && $academicYear === AcademicYearModel::yearOnly($active);
    }

    public function index()
    {
        $context = $this->contextFromRequest();

        $schedules = new PlottedScheduleModel();

        [$profMap, $assignments] = $this->assignmentsFor($context['academic_year']);

        $blocks = $this->attachProfs(
            array_map([$this, 'rowToBlock'], $schedules->forContext($context['academic_year'], $context['program'], $context['year_level'], $context['section'])),
            $profMap
        );

        // Classes plotted for other sections in the same AY: shown as ghost
        // blocks and counted for room/faculty availability. Scoped to every
        // program across every department this chairperson is authorized
        // for (home + delegated — see authorizedPrograms()) PLUS any
        // borrowing program using one of their owned subjects (see
        // borrowingProgramNames()) — otherwise a subject owner viewing a
        // borrowed section's grid would see no context for that section's
        // other classes at all.
        $deptPrograms = array_merge($this->authorizedPrograms(), $this->borrowingProgramNames());

        $otherBlocks = $this->attachProfs(
            array_map([$this, 'rowToBlock'], $schedules->forOtherContexts($context['academic_year'], $context['program'], $context['year_level'], $context['section'], $deptPrograms)),
            $profMap
        );

        // Which catalog subjects belong to this AY + program + year level
        // (shared by all sections) — from the published curriculum when the
        // program has one, else the legacy preset.
        $presetCodes = $this->termSubjectCodes($context);

        // Curriculum-specific subjects (is_lab reflects THIS curriculum's
        // assignment) — empty when this exact (academic_year, program,
        // year_level) hasn't been configured yet, so switching semester
        // never shows another semester's subjects.
        //
        // Filtered to subjects THIS department owns — sync() already
        // refuses to save a plot for a subject it doesn't own, so showing
        // one here (as draggable, suggestible, "plot this") would just
        // invite a failed save. A subject the curriculum needs but this
        // department doesn't own is handled via Shared Subject Coverage /
        // Requests instead, not from this catalog rail.
        $contextSubjects  = $this->contextSubjects($context['academic_year'], $context['program'], $context['year_level']);
        $ownedSubjectCodes = $contextSubjects === [] ? [] : array_column(
            (new SubjectModel())
                ->whereIn('subject_code', array_column($contextSubjects, 'code'))
                ->whereIn('department_id', (new SchedulingAuthorization())->authorizedSubDeptIds((int) auth()->id()))
                ->findAll(),
            'subject_code'
        );
        $subjects = array_values(array_filter(
            $contextSubjects,
            static fn (array $s) => in_array($s['code'], $ownedSubjectCodes, true)
        ));

        $account = auth()->user();

        // filters()/sectionOptions() independently re-derive program/year
        // level from the raw query string, which on a bare first-login
        // (no query string at all) can't see the smart-jumped year level
        // $context already resolved above via contextFromRequest() — so
        // the section list it returns could be scoped to the WRONG year
        // level (e.g. the default 1st Year) even while the page displays
        // the smart-jumped 2nd Year as selected. Overriding it here with a
        // direct, authoritative query against $context's own already-
        // resolved program/year_level/academic_year guarantees the section
        // list shown always matches what's actually selected.
        $filters = $this->filters();
        $filters['section'] = array_values(array_unique(array_filter(array_map(
            'trim',
            array_column(
                db_connect()->table('sections')
                    ->select('section')
                    ->where('program', $context['program'])
                    ->where('year_level', $context['year_level'])
                    ->where('academic_year', $context['section_year'])
                    ->get()
                    ->getResultArray(),
                'section'
            )
        ), static fn ($n) => $n !== '')));

        $data = [
            'user' => [
                'name' => $account->username ?? 'Chairperson',
                'role' => $this->chairpersonRoleLabel(),
            ],

            'filters'        => $filters,
            'selected'       => $context,
            // Plotting is allowed for any term, not just the active one —
            // chairpersons need to build out future/non-active terms ahead
            // of time (same reasoning as Curriculum's is_active_year).
            'is_active_year' => true,

            'subjects'     => $subjects,
            'preset_codes' => $presetCodes,

            // Weekly grid. A recurring weekly template — no dates.
            'week' => [
                ['day' => 'Monday'],
                ['day' => 'Tuesday'],
                ['day' => 'Wednesday'],
                ['day' => 'Thursday'],
                ['day' => 'Friday'],
                ['day' => 'Saturday'],
                ['day' => 'Sunday'],
            ],

            // Grid runs 7:00 AM - 5:30 PM in 30-minute rows.
            'grid_start' => '07:00',
            'grid_end'   => '17:30',

            'rooms' => $this->rooms(),

            'blocks'           => $blocks,
            'other_blocks'     => $otherBlocks,
            'assignments'      => $assignments,
            'swap_approvals'   => $this->swapApprovals(),
            'change_requests'  => $this->changeRequestApprovals(),
            'unread_notifications' => (new NotificationModel())->unreadCount((int) auth()->id()),

            // Which Year Level options (for the currently selected program
            // + term) still have a department-owned subject pending —
            // annotated in the dropdown so switching to the lowest one
            // (see bestYearLevelForBorrowedSubject()) doesn't hide that
            // another year level also needs attention.
            'year_levels_needing_attention' => $this->yearLevelsNeedingAttention($context['program'], $context['academic_year']),
        ];

        return view('chairperson/schedule_plotting', $data);
    }

    /**
     * For the given program + term, how many of this chairperson's
     * authorized department's required subjects are NOT YET plotted
     * anywhere for that year level — keyed by year level label, used to
     * badge the Year Level dropdown (e.g. "2nd Year — 2 to plot") so a
     * pending requirement in a year level OTHER than the one just jumped
     * to isn't missed. Unlike bestYearLevelForBorrowedSubject(), this
     * covers ALL year levels, not just the lowest, and applies to the
     * chairperson's own program too (not just borrowed ones) since "still
     * unplotted" is a useful signal either way. A year level with
     * everything already plotted is omitted entirely (count 0).
     *
     * @return array<string, int> e.g. ['1st Year' => 3, '2nd Year' => 1]
     */
    private function yearLevelsNeedingAttention(string $program, string $academicYear): array
    {
        $subDeptIds = (new SchedulingAuthorization())->authorizedSubDeptIds((int) auth()->id());
        if ($subDeptIds === []) {
            return [];
        }

        $programId = CollegeModel::programIdOfName($program);
        if ($programId === null) {
            return [];
        }

        $semester = TermCurriculum::semesterOf($academicYear);
        if ($semester === null) {
            return [];
        }

        $required = db_connect()->table('curriculum_subjects cs')
            ->select('cs.year_level, s.subject_code')
            ->distinct()
            ->join('curriculum cu', 'cu.curriculum_id = cs.curriculum_id')
            ->join('subjects s', 's.subject_id = cs.subject_id')
            ->where('cu.program_id', $programId)
            ->where('cs.semester', $semester)
            ->where('cs.is_active', 1)
            ->where('s.is_active', 1)
            ->whereIn('s.department_id', $subDeptIds)
            ->get()
            ->getResultArray();

        if ($required === []) {
            return [];
        }

        $labels = ['1st Year', '2nd Year', '3rd Year', '4th Year'];

        $plottedSubjectsByYear = [];
        foreach (array_unique(array_column($required, 'year_level')) as $yl) {
            $plottedSubjectsByYear[$yl] = array_column(
                db_connect()->table('plotted_schedules')
                    ->select('subject_code')
                    ->distinct()
                    ->where('program', $program)
                    ->where('year_level', $labels[((int) $yl) - 1] ?? '')
                    ->where('academic_year', $academicYear)
                    ->get()
                    ->getResultArray(),
                'subject_code'
            );
        }

        $counts = [];
        foreach ($required as $row) {
            $yl    = (int) $row['year_level'];
            $label = $labels[$yl - 1] ?? null;
            if ($label === null) {
                continue;
            }
            if (in_array($row['subject_code'], $plottedSubjectsByYear[$yl] ?? [], true)) {
                continue; // already plotted somewhere for this year level — not pending
            }
            $counts[$label] = ($counts[$label] ?? 0) + 1;
        }

        return $counts;
    }

    /**
     * Full board state for the requested context (Google-Docs style sync).
     *
     * Long-polling: when the client passes its current `version`, the request
     * is held open (up to ~20s) and answered the moment any schedule row in
     * the academic year changes, so updates propagate in under a second.
     */
    public function state()
    {
        $context = $this->contextFromRequest();

        // Waiting must not block this user's other requests (saves, page
        // loads) on the session file lock.
        session_write_close();
        set_time_limit(60);

        $schedules = new PlottedScheduleModel();

        $clientVersion = (string) $this->request->getGet('version');
        $deadline      = microtime(true) + 20;

        do {
            $version = $this->scheduleVersion($schedules, $context['academic_year']);

            // First call (no version) or data changed: answer immediately.
            if ($clientVersion === '' || $version !== $clientVersion) {
                break;
            }

            usleep(400000);
        } while (microtime(true) < $deadline);

        [$profMap, $assignments] = $this->assignmentsFor($context['academic_year']);

        $deptPrograms = array_merge($this->authorizedPrograms(), $this->borrowingProgramNames());

        $blocks = $this->attachProfs(
            array_map([$this, 'rowToBlock'], $schedules->forContext($context['academic_year'], $context['program'], $context['year_level'], $context['section'])),
            $profMap
        );

        return $this->response->setJSON([
            'version'     => $version,
            'blocks'      => $blocks,
            'others'      => $this->attachProfs(
                array_map([$this, 'rowToBlock'], $schedules->forOtherContexts($context['academic_year'], $context['program'], $context['year_level'], $context['section'], $deptPrograms)),
                $profMap
            ),
            'assignments'      => $assignments,
            'swap_approvals'   => $this->swapApprovals(),
            'change_requests'  => $this->changeRequestApprovals(),
            'unread_notifications' => (new NotificationModel())->unreadCount((int) auth()->id()),
        ]);
    }

    /**
     * The scheduling assistant: conflict-free placements for whatever this
     * section still has left to plot, ranked and explained. Read-only —
     * nothing is saved until the chairperson applies a suggestion, and every
     * applied block still goes through sync()'s validation.
     */
    public function suggest()
    {
        $context = $this->contextFromRequest();

        session_write_close();

        $schedules = new PlottedScheduleModel();

        [$profMap] = $this->assignmentsFor($context['academic_year']);

        $blocks = $this->attachProfs(
            array_map([$this, 'rowToBlock'], $schedules->forContext($context['academic_year'], $context['program'], $context['year_level'], $context['section'])),
            $profMap
        );

        // School-wide, like sync(): rooms and professors are shared across departments.
        $others = $this->attachProfs(
            array_map([$this, 'rowToBlock'], $schedules->forOtherContexts($context['academic_year'], $context['program'], $context['year_level'], $context['section'])),
            $profMap
        );

        $section   = (new SectionModel())->forContext($context['section_year'], $context['program'], $context['year_level'], $context['section']);
        $headcount = $section === null ? 0 : (int) db_connect()->table('users u')
            ->join('auth_groups_users g', 'g.user_id = u.id')
            ->where('g.group', 'student')->where('u.deleted_at', null)->where('u.section_id', $section['section_id'])
            ->countAllResults();

        // No students in the section yet: plan for a typical class rather than
        // ignoring room size altogether.
        $known = $headcount > 0;

        if (! $known) {
            $headcount = (new CapacityPolicyModel())->resolve(['program' => $context['program'], 'year_level' => $context['year_level']])['target'];
        }

        // The Assistant must never suggest (or offer to plot) a subject this
        // department doesn't own — same rule sync() enforces on save (see
        // its ownedSubjectCodes check). Filtering it out of the suggestion
        // pool here, rather than only rejecting it at save time, keeps the
        // Assistant from ever showing a "Plot this" the chairperson isn't
        // actually allowed to use.
        $contextSubjects = $this->contextSubjects($context['academic_year'], $context['program'], $context['year_level']);

        $ownedSubjectCodes = $contextSubjects === [] ? [] : array_column(
            (new SubjectModel())
                ->whereIn('subject_code', array_column($contextSubjects, 'code'))
                ->whereIn('department_id', (new SchedulingAuthorization())->authorizedSubDeptIds((int) auth()->id()))
                ->findAll(),
            'subject_code'
        );

        $subjects = array_map(static fn (array $s) => [
            'code' => $s['code'], 'title' => $s['title'], 'units' => (float) $s['units'], 'duration' => (float) $s['duration'],
            'weekly_hours' => (float) $s['weekly_hours'], 'is_lab' => (bool) $s['is_lab'], 'color' => $s['color'],
        ], array_values(array_filter($contextSubjects, static fn (array $s) => in_array($s['code'], $ownedSubjectCodes, true))));

        $opts = [
            'headcount'       => $headcount,
            'headcount_known' => $known,
            'grid_start'      => $this->toMinutes('07:00'),
            'grid_end'        => $this->toMinutes('17:30'),
            'faculty'         => $this->facultyForSuggestions($context),
            'max_units'       => (float) (setting('Academic.maxFacultyUnits') ?? 24),
            'rules'           => $this->assistantRules(),
        ];

        $engine = new ScheduleSuggester();
        $rooms  = $this->rooms();

        return $this->response->setJSON([
            'ok'              => true,
            'headcount'       => $headcount,
            'headcount_known' => $known,
            'rules'           => $engine->normalizeRules($opts['rules']),
            'defaults'        => ScheduleSuggester::DEFAULT_RULES,
            'improvements'    => $engine->improve($subjects, $blocks, $others, $rooms, $opts),
        ] + $engine->suggest($subjects, $blocks, $others, $rooms, $opts));
    }

    /**
     * The scheduling rules for this chairperson's department (stored per
     * department in the settings table, so every chairperson of the
     * department sees the same assistant). Falls back to the defaults.
     */
    private function assistantRules(): array
    {
        $engine    = new ScheduleSuggester();
        $subDeptId = $this->primaryAuthorizedSubDeptId();

        if ($subDeptId === null) {
            return $engine->normalizeRules([]);
        }

        try {
            $raw   = service('settings')->get('Scheduling.assistantRules', 'dept:' . $subDeptId);
            $saved = is_string($raw) ? json_decode($raw, true) : null;
        } catch (\Throwable $e) {
            log_message('error', 'assistantRules: failed to load saved rules for dept:{dept} — {message}', [
                'dept'    => $subDeptId,
                'message' => $e->getMessage(),
            ]);
            $saved = null;
        }

        return $engine->normalizeRules(is_array($saved) ? $saved : []);
    }

    /**
     * Save the department's assistant rules. Anything invalid is clamped to
     * a safe value by the engine, never stored as-is. Audited.
     */
    public function saveAssistantRules()
    {
        $payload = $this->request->getJSON(true);

        if (! is_array($payload)) {
            return $this->fail('Invalid payload.');
        }

        $subDeptId = $this->primaryAuthorizedSubDeptId();

        if ($subDeptId === null) {
            return $this->fail('You are not assigned to a department.');
        }

        $before = $this->assistantRules();
        $rules  = (new ScheduleSuggester())->normalizeRules(! empty($payload['reset']) ? [] : $payload);

        service('settings')->set('Scheduling.assistantRules', json_encode($rules), 'dept:' . $subDeptId);

        $this->audit('scheduling.assistant_rules', 'sub_department', $subDeptId, $before, $rules);

        return $this->response->setJSON(['ok' => true, 'rules' => $rules]);
    }

    /**
     * This department's faculty as the assistant needs them: availability
     * and subject preferences for the term being plotted (falling back to the
     * upcoming term), and current unit load in that term EXCLUDING the
     * section being plotted — the same accounting sync() uses for the cap.
     *
     * @return list<array>
     */
    private function facultyForSuggestions(array $context): array
    {
        $subDeptIds = $this->authorizedSubDeptIds();

        if ($subDeptIds === []) {
            return [];
        }

        $db = db_connect();

        // Affiliated faculty (primary or secondary), not just this
        // department's own primary roster — a faculty member whose home
        // department is elsewhere but who's also affiliated here is a
        // legitimate assistant-suggestion candidate. Unioned across every
        // department this chairperson is authorized for (home + delegated).
        $affiliationModel = new FacultyDepartmentModel();
        $affiliatedIds     = [];

        foreach ($subDeptIds as $id) {
            $affiliatedIds = array_merge($affiliatedIds, $affiliationModel->userIdsForDepartment($id));
        }

        $affiliatedIds = array_values(array_unique($affiliatedIds));

        if ($affiliatedIds === []) {
            return [];
        }

        $faculty = $db->table('users u')
            ->select('u.id, u.username, u.employment_status, u.photo_mime')
            ->join('auth_groups_users g', 'g.user_id = u.id')
            ->where('g.group', 'faculty')
            ->whereIn('u.id', $affiliatedIds)
            ->where('u.deleted_at', null)
            ->orderBy('u.username')
            ->get()->getResultArray();

        if ($faculty === []) {
            return [];
        }

        $ids  = array_map(static fn (array $f) => (int) $f['id'], $faculty);
        $term = null;

        foreach ((new AcademicYearModel())->findAll() as $row) {
            if (AcademicYearModel::format($row['label'], $row['semester']) === $context['academic_year']) {
                $term = $row;
                break;
            }
        }

        $term ??= (new AcademicYearModel())->upcomingTerm();

        $availability = [];
        $preferences  = [];

        if ($term !== null) {
            foreach ((new FacultyAvailabilityModel())->whereIn('user_id', $ids)->where('ay_id', (int) $term['ay_id'])->findAll() as $row) {
                $availability[(int) $row['user_id']][] = $row;
            }

            $prefRows = $db->table('faculty_subject_preferences p')
                ->select('p.user_id, p.preference_level, s.subject_code')
                ->join('subjects s', 's.subject_id = p.subject_id')
                ->whereIn('p.user_id', $ids)->where('p.ay_id', (int) $term['ay_id'])
                ->get()->getResultArray();

            foreach ($prefRows as $row) {
                $preferences[(int) $row['user_id']][$row['subject_code']] = $row['preference_level'];
            }
        }

        $unitRows = $db->table('faculty_assignments fa')
            ->select('fa.user_id, COALESCE(SUM(s.units), 0) AS total')
            ->join('subjects s', 's.subject_code = fa.subject_code')
            ->whereIn('fa.user_id', $ids)
            ->where('fa.academic_year', $context['academic_year'])
            ->groupStart()
                ->where('fa.program !=', $context['program'])
                ->orWhere('fa.year_level !=', $context['year_level'])
                ->orWhere('fa.section !=', $context['section'])
            ->groupEnd()
            ->groupBy('fa.user_id')
            ->get()->getResultArray();

        $units = array_column($unitRows, 'total', 'user_id');

        return array_map(static fn (array $f) => [
            'id'                => (int) $f['id'],
            'name'              => $f['username'],
            'employment_status' => $f['employment_status'],
            'photo_mime'        => $f['photo_mime'] ?? null,
            'availability'      => $availability[(int) $f['id']] ?? [],
            'preferences'       => $preferences[(int) $f['id']] ?? [],
            'units'             => (float) ($units[$f['id']] ?? 0),
        ], $faculty);
    }

    /**
     * Faculty-accepted swaps awaiting this chairperson's decision, scoped to
     * their department's programs.
     */
    private function swapApprovals(): array
    {
        $subDeptIds = $this->authorizedSubDeptIds();

        $rows = db_connect()->table('swap_requests sr')
            ->select('sr.swap_id, r.username AS requester, t.username AS target,'
                . ' fa1.program a1_prog, fa1.year_level a1_yl, fa1.section a1_sec, fa1.subject_code a1_code,'
                . ' fa2.program a2_prog, fa2.year_level a2_yl, fa2.section a2_sec, fa2.subject_code a2_code,'
                . ' su1.department_id a1_subdept')
            ->join('faculty_assignments fa1', 'fa1.assignment_id = sr.assignment_id')
            ->join('faculty_assignments fa2', 'fa2.assignment_id = sr.requested_assignment_id', 'left')
            ->join('subjects su1', 'su1.subject_code = fa1.subject_code', 'left')
            ->join('users r', 'r.id = sr.requester_id')
            ->join('users t', 't.id = sr.target_id')
            ->where('sr.status', 'accepted')
            ->orderBy('sr.swap_id')
            ->get()
            ->getResultArray();

        $label = static fn (string $code, string $section, string $yearLevel): string =>
            $code . ' · ' . $section . ' · ' . str_replace(' Year', ' Yr', $yearLevel);

        $items = [];

        foreach ($rows as $row) {
            // Approval authority follows SUBJECT ownership (the same rule
            // SchedulingAuthorization::canManageSubject() applies
            // everywhere else), not the program the class happens to be
            // taught under. A subject owned by one department is
            // routinely taken by another program's students (e.g.
            // ITE101/ITE102 are IT-owned subjects taught to BSCS sections
            // too) — filtering by the enrolled program's department hid
            // the swap from the chairperson who actually owns the
            // subject, and would have shown it to whichever department
            // merely happens to take it instead.
            if ($subDeptIds !== [] && ! in_array((int) ($row['a1_subdept'] ?? 0), $subDeptIds, true)) {
                continue;
            }

            $items[] = [
                'id'        => (int) $row['swap_id'],
                'requester' => $row['requester'],
                'target'    => $row['target'],
                'offered'   => $label($row['a1_code'], $row['a1_sec'], $row['a1_yl']),
                'requested' => $row['a2_code'] === null ? null : $label($row['a2_code'], $row['a2_sec'], $row['a2_yl']),
            ];
        }

        return $items;
    }

    /**
     * Approve a faculty-accepted swap: final validation of both parties,
     * then the loads transfer atomically.
     */
    public function approveSwap()
    {
        return $this->decideSwap(true);
    }

    public function rejectSwap()
    {
        return $this->decideSwap(false);
    }

    private function decideSwap(bool $approve)
    {
        $payload = $this->request->getJSON(true);
        $swapId  = (int) ($payload['swap_id'] ?? 0);

        $swaps = new SwapRequestModel();
        $swap  = $swaps->find($swapId);

        if ($swap === null || $swap['status'] !== 'accepted') {
            return $this->fail('This swap is not awaiting approval.');
        }

        $assignments = new FacultyAssignmentModel();
        $offered     = $assignments->find((int) $swap['assignment_id']);

        if ($offered === null) {
            $swaps->update($swapId, ['status' => 'cancelled']);

            return $this->fail('This swap is no longer valid.');
        }

        // Department ownership: only the chair who owns the SUBJECT being
        // swapped decides — not whichever department the class's own
        // program belongs to (see swapApprovals()'s docblock for why;
        // same bug, same fix, needed here too since this is the actual
        // approve/reject action, not just the list).
        $subDeptIds = $this->authorizedSubDeptIds();
        $subject    = (new SubjectModel())->where('subject_code', $offered['subject_code'])->first();

        if ($subDeptIds !== [] && ! in_array((int) ($subject['department_id'] ?? 0), $subDeptIds, true)) {
            return $this->fail('This swap belongs to another department.');
        }

        if (! $approve) {
            $swaps->update($swapId, ['status' => 'rejected']);
            $this->audit('swaps.rejected', 'swap_request', $swapId, ['status' => 'accepted'], ['status' => 'rejected']);

            $notifications = new NotificationModel();
            $notifications->notify((int) $swap['requester_id'], 'swap_rejected', "Your swap request for {$offered['subject_code']} was rejected by your chairperson.", site_url('faculty/dashboard'));
            $notifications->notify((int) $swap['target_id'], 'swap_rejected', "The swap for {$offered['subject_code']} you accepted was rejected by the chairperson.", site_url('faculty/dashboard'));

            return $this->response->setJSON(['ok' => true, 'status' => 'rejected']);
        }

        if (! $this->isActiveYear($offered['academic_year'])) {
            return $this->fail('This academic year is not active. Only the active term can be edited.');
        }

        if ((int) $offered['user_id'] !== (int) $swap['requester_id']) {
            $swaps->update($swapId, ['status' => 'cancelled']);

            return $this->fail('This swap is no longer valid — the offered load changed hands.');
        }

        $requested = null;
        if ($swap['requested_assignment_id'] !== null) {
            $requested = $assignments->find((int) $swap['requested_assignment_id']);

            if ($requested === null || (int) $requested['user_id'] !== (int) $swap['target_id']) {
                $swaps->update($swapId, ['status' => 'cancelled']);

                return $this->fail('This swap is no longer valid — the requested load changed hands.');
            }
        }

        // Final fit check for both parties at this moment.
        $offeredInfo = $this->assignmentLoadInfo($offered);

        $targetAgg = $this->facultyAggregate((int) $swap['target_id'], $requested ? [(int) $requested['assignment_id']] : []);
        if ($error = $this->fitError($targetAgg, $offeredInfo, $swap['target_id'], $offered['subject_code'])) {
            return $this->fail('Cannot approve: ' . $error);
        }

        if ($requested !== null) {
            $requestedInfo = $this->assignmentLoadInfo($requested);
            $requesterAgg  = $this->facultyAggregate((int) $swap['requester_id'], [(int) $offered['assignment_id']]);
            if ($error = $this->fitError($requesterAgg, $requestedInfo, $swap['requester_id'], $requested['subject_code'])) {
                return $this->fail('Cannot approve: ' . $error);
            }
        }

        $db = db_connect();
        $db->transException(true)->transStart();

        $assignments->update($offered['assignment_id'], ['user_id' => (int) $swap['target_id'], 'method' => 'swapped']);
        if ($requested !== null) {
            $assignments->update($requested['assignment_id'], ['user_id' => (int) $swap['requester_id'], 'method' => 'swapped']);
        }

        $swaps->update($swapId, ['status' => 'approved']);

        // Any other open swaps touching these assignments are now moot.
        $involved = array_filter([(int) $offered['assignment_id'], $requested ? (int) $requested['assignment_id'] : 0]);
        $swaps->groupStart()
                ->whereIn('assignment_id', $involved)
                ->orWhereIn('requested_assignment_id', $involved)
            ->groupEnd()
            ->whereIn('status', ['pending', 'accepted'])
            ->where('swap_id !=', $swapId)
            ->set('status', 'cancelled')
            ->update();

        $db->transComplete();

        if ($db->transStatus() !== false) {
            $this->audit('swaps.approved', 'swap_request', $swapId,
                [
                    'offered_assignment_id'   => (int) $offered['assignment_id'],
                    'offered_from_user'       => (int) $offered['user_id'],
                    'requested_assignment_id' => $requested !== null ? (int) $requested['assignment_id'] : null,
                    'requested_from_user'     => $requested !== null ? (int) $requested['user_id'] : null,
                ],
                [
                    'offered_assignment_id'   => (int) $offered['assignment_id'],
                    'offered_to_user'         => (int) $swap['target_id'],
                    'requested_assignment_id' => $requested !== null ? (int) $requested['assignment_id'] : null,
                    'requested_to_user'       => $requested !== null ? (int) $swap['requester_id'] : null,
                ]
            );

            $notifications = new NotificationModel();
            $notifications->notify((int) $swap['requester_id'], 'swap_approved', "Your swap for {$offered['subject_code']} was approved — loads transferred.", site_url('faculty/dashboard'));
            $notifications->notify((int) $swap['target_id'], 'swap_approved', "Your swap for {$offered['subject_code']} was approved — loads transferred.", site_url('faculty/dashboard'));
        }

        return $this->response->setJSON(['ok' => true, 'status' => 'approved']);
    }

    /**
     * Open (pending/under_review) change requests against this department's
     * assignments, joined to the requesting faculty and the subject/context
     * they were assigned.
     */
    private function changeRequestApprovals(): array
    {
        $dept = (new CollegeModel())->codeOfUser((int) auth()->id());

        $rows = db_connect()->table('faculty_change_requests cr')
            ->select('cr.request_id, cr.reason, cr.proposed_alternative, cr.status, cr.created_at,'
                . ' u.username AS faculty, fa.program, fa.year_level, fa.section, fa.subject_code, fa.academic_year')
            ->join('faculty_assignments fa', 'fa.assignment_id = cr.assignment_id')
            ->join('users u', 'u.id = cr.faculty_id')
            ->whereIn('cr.status', ['pending', 'under_review'])
            ->orderBy('cr.created_at')
            ->get()
            ->getResultArray();

        $items = [];

        foreach ($rows as $row) {
            if ($dept !== null && CollegeModel::programDept($row['program']) !== $dept) {
                continue;
            }

            $items[] = [
                'id'       => (int) $row['request_id'],
                'faculty'  => $row['faculty'],
                'subject'  => $row['subject_code'] . ' · ' . $row['section'] . ' · ' . str_replace(' Year', ' Yr', $row['year_level']),
                'reason'   => $row['reason'],
                'proposed' => $row['proposed_alternative'],
                'status'   => $row['status'],
            ];
        }

        return $items;
    }

    /**
     * Approve/reject a faculty change request. Approving does NOT
     * auto-reassign the subject — it just resolves the request so the
     * chairperson knows to re-plot the subject with a different (or no)
     * faculty member via the normal sync() flow. Keeping this one-way avoids
     * a second, parallel path that changes who's assigned to a subject.
     */
    public function approveChangeRequest()
    {
        return $this->decideChangeRequest('approved');
    }

    public function rejectChangeRequest()
    {
        return $this->decideChangeRequest('rejected');
    }

    public function reviewChangeRequest()
    {
        return $this->decideChangeRequest('under_review');
    }

    private function decideChangeRequest(string $newStatus)
    {
        $payload   = $this->request->getJSON(true);
        $requestId = (int) ($payload['request_id'] ?? 0);

        $requests = new FacultyChangeRequestModel();
        $request  = $requests->find($requestId);

        if ($request === null || ! in_array($request['status'], ['pending', 'under_review'], true)) {
            return $this->fail('This request is not open.');
        }

        $assignment = (new FacultyAssignmentModel())->find((int) $request['assignment_id']);

        if ($assignment === null) {
            $requests->update($requestId, ['status' => 'cancelled']);

            return $this->fail('The underlying assignment no longer exists.');
        }

        $dept = (new CollegeModel())->codeOfUser((int) auth()->id());

        if ($dept !== null && CollegeModel::programDept($assignment['program']) !== $dept) {
            return $this->fail('This request belongs to another department.');
        }

        $requests->update($requestId, [
            'status'      => $newStatus,
            'reviewed_by' => (int) auth()->id(),
            'reviewed_at' => date('Y-m-d H:i:s'),
        ]);

        $this->audit('change_requests.' . $newStatus, 'faculty_change_request', $requestId, ['status' => $request['status']], ['status' => $newStatus]);

        if ($newStatus === 'approved' || $newStatus === 'rejected') {
            (new NotificationModel())->notify(
                (int) $request['faculty_id'],
                'change_request_' . $newStatus,
                "Your change request for {$assignment['subject_code']} was {$newStatus}.",
                site_url('faculty/dashboard')
            );
        }

        return $this->response->setJSON(['ok' => true, 'status' => $newStatus]);
    }

    /**
     * Meetings + units of one assignment's load, straight from the plotted
     * rows and subject catalog.
     */
    private function assignmentLoadInfo(array $assignment): array
    {
        $rows = (new PlottedScheduleModel())->where([
            'academic_year' => $assignment['academic_year'],
            'program'       => $assignment['program'],
            'year_level'    => $assignment['year_level'],
            'section'       => $assignment['section'],
            'subject_code'  => $assignment['subject_code'],
        ])->findAll();

        $meetings = array_map(static fn (array $row): array => [
            'day'   => (int) $row['day'],
            'start' => substr($row['start_time'], 0, 5),
            'end'   => substr($row['end_time'], 0, 5),
        ], $rows);

        $subject = (new SubjectModel())->where('subject_code', $assignment['subject_code'])->first();

        return [
            'units'    => (float) ($subject['units'] ?? 3.0),
            'meetings' => $meetings,
        ];
    }

    private function facultyAggregate(int $userId, array $excludeIds): array
    {
        $rows = (new FacultyAssignmentModel())->where('user_id', $userId)->findAll();

        $units    = 0.0;
        $meetings = [];

        foreach ($rows as $row) {
            if (in_array((int) $row['assignment_id'], $excludeIds, true)) {
                continue;
            }
            $info = $this->assignmentLoadInfo($row);
            $units += $info['units'];
            foreach ($info['meetings'] as $meeting) {
                $meetings[] = $meeting;
            }
        }

        return ['units' => $units, 'meetings' => $meetings];
    }

    private function fitError(array $aggregate, array $gain, int $userId, string $code): ?string
    {
        if ($aggregate['units'] + $gain['units'] > 24) {
            return "{$code} would push the receiving faculty over the 24-unit limit.";
        }

        if (ScheduleOverlap::anyClash($gain['meetings'], $aggregate['meetings'])) {
            return "{$code} would overlap another class of the receiving faculty.";
        }

        return null;
    }

    /**
     * Claims/assignments for one academic year, joined to usernames.
     * Returns [lookup map by program|year|section|code, plain list].
     */
    private function assignmentsFor(string $academicYear): array
    {
        $rows = db_connect()->table('faculty_assignments fa')
            ->select('fa.program, fa.year_level, fa.section, fa.subject_code, fa.user_id, u.username')
            ->join('users u', 'u.id = fa.user_id')
            ->where('fa.academic_year', $academicYear)
            ->get()
            ->getResultArray();

        $map  = [];
        $list = [];

        foreach ($rows as $row) {
            $key = implode('|', [$row['program'], $row['year_level'], $row['section'], $row['subject_code']]);

            // Carries both the display name and the id: the plotting rail
            // needs `faculty_id` so a later meeting of the same subject can
            // carry the assignment over automatically instead of asking
            // again (see attachProfs()).
            $map[$key] = ['username' => $row['username'], 'user_id' => (int) $row['user_id']];
            $list[]    = [
                'key'        => $key,
                'code'       => $row['subject_code'],
                'section'    => $row['section'],
                'year_level' => $row['year_level'],
                'username'   => $row['username'],
            ];
        }

        return [$map, $list];
    }

    /**
     * Overlay claimed professors onto blocks (display only — the claims
     * table stays the single source of truth).
     */
    private function attachProfs(array $blocks, array $profMap): array
    {
        return array_map(static function (array $block) use ($profMap): array {
            $key = implode('|', [$block['program'], $block['year_level'], $block['section'], $block['code']]);

            if (isset($profMap[$key])) {
                $block['prof']       = $profMap[$key]['username'];
                $block['faculty_id'] = $profMap[$key]['user_id'];
            }

            return $block;
        }, $blocks);
    }

    /**
     * Faculty context panel: everything a chairperson needs to see about
     * their department's faculty WHILE plotting, without having to ask them
     * directly — availability, subject preferences, current load, and
     * whether they've submitted anything yet for the upcoming term.
     *
     * Read-only. Availability/preferences are shown for the UPCOMING term
     * (what faculty are submitting for next); current load/schedule are
     * shown for the ACTIVE term (what's actually being plotted right now).
     */
    public function facultyPanel()
    {
        $subDeptIds = $this->authorizedSubDeptIds();

        if ($subDeptIds === []) {
            return $this->response->setJSON(['faculty' => []]);
        }

        // Affiliated faculty (primary or secondary), unioned across every
        // department this chairperson is authorized for — see
        // facultyForSuggestions() for the same reasoning.
        $affiliationModel = new FacultyDepartmentModel();
        $affiliatedIds    = [];

        foreach ($subDeptIds as $id) {
            $affiliatedIds = array_merge($affiliatedIds, $affiliationModel->userIdsForDepartment($id));
        }

        $affiliatedIds = array_values(array_unique($affiliatedIds));

        if ($affiliatedIds === []) {
            return $this->response->setJSON(['faculty' => []]);
        }

        $faculty = db_connect()->table('users u')
            ->select('u.id, u.username, u.employment_status, u.photo_mime')
            ->join('auth_groups_users g', 'g.user_id = u.id')
            ->where('g.group', 'faculty')
            ->whereIn('u.id', $affiliatedIds)
            ->where('u.deleted_at', null)
            ->orderBy('u.username')
            ->get()
            ->getResultArray();

        if ($faculty === []) {
            return $this->response->setJSON(['faculty' => []]);
        }

        $userIds = array_map(static fn (array $f): int => (int) $f['id'], $faculty);

        // Availability/preferences shown here are for whichever term the
        // caller is actually working with — the plotting modal passes the
        // term it's plotting (`for_academic_year`), so the chairperson isn't
        // shown someone's Summer availability while assigning a 1st
        // Semester class. Falls back to "the upcoming term" (the one
        // faculty are currently allowed to submit for) when the caller
        // doesn't specify one — e.g. the general Faculty drawer, which is
        // about the upcoming submission window, not a specific plot.
        $forAcademicYear = $this->request->getGet('for_academic_year');

        $upcomingTerm = (new AcademicYearModel())->upcomingTerm();
        $activeYear   = (new AcademicYearModel())->activeFormatted();

        if ($forAcademicYear !== null) {
            foreach ((new AcademicYearModel())->findAll() as $row) {
                if (AcademicYearModel::format($row['label'], $row['semester']) === $forAcademicYear) {
                    $upcomingTerm = $row;
                    break;
                }
            }
        }

        $availabilityByUser  = [];
        $preferencesByUser   = [];

        if ($upcomingTerm !== null) {
            $availabilityRows = (new FacultyAvailabilityModel())
                ->whereIn('user_id', $userIds)
                ->where('ay_id', (int) $upcomingTerm['ay_id'])
                ->orderBy('day_of_week')
                ->findAll();

            foreach ($availabilityRows as $row) {
                $row['day_of_week'] = (int) $row['day_of_week'];
                $row['is_available'] = (int) $row['is_available'];
                $availabilityByUser[(int) $row['user_id']][] = $row;
            }

            $preferenceRows = (new FacultySubjectPreferenceModel())
                ->whereIn('user_id', $userIds)
                ->where('ay_id', (int) $upcomingTerm['ay_id'])
                ->findAll();

            $subjectsById = array_column((new SubjectModel())->findAll(), null, 'subject_id');

            foreach ($preferenceRows as $row) {
                $subject = $subjectsById[$row['subject_id']] ?? null;

                $preferencesByUser[(int) $row['user_id']][] = [
                    'code'  => $subject['subject_code'] ?? '?',
                    'title' => $subject['subject_name'] ?? '',
                    'level' => $row['preference_level'],
                ];
            }
        }

        // Current load: assignments in the ACTIVE year, with weekly_hours
        // pulled from each assigned subject's derived value.
        $assignmentRows = $activeYear === null ? [] : db_connect()->table('faculty_assignments')
            ->whereIn('user_id', $userIds)
            ->where('academic_year', $activeYear)
            ->get()
            ->getResultArray();

        $subjectsByCode = array_column((new SubjectModel())->findAll(), null, 'subject_code');

        $loadByUser = [];

        foreach ($assignmentRows as $row) {
            $subject = $subjectsByCode[$row['subject_code']] ?? null;

            $userId = (int) $row['user_id'];
            $loadByUser[$userId]['units'] = ($loadByUser[$userId]['units'] ?? 0.0) + (float) ($subject['units'] ?? 0);
            $loadByUser[$userId]['weekly_hours'] = ($loadByUser[$userId]['weekly_hours'] ?? 0.0) + (float) ($subject['weekly_hours'] ?? 0);
            $loadByUser[$userId]['subjects'][] = [
                'code'    => $row['subject_code'],
                'title'   => $subject['subject_name'] ?? $row['subject_code'],
                'section' => "{$row['program']} {$row['year_level']} {$row['section']}",
            ];

            // Exact meeting times, for client-side conflict checking while
            // picking a faculty member to plot a new block.
            foreach ($this->assignmentLoadInfo($row)['meetings'] as $meeting) {
                $loadByUser[$userId]['meetings'][] = $meeting;
            }
        }

        $panel = array_map(static function (array $f) use ($availabilityByUser, $preferencesByUser, $loadByUser): array {
            $id = (int) $f['id'];

            return [
                'id'                 => $id,
                'name'               => $f['username'],
                'employment_status'  => $f['employment_status'],
                'photo_mime'         => $f['photo_mime'] ?? null,
                'availability'       => $availabilityByUser[$id] ?? [],
                'has_submitted_availability' => isset($availabilityByUser[$id]),
                'preferences'        => $preferencesByUser[$id] ?? [],
                'units'              => $loadByUser[$id]['units'] ?? 0.0,
                'weekly_hours'       => $loadByUser[$id]['weekly_hours'] ?? 0.0,
                'subjects'           => $loadByUser[$id]['subjects'] ?? [],
                'meetings'           => $loadByUser[$id]['meetings'] ?? [],
            ];
        }, $faculty);

        return $this->response->setJSON([
            'faculty'       => $panel,
            'upcoming_term' => $upcomingTerm ? AcademicYearModel::format($upcomingTerm['label'], $upcomingTerm['semester']) : null,
            'active_year'   => $activeYear,
            'max_units'     => (float) (setting('Academic.maxFacultyUnits') ?? 24),
        ]);
    }

    /**
     * Cheap change signature for one academic year's schedule AND assignment
     * rows: plots, removals, and faculty claims all release the long-poll.
     */
    private function scheduleVersion(PlottedScheduleModel $schedules, string $academicYear): string
    {
        $db    = db_connect();
        $parts = [];

        foreach (['plotted_schedules' => 'schedule_id', 'faculty_assignments' => 'assignment_id'] as $table => $pk) {
            $row = $db->table($table)
                ->select("COUNT(*) AS n, COALESCE(MAX({$pk}), 0) AS max_id, COALESCE(MAX(updated_at), '') AS updated")
                ->where('academic_year', $academicYear)
                ->get()
                ->getRowArray();

            $parts[] = "{$row['n']}|{$row['max_id']}|{$row['updated']}";
        }

        // Swap requests have no AY column; any change should wake the board.
        $row = $db->table('swap_requests')
            ->select("COUNT(*) AS n, COALESCE(MAX(swap_id), 0) AS max_id, COALESCE(MAX(updated_at), '') AS updated")
            ->get()
            ->getRowArray();
        $parts[] = "{$row['n']}|{$row['max_id']}|{$row['updated']}";

        // Same for change requests — no AY column either.
        $row = $db->table('faculty_change_requests')
            ->select("COUNT(*) AS n, COALESCE(MAX(request_id), 0) AS max_id, COALESCE(MAX(updated_at), '') AS updated")
            ->get()
            ->getRowArray();
        $parts[] = "{$row['n']}|{$row['max_id']}|{$row['updated']}";

        // This user's own unread notifications — no AY column, and only
        // this user's rows matter for waking their own board.
        $row = $db->table('notifications')
            ->select("COUNT(*) AS n, COALESCE(MAX(id), 0) AS max_id")
            ->where('user_id', (int) auth()->id())
            ->where('is_read', 0)
            ->get()
            ->getRowArray();
        $parts[] = "{$row['n']}|{$row['max_id']}";

        return implode('#', $parts);
    }

    /**
     * Live search for the "Add a New Subject" modal — any ACTIVE subject
     * system-wide whose code starts with the typed prefix, regardless of
     * which program owns it. Lets a chairperson discover and reuse an
     * existing shared subject (e.g. ITE 101) before typing out a full
     * duplicate, rather than finding out only after submitting.
     */
    public function searchSubjects()
    {
        $query = strtoupper(trim((string) ($this->request->getGet('q') ?? '')));

        if ($query === '') {
            return $this->response->setJSON(['ok' => true, 'subjects' => []]);
        }

        $subjects = new SubjectModel();
        $rows     = $subjects
            ->where('is_active', 1)
            ->like('subject_code', $query, 'after')
            ->orderBy('subject_code')
            ->findAll(8);

        // A lecture+lab pair's codes always share a prefix (the lab side is
        // derived as "<code>-LAB"), so a code-prefix search normally finds
        // both halves on its own. But a narrower query (e.g. the lab code
        // itself) could match only one side — pull in any missing partner so
        // the client always has enough to offer "add both" as one action.
        $missingPairIds = array_values(array_diff(
            array_filter(array_unique(array_column($rows, 'pair_subject_id'))),
            array_column($rows, 'subject_id')
        ));

        if ($missingPairIds !== []) {
            $rows = array_merge($rows, $subjects->whereIn('subject_id', $missingPairIds)->findAll());
        }

        return $this->response->setJSON(['ok' => true, 'subjects' => array_map([self::class, 'formatCatalogSubject'], $rows)]);
    }

    public function sync()
    {
        $payload = $this->request->getJSON(true);

        if (! is_array($payload) || ! isset($payload['blocks'], $payload['context']) || ! is_array($payload['blocks']) || ! is_array($payload['context'])) {
            return $this->fail('Invalid payload.');
        }

        $context = [];

        foreach ($this->filters() as $key => $allowed) {
            if ($key === 'academic_year_labels') {
                continue; // view-only data, not a real context key (see contextFromRequest())
            }

            // 'section' depends on program + year_level, which a generic,
            // GET-query-string-based $filters['section'] can't know for a
            // JSON POST (no query string at all here) — sectionOptions()
            // has to guess a default in that case, and the save's actual
            // program/year_level don't necessarily match that guess (e.g.
            // a borrowing chairperson's own program isn't first in the
            // list). Validate directly against sections for THIS payload's
            // already-resolved program/year_level/academic_year instead of
            // the precomputed, guessed list.
            if ($key === 'section') {
                $allowed = array_values(array_unique(array_filter(array_map(
                    'trim',
                    array_column(
                        db_connect()->table('sections')
                            ->select('section')
                            ->where('program', $context['program'])
                            ->where('year_level', $context['year_level'])
                            ->where('academic_year', AcademicYearModel::yearOnly($context['academic_year']))
                            ->get()
                            ->getResultArray(),
                        'section'
                    )
                ), static fn ($n) => $n !== '')));
            }

            if (! isset($payload['context'][$key]) || ! in_array($payload['context'][$key], $allowed, true)) {
                // 'section' failing with nothing valid to offer almost
                // always means exactly one thing: no section exists yet
                // for this program/year level/term — a setup gap, not a
                // bug. Say that plainly instead of a bare "invalid
                // context" toast that gives no clue what to actually do.
                if ($key === 'section' && $allowed === []) {
                    // Only the program's OWNING department may create a
                    // section for it (see createSection()'s own
                    // programsOfSubDept() check) — a borrowing
                    // chairperson plotting a subject their department
                    // owns, for a program they don't, can't be told to
                    // "create one" themselves; they'd just hit a second
                    // rejection. Route them to the right workflow instead.
                    $owns = in_array($context['program'], $this->authorizedPrograms(), true);

                    $message = "No section exists yet for {$context['program']}, {$context['year_level']} "
                        . "({$context['academic_year']}). ";
                    $message .= $owns
                        ? 'Create one on the Sections page before plotting.'
                        : "That program's own chairperson needs to create it — submit a request via Shared Subject Requests.";

                    return $this->fail($message);
                }
                return $this->fail("Invalid or missing context: {$key}");
            }
            $context[$key] = $payload['context'][$key];
        }

        // Section identity is year-scoped now; $context['academic_year']
        // above stays term-scoped for plotted_schedules/faculty_assignments.
        $context['section_year'] = AcademicYearModel::yearOnly($context['academic_year']);

        // A subject already merged into a course_offering for this section is
        // scheduled there (course_offerings/plotted_schedules.offering_id),
        // not as a legacy (program, year_level, section)-keyed row. The grid
        // still renders that offering's blocks alongside the section's own
        // legacy ones (see PlottedScheduleModel::forContext()), so any save
        // from this page resubmits them unchanged in $payload['blocks'] too.
        // Without this guard, every such save silently wrote a second,
        // duplicate legacy row for the same meetings — the merged class's
        // schedule stays owned by the offering (edited via the Merged
        // Classes/OfferingController endpoints), so blocks for these codes
        // are dropped here rather than persisted a second time.
        $sectionRow = (new SectionModel())->forContext(
            $context['section_year'],
            $context['program'],
            $context['year_level'],
            $context['section']
        );

        $mergedSubjectCodes = $sectionRow === null ? [] : array_column(
            db_connect()->table('offering_sections')
                ->select('subject_code')
                ->where('section_id', $sectionRow['section_id'])
                ->distinct()
                ->get()
                ->getResultArray(),
            'subject_code'
        );

        // A merged subject's block is excluded from $blocks below
        // unconditionally (kept or not — see the guard above), so its mere
        // absence there can't tell "the chairperson removed it" apart from
        // "it was never resubmitted because it's merged." The RAW payload
        // can: a merged code still present in $payload['blocks'] was kept
        // as-is; one that's gone is the chairperson clicking "Remove from
        // schedule" on it (removeBlock() in chairperson-plotting.js), which
        // for a merged subject means leaving the merge — unmergeSection()
        // is called inside the transaction below, once everything else has
        // validated.
        $removedMergedCodes = $mergedSubjectCodes === [] || ! is_array($payload['blocks']) ? [] : array_diff(
            $mergedSubjectCodes,
            array_values(array_filter(array_map(
                static fn ($b) => is_array($b) && isset($b['code']) && is_string($b['code']) ? $b['code'] : null,
                $payload['blocks']
            )))
        );

        $subjectsByCode = array_column($this->contextSubjects($context['academic_year'], $context['program'], $context['year_level']), null, 'code');

        // Program ownership generates demand; subject ownership controls
        // delivery and scheduling (see SchedulingAuthorization::
        // canManageSubject()). A program may only PLOT a subject directly
        // here when its own department owns that subject — a subject
        // borrowed from another department's catalog must go through a
        // Shared Subject Request instead, so the owning department (who
        // actually knows its own faculty's availability/load) decides the
        // placement. Rows already plotted before this rule existed are
        // grandfathered (left editable/removable) rather than hard-blocked.
        $ownedSubjectCodes = $subjectsByCode === [] ? [] : array_column(
            (new SubjectModel())
                ->whereIn('subject_code', array_keys($subjectsByCode))
                ->whereIn('department_id', (new SchedulingAuthorization())->authorizedSubDeptIds((int) auth()->id()))
                ->findAll(),
            'subject_code'
        );

        // Subjects this section already has plotted. If the curriculum has since
        // moved on (a new published version, a subject moved to another term),
        // these rows become "stale": still stored, but no longer valid. They
        // must not make every future save fail — that would leave the section
        // impossible to edit or clean up — so a save drops them and says so.
        $alreadyPlotted = array_column(
            db_connect()->table('plotted_schedules')
                ->select('subject_code')
                ->where([
                    'academic_year' => $context['academic_year'],
                    'program'       => $context['program'],
                    'year_level'    => $context['year_level'],
                    'section'       => $context['section'],
                ])
                ->distinct()
                ->get()
                ->getResultArray(),
            'subject_code'
        );
        $dropped = [];

        // A room can be retired (deactivated or deleted, e.g. a whole floor is
        // closed) while classes are still plotted in it. Those classes must
        // stay editable and removable, so a block that is unchanged from what
        // is already stored keeps its retired room. Choosing a retired room
        // for anything new is still rejected below.
        $activeRoomNames = array_column($this->rooms(), 'name');
        $storedPlacements = [];
        // Faculty already assigned to a subject this department does NOT
        // own (grandfathered/plotted by the actual owner) — preserved
        // as-is below rather than re-validated against the acting
        // chairperson's own faculty roster, since it was never theirs to
        // assign in the first place. See the ownedSubjectCodes guard above.
        $storedProfByCode = [];

        foreach (db_connect()->table('plotted_schedules')
            ->select('subject_code, day, start_time, room, prof')
            ->where([
                'academic_year' => $context['academic_year'],
                'program'       => $context['program'],
                'year_level'    => $context['year_level'],
                'section'       => $context['section'],
            ])
            ->get()
            ->getResultArray() as $stored) {
            $storedPlacements[$stored['subject_code'] . '|' . $stored['day'] . '|' . substr($stored['start_time'], 0, 5) . '|' . $stored['room']] = true;
            $storedProfByCode[$stored['subject_code']] = $stored['prof'];
        }

        $blocks = [];

        // A merged (offering-linked) code's blocks are never written as
        // legacy rows (see the guard below) — they're collected here instead
        // and handed to PlottedScheduleModel::syncOfferingSchedule() further
        // down, the same write path the old Merged Classes page's "Add
        // Meeting" form used. This is what makes dragging/resizing a merged
        // block in the grid actually persist instead of silently no-op'ing.
        $mergedBlocksByCode = [];

        foreach ($payload['blocks'] as $block) {
            if (! is_array($block)) {
                return $this->fail('Invalid block.');
            }

            foreach (['code', 'time_label', 'start', 'end'] as $key) {
                if (! isset($block[$key]) || ! is_string($block[$key])) {
                    return $this->fail("Missing block field: {$key}");
                }
            }

            // Unlike the fields above, 'room' legitimately arrives as null —
            // a block whose room was since deactivated/deleted (see the
            // "retired room" grandfathering a few lines below, which this
            // would otherwise make unreachable: every save of this section
            // was rejected here before ever reaching that logic, so neither
            // removing the block nor editing any OTHER block in the same
            // save could ever go through either).
            if (! array_key_exists('room', $block) || ($block['room'] !== null && ! is_string($block['room']))) {
                return $this->fail('Missing block field: room');
            }

            if (! isset($block['day']) || ! is_int($block['day']) || $block['day'] < 0 || $block['day'] > 6) {
                return $this->fail('Invalid block day.');
            }

            // The subject must exist in the curriculum; its details are
            // canonicalized from the curriculum, not trusted from the client.
            if (in_array($block['code'], $mergedSubjectCodes, true)) {
                // Scheduled via the merged offering, not as a legacy row —
                // validate its shape the same way a legacy block is, then
                // collect it for syncOfferingSchedule() below instead of
                // inserting it here.
                if (! preg_match('/^\d{2}:\d{2}$/', $block['start']) || ! preg_match('/^\d{2}:\d{2}$/', $block['end'])
                    || $block['start'] >= $block['end']) {
                    return $this->fail('Invalid block time range.');
                }

                $mergedBlockMinutes = $this->toMinutes($block['end']) - $this->toMinutes($block['start']);

                if ($mergedBlockMinutes < 30 || $mergedBlockMinutes % 30 !== 0) {
                    return $this->fail("{$block['code']} must be plotted in 30-minute blocks.");
                }

                $mergedFacultyId = $block['faculty_id'] ?? null;

                if ($mergedFacultyId !== null && ! is_int($mergedFacultyId)) {
                    return $this->fail('Invalid faculty_id.');
                }

                $mergedBlocksByCode[$block['code']][] = [
                    'day'        => $block['day'],
                    'start'      => $block['start'],
                    'end'        => $block['end'],
                    'time_label' => $block['time_label'],
                    'room'       => $block['room'],
                    'faculty_id' => $mergedFacultyId,
                ];

                continue;
            }

            if (! isset($subjectsByCode[$block['code']])) {
                // Stale (already stored for this section) → drop it. A subject
                // that was never plotted here is still rejected as invalid.
                if (in_array($block['code'], $alreadyPlotted, true)) {
                    $dropped[$block['code']] = true;

                    continue;
                }

                return $this->fail("Unknown subject: {$block['code']}");
            }

            $subject = $subjectsByCode[$block['code']];

            if (! in_array($block['code'], $ownedSubjectCodes, true) && ! in_array($block['code'], $alreadyPlotted, true)) {
                return $this->fail("{$block['code']} is owned by another department — request it through Shared Subject Requests so that department can assign faculty and plot it.");
            }

            $unchangedInRetiredRoom = isset($storedPlacements["{$block['code']}|{$block['day']}|{$block['start']}|{$block['room']}"]);

            if (! in_array($block['room'], $activeRoomNames, true) && ! $unchangedInRetiredRoom) {
                return $this->fail("{$block['room']} is no longer an available room. Choose another room for {$block['code']}.");
            }

            if (! preg_match('/^\d{2}:\d{2}$/', $block['start']) || ! preg_match('/^\d{2}:\d{2}$/', $block['end'])
                || $block['start'] >= $block['end']) {
                return $this->fail('Invalid block time range.');
            }

            // A meeting is built up by joining 30-minute slots on the grid
            // (see chairperson-plotting.js's mergeIntoBlock), so its saved
            // length only has to land on that grid — not match the
            // subject's configured meeting length exactly, since a
            // chairperson may still be partway through joining slots, or
            // may deliberately split the weekly hours across uneven
            // meetings.
            $blockMinutes = $this->toMinutes($block['end']) - $this->toMinutes($block['start']);

            if ($blockMinutes < 30 || $blockMinutes % 30 !== 0) {
                return $this->fail("{$subject['code']} must be plotted in 30-minute blocks.");
            }

            // Faculty is chairperson-assigned at plot time (optional — a
            // subject may be plotted before a faculty member is picked).
            $facultyId = $block['faculty_id'] ?? null;

            if ($facultyId !== null && ! is_int($facultyId)) {
                return $this->fail('Invalid faculty_id.');
            }

            $isOwnedCode = in_array($subject['code'], $ownedSubjectCodes, true);

            $blocks[] = [
                'day'        => $block['day'],
                'code'       => $subject['code'],
                'title'      => $subject['title'],
                // Owned: resolved below once faculty_id is validated against
                // this department's roster. Grandfathered/not-owned: never
                // this chairperson's to (re)assign — keep whatever the
                // actual owner already has on file, untouched.
                'prof'       => $isOwnedCode ? null : ($storedProfByCode[$subject['code']] ?? null),
                'faculty_id' => $isOwnedCode ? $facultyId : null,
                'room'       => $block['room'],
                'theme'      => $subject['color'],
                'start'      => $block['start'],
                'end'        => $block['end'],
                'time_label' => $block['time_label'],
            ];
        }

        // Faculty is chairperson-assigned per subject, not per meeting — every
        // block for the same code in this save must agree on who's teaching it.
        // Only ever built from subjects this department owns (see above) — a
        // grandfathered block's faculty_id is dropped, never validated
        // against this department's own roster.
        $facultyByCode = [];

        foreach ($blocks as $b) {
            if ($b['faculty_id'] === null) {
                continue;
            }

            if (isset($facultyByCode[$b['code']]) && $facultyByCode[$b['code']] !== $b['faculty_id']) {
                return $this->fail("{$b['code']} has conflicting faculty selections across its meetings — replot with one faculty member per subject.");
            }

            $facultyByCode[$b['code']] = $b['faculty_id'];
        }

        $usernameById = [];

        if ($facultyByCode !== []) {
            $facultyIds = array_values(array_unique($facultyByCode));

            $facultyRows = db_connect()->table('users u')
                ->select('u.id, u.username')
                ->join('auth_groups_users g', 'g.user_id = u.id')
                ->where('g.group', 'faculty')
                ->whereIn('u.id', $facultyIds)
                ->where('u.deleted_at', null)
                ->get()
                ->getResultArray();

            $usernameById = array_column($facultyRows, 'username', 'id');

            // Faculty eligibility is now affiliation-based (faculty_departments:
            // primary OR secondary), not "must be this chairperson's own home
            // department" — a faculty member whose primary department is
            // elsewhere can still be assigned here as long as they're
            // affiliated with the department that actually OWNS this subject.
            // $ownedSubjectCodes (above) already proved the chairperson
            // themselves is authorized to manage that subject; this only
            // answers "is this specific faculty member eligible to teach it."
            $ownerDeptBySubject = array_column(
                (new SubjectModel())->whereIn('subject_code', array_keys($facultyByCode))->findAll(),
                'department_id',
                'subject_code'
            );

            $affiliations = new FacultyDepartmentModel();

            foreach ($facultyByCode as $code => $facultyId) {
                if (! isset($usernameById[$facultyId])) {
                    return $this->fail("Selected faculty for {$code} is not a valid faculty member.");
                }

                $ownerDeptId = $ownerDeptBySubject[$code] ?? null;

                if ($ownerDeptId !== null && ! $affiliations->isAffiliatedWith((int) $facultyId, (int) $ownerDeptId)) {
                    return $this->fail("{$usernameById[$facultyId]} is not affiliated with the department that owns {$code}.");
                }
            }

            // Faculty unit-load cap: adding these subjects must not push
            // anyone over the configured maximum, counting their OTHER
            // current assignments in this AY — this section's own prior
            // assignment (if any) is excluded, since this save replaces it.
            // totalLoadUnits() counts BOTH legacy section-tuple assignments
            // AND offering-based ones, so a faculty member already loaded up
            // via the offering/component scheduling path (OfferingController)
            // can't be silently pushed over the cap from this path too.
            $cap = (float) (setting('Academic.maxFacultyUnits') ?? 24);

            $subjectUnitsByCode = array_column(
                (new SubjectModel())->whereIn('subject_code', array_keys($facultyByCode))->findAll(),
                'units',
                'subject_code'
            );

            $gainByFaculty = [];

            foreach ($facultyByCode as $code => $facultyId) {
                $gainByFaculty[$facultyId] = ($gainByFaculty[$facultyId] ?? 0.0) + (float) ($subjectUnitsByCode[$code] ?? 0);
            }

            $assignments = new FacultyAssignmentModel();

            foreach ($gainByFaculty as $facultyId => $gain) {
                $existingUnits = $assignments->totalLoadUnits((int) $facultyId, $context['academic_year'], [
                    'program'    => $context['program'],
                    'year_level' => $context['year_level'],
                    'section'    => $context['section'],
                ]);

                if ($existingUnits + $gain > $cap) {
                    return $this->fail("{$usernameById[$facultyId]} would exceed the {$cap}-unit faculty load limit.");
                }
            }

            // Resolve `prof` (display username) now that faculty_id is
            // validated — this also activates the cross-section faculty
            // conflict check below, which compares blocks by `prof`.
            foreach ($blocks as &$b) {
                if ($b['faculty_id'] !== null) {
                    $b['prof'] = $usernameById[$b['faculty_id']] ?? null;
                }
            }
            unset($b);
        }

        // A subject cannot meet more than MAX_MEETINGS times per week.
        $meetings = array_count_values(array_column($blocks, 'code'));

        foreach ($meetings as $code => $count) {
            if ($count > self::MAX_MEETINGS) {
                return $this->fail("{$code} is plotted {$count} times; the maximum is " . self::MAX_MEETINGS . ' meetings per week.');
            }
        }

        // Within the section: no two classes may overlap in time.
        foreach ($blocks as $i => $a) {
            foreach (array_slice($blocks, $i + 1) as $b) {
                if (ScheduleOverlap::clashes($a, $b)) {
                    return $this->fail("Section conflict: {$a['code']} and {$b['code']} overlap on the same day.");
                }
            }
        }

        // Merged-subject (offering-linked) meetings never appear in $blocks
        // above — they're dropped from the payload entirely (see the guard
        // around $mergedSubjectCodes) because their schedule is owned by the
        // offering, not resubmitted here. That made them invisible to the
        // "within the section" overlap check too: a legacy subject plotted
        // through THIS save could land on the exact same day/time as a class
        // this section already attends through a merged offering, and
        // nothing caught it — a student in this section would be committed
        // to two classes at once. Check the submitted legacy blocks against
        // this section's own already-attached offering meetings as well.
        if ($sectionRow !== null) {
            $ownOfferingMeetings = array_filter(
                (new SchedulingConflictService())->meetingsForSection((int) $sectionRow['section_id'], $context['academic_year']),
                static fn (array $row) => $row['offering_id'] !== null
            );

            foreach ($blocks as $a) {
                foreach ($ownOfferingMeetings as $om) {
                    $omBlock = ['day' => (int) $om['day'], 'start' => substr($om['start_time'], 0, 5), 'end' => substr($om['end_time'], 0, 5)];

                    if (ScheduleOverlap::clashes($a, $omBlock)) {
                        return $this->fail("Section conflict: {$a['code']} overlaps {$om['subject_code']}, which this section already attends at that time.");
                    }
                }
            }
        }

        // The reverse direction: a merged block being edited IN this save
        // must not land on top of a legacy block also submitted in this
        // save (ownOfferingMeetings above only catches stale/unrelated
        // merged meetings, not the new times being proposed here).
        foreach ($mergedBlocksByCode as $mergedCode => $mergedBlocks) {
            foreach ($mergedBlocks as $a) {
                foreach ($blocks as $b) {
                    if (ScheduleOverlap::clashes($a, $b)) {
                        return $this->fail("Section conflict: {$mergedCode} overlaps {$b['code']}, which this section already attends at that time.");
                    }
                }
            }
        }

        // Two chairpersons saving different sections of the same academic
        // year concurrently could both read the "others" conflict set before
        // either writes, both pass the check, and both commit into the same
        // room/faculty slot. An advisory lock scoped to the academic year
        // serializes the conflict-check-then-write below across requests;
        // MySQL-only (production), a no-op elsewhere since the SQLite test
        // connection is single-process anyway.
        $db      = db_connect();
        $useLock = $db->DBDriver === 'MySQLi';
        $lockKey = 'schedule_sync:' . $context['academic_year'];

        if ($useLock) {
            $acquired = (int) ($db->query('SELECT GET_LOCK(?, 10) AS acquired', [$lockKey])->getRowArray()['acquired'] ?? 0);

            if ($acquired !== 1) {
                return $this->fail('Another save is in progress for this academic year. Please try again.');
            }
        }

        try {
            // Against every other section in the same AY: rooms and professors
            // cannot be in two places at once.
            $schedules = new PlottedScheduleModel();
            $others    = array_map([$this, 'rowToBlock'], $schedules->forOtherContexts($context['academic_year'], $context['program'], $context['year_level'], $context['section']));

            // Sections sharing one physical class (accepted from the Schedule
            // Plotting grid's "Merge into that class" suggestion — see
            // OfferingController::mergeSuggestions()) produce two rows with an
            // identical subject/day/time/room/faculty signature by design.
            // That is not a double-booking; it is the same class attended by
            // both sections. Only an EXACT match on every one of those fields
            // counts as a deliberate merge — anything looser (same room, same
            // time, but a different subject or professor) still means two
            // different classes colliding, and must still fail below.
            $mergedSections = [];

            foreach ($blocks as $block) {
                foreach ($others as $other) {
                    if (! ScheduleOverlap::clashes($block, $other)) {
                        continue;
                    }

                    // A retired room is stored/compared as null (see sync()'s
                    // "Missing block field: room" fix) — two unrelated classes
                    // that both merely lack a room are not "the same room",
                    // so a bare === would otherwise wrongly treat every pair
                    // of roomless classes as either a deliberate merge or a
                    // room conflict with each other.
                    $sameRoom = $block['room'] !== null && $block['room'] === $other['room'];

                    $isSharedClass = $block['code'] === $other['code']
                        && $block['start'] === $other['start']
                        && $block['end'] === $other['end']
                        && $sameRoom
                        && $block['prof'] === $other['prof'];

                    if ($isSharedClass) {
                        $slotKey = $block['room'] . '|' . $block['start'] . '|' . $block['end'] . '|' . $block['code'];
                        $mergedSections[$slotKey]['others'][$other['program'] . '|' . $other['year_level'] . '|' . $other['section']] = true;
                        continue;
                    }

                    if ($sameRoom) {
                        return $this->fail("Room conflict: {$other['room']} is used by {$other['code']} ({$other['section']}) at {$other['time_label']}.");
                    }

                    if ($block['prof'] !== null && $block['prof'] !== '' && $block['prof'] === $other['prof']) {
                        return $this->fail("Faculty conflict: {$other['prof']} teaches {$other['code']} ({$other['section']}) at {$other['time_label']}.");
                    }
                }
            }

            // A shared class still has to physically fit everyone in the
            // room — add this section's own headcount to every other section
            // merged into that exact slot and check against the room's
            // capacity (mergeSuggestions() only verified this at the moment
            // the suggestion was generated, which can go stale by the time
            // it's accepted, and a chairperson can merge sections manually by
            // plotting an identical block too).
            if ($mergedSections !== []) {
                $roomCapacity = array_column((new RoomModel())->findAll(), 'capacity', 'name');
                $mySectionHeadcount = $this->sectionHeadcount($context['section_year'], $context['program'], $context['year_level'], $context['section']);

                foreach ($mergedSections as $slotKey => $data) {
                    [$room] = explode('|', $slotKey, 2);
                    $capacity = $roomCapacity[$room] ?? null;

                    if ($capacity === null) {
                        continue; // unknown/retired room — can't verify, same as elsewhere
                    }

                    $total = $mySectionHeadcount;

                    foreach (array_keys($data['others']) as $sectionKey) {
                        [$p, $yl, $sec] = explode('|', $sectionKey, 3);
                        $total += $this->sectionHeadcount($context['section_year'], $p, $yl, $sec);
                    }

                    if ($total > $capacity) {
                        return $this->fail("Room capacity: {$room} seats {$capacity}, but the sections merged into this class total {$total} students.");
                    }
                }
            }

            // Persist each merged code's edited schedule now, still inside
            // the advisory lock but as its own atomic unit via
            // syncOfferingSchedule() (which runs its own transaction) rather
            // than nested inside the legacy save's transaction below — the
            // two are genuinely separate entities (plotted_schedules legacy
            // rows vs. an offering's own schedule), same as when this was
            // two separate page saves.
            foreach ($mergedBlocksByCode as $mergedCode => $mergedBlocks) {
                $mergedOffering = (new CourseOfferingModel())->offeringForSection((int) $sectionRow['section_id'], $mergedCode);

                if ($mergedOffering === null) {
                    return $this->fail("{$mergedCode} is no longer part of a merged class for this section — reload and try again.");
                }

                $mergeResult = (new PlottedScheduleModel())->syncOfferingSchedule((int) $mergedOffering['offering_id'], (int) auth()->id(), $mergedBlocks);

                if (! $mergeResult['ok']) {
                    return $this->fail($mergeResult['error']);
                }
            }

        // replaceDraft() below replaces this section's ENTIRE stored set with
        // whatever is submitted — if the client simply omits a block (e.g.
        // its "Remove from schedule" control was clicked, or it silently
        // dropped out of a stale local copy of the grid), that block
        // disappears. For a subject this department doesn't own, that
        // would let a borrowing chairperson un-plot another department's
        // class merely by leaving it out of their save — the same
        // delivery decision sync()'s per-block guard above already refuses
        // to let them MAKE. Any already-stored, not-owned subject missing
        // from this submission is restored here, unchanged, before saving.
        $plottedCodesInSave = array_column($blocks, 'code');
        $missingNonOwnedCodes = array_values(array_diff($alreadyPlotted, $ownedSubjectCodes, $plottedCodesInSave));

        $preservedRows = $missingNonOwnedCodes === [] ? [] : db_connect()->table('plotted_schedules')
            ->select('day, start_time, end_time, time_label, subject_code, subject_title, prof, room, theme, status')
            ->where([
                'academic_year' => $context['academic_year'],
                'program'       => $context['program'],
                'year_level'    => $context['year_level'],
                'section'       => $context['section'],
            ])
            ->whereIn('subject_code', $missingNonOwnedCodes)
            ->get()
            ->getResultArray();

        $rows = array_map(static fn (array $b) => [
            'academic_year' => $context['academic_year'],
            'program'       => $context['program'],
            'year_level'    => $context['year_level'],
            'section'       => $context['section'],
            'day'           => $b['day'],
            'start_time'    => $b['start'],
            'end_time'      => $b['end'],
            'time_label'    => $b['time_label'],
            'subject_code'  => $b['code'],
            'subject_title' => $b['title'],
            'prof'          => $b['prof'],
            'room'          => $b['room'],
            'theme'         => $b['theme'],
            'status'        => 'published',
        ], $blocks);

        foreach ($preservedRows as $row) {
            $rows[] = [
                'academic_year' => $context['academic_year'],
                'program'       => $context['program'],
                'year_level'    => $context['year_level'],
                'section'       => $context['section'],
                'day'           => (int) $row['day'],
                'start_time'    => $row['start_time'],
                'end_time'      => $row['end_time'],
                'time_label'    => $row['time_label'],
                'subject_code'  => $row['subject_code'],
                'subject_title' => $row['subject_title'],
                'prof'          => $row['prof'],
                'room'          => $row['room'],
                'theme'         => $row['theme'],
                'status'        => $row['status'],
            ];
        }

        // One transaction covers the schedule replace, the section anchor,
        // and any faculty assignment upserts — a plot and its assignment
        // must land together or not at all.
        $db->transException(true)->transStart();

        $schedules->replaceDraft(
            $context['academic_year'],
            $context['program'],
            $context['year_level'],
            $context['section'],
            $rows
        );

        foreach ($removedMergedCodes as $code) {
            $offering = (new CourseOfferingModel())->offeringForSection((int) $sectionRow['section_id'], $code);

            if ($offering !== null) {
                (new CourseOfferingModel())->unmergeSection((int) $offering['offering_id'], (int) $sectionRow['section_id']);
            }
        }

        // A section becomes a real, stable row the moment it's plotted —
        // this is the anchor enrollment attaches to (unlike plotted_schedules
        // rows, which get replaced wholesale on every save). Year-scoped, so
        // plotting 2nd Semester for a section already plotted in 1st
        // Semester resolves to the SAME row instead of creating a new one.
        $plottedSection = (new SectionModel())->firstOrCreateForContext(
            $context['section_year'],
            $context['program'],
            $context['year_level'],
            $context['section']
        );

        // A subject plotted directly here may be exactly what a pending
        // "additional offering" / "conflict report" request (Shared Subject
        // Requests) was asking for — see
        // OfferingPlacementRequestModel::autoFulfillForDirectPlot() for why
        // that request shouldn't just sit there once this has happened.
        $plottedCodesThisSave = array_unique(array_column($blocks, 'code'));

        if ($plottedSection !== null && $plottedCodesThisSave !== []) {
            $requestModel = new OfferingPlacementRequestModel();
            $sectionId    = (int) $plottedSection['section_id'];

            foreach ($plottedCodesThisSave as $code) {
                $subjectId = $subjectsByCode[$code]['subject_id'] ?? null;

                if ($subjectId !== null) {
                    $requestModel->autoFulfillForDirectPlot((int) $subjectId, $sectionId, (int) auth()->id());
                }
            }
        }

        $assignments = new FacultyAssignmentModel();
        $newlyAssigned = [];

        foreach ($facultyByCode as $code => $facultyId) {
            $changed = $assignments->upsertAssignment(
                $context['academic_year'],
                $context['program'],
                $context['year_level'],
                $context['section'],
                $code,
                $facultyId
            );

            if ($changed) {
                $newlyAssigned[] = ['facultyId' => $facultyId, 'code' => $code];
            }
        }

        // A subject removed from the grid entirely (no block left for it in
        // this save) must also drop its faculty assignment — otherwise the
        // faculty stays credited with a subject that's no longer plotted
        // anywhere, and shows up "currently teaching" it forever.
        $plottedCodes = array_values(array_unique(array_column($blocks, 'code')));

        $staleAssignments = $assignments->where([
            'academic_year' => $context['academic_year'],
            'program'       => $context['program'],
            'year_level'    => $context['year_level'],
            'section'       => $context['section'],
        ]);

        if ($plottedCodes !== []) {
            $staleAssignments->whereNotIn('subject_code', $plottedCodes);
        }

        $staleAssignments->delete();

        $db->transComplete();

        if ($db->transStatus() !== false) {
            $notifications = new NotificationModel();

            foreach ($newlyAssigned as $assignment) {
                $notifications->notify(
                    $assignment['facultyId'],
                    'assignment',
                    "You've been assigned to teach {$assignment['code']} ({$context['program']} · {$context['section']}).",
                    site_url('faculty/dashboard')
                );
            }

            // Retroactively enroll every student already sitting in this
            // section into whatever's newly plotted — the primary path for
            // what used to require someone noticing and clicking "Sync
            // enrollment" on Admin > User Accounts (still there as a
            // fallback for edge cases, e.g. a student assigned to the
            // section after this save). Best-effort: an enrollment hiccup
            // here must never undo or mask a schedule save that already
            // committed.
            try {
                $sectionRow = (new SectionModel())->forContext($context['section_year'], $context['program'], $context['year_level'], $context['section']);

                if ($sectionRow !== null) {
                    $studentIds = array_column(
                        db_connect()->table('users u')
                            ->join('auth_groups_users g', 'g.user_id = u.id')
                            ->where('g.group', 'student')->where('u.deleted_at', null)->where('u.section_id', $sectionRow['section_id'])
                            ->select('u.id')
                            ->get()->getResultArray(),
                        'id'
                    );

                    $enrollmentModel = new EnrollmentModel();

                    foreach ($studentIds as $studentId) {
                        $enrollmentModel->enrollBlock((int) $studentId, (int) $sectionRow['section_id']);
                    }
                }
            } catch (\Throwable $e) {
                log_message('error', 'Auto-sync enrollment after plotting failed: ' . $e->getMessage());
            }
        }

        return $this->response->setJSON([
            'ok'      => true,
            'saved'   => count($rows),
            // Subjects removed because they're no longer in this term's curriculum.
            'dropped' => array_keys($dropped),
        ]);
        } finally {
            if ($useLock) {
                $db->query('SELECT RELEASE_LOCK(?)', [$lockKey]);
            }
        }
    }

    /**
     * Audit record for "Proceed Anyway" — the chairperson knowingly assigned
     * a faculty member outside their marked availability (or onto a time
     * that conflicts with another of their classes). Recorded independently
     * of sync() so the override reason is preserved even if the plot is
     * later changed. Never blocks the actual plot; this is bookkeeping only.
     */
    public function recordFacultyOverride()
    {
        $payload = $this->request->getJSON(true);

        if (! is_array($payload)) {
            return $this->fail('Invalid payload.');
        }

        foreach (['faculty_id', 'academic_year', 'program', 'year_level', 'section', 'subject_code', 'day', 'start', 'end', 'conflict_type'] as $key) {
            if (! isset($payload[$key])) {
                return $this->fail("Missing field: {$key}");
            }
        }

        if (! in_array($payload['conflict_type'], ['unavailable', 'schedule_conflict'], true)) {
            return $this->fail('Invalid conflict_type.');
        }

        $overrideSubjectCode = (string) $payload['subject_code'];

        $overrideSubject = (new SubjectModel())->where('subject_code', $overrideSubjectCode)->where('is_active', 1)->first();

        if ($overrideSubject === null) {
            return $this->fail("{$overrideSubjectCode} is not a recognized subject. Please contact the registrar.");
        }

        // Assigning faculty against an availability/schedule conflict is a
        // delivery decision — only the subject's owning department (or an
        // admin/registrar override) may record it.
        $auth = (new SchedulingAuthorization())->authorizeManageSubject((int) auth()->id(), (int) $overrideSubject['subject_id']);

        if (! $auth['ok']) {
            return $this->fail("{$overrideSubjectCode} is owned by another department — only that department may assign its faculty.");
        }

        $reason = isset($payload['reason']) && $payload['reason'] !== '' ? mb_substr((string) $payload['reason'], 0, 255) : null;

        (new FacultyOverrideModel())->insert([
            'chairperson_id' => (int) auth()->id(),
            'faculty_id'     => (int) $payload['faculty_id'],
            'academic_year'  => (string) $payload['academic_year'],
            'program'        => (string) $payload['program'],
            'year_level'     => (string) $payload['year_level'],
            'section'        => (string) $payload['section'],
            'subject_code'   => $overrideSubjectCode,
            'day'            => (int) $payload['day'],
            'start_time'     => (string) $payload['start'],
            'end_time'       => (string) $payload['end'],
            'conflict_type'  => (string) $payload['conflict_type'],
            'reason'         => $reason,
        ]);

        // faculty_assignment_overrides itself is written to nowhere else in
        // the app and read from nowhere at all — mirrored into AuditLogModel
        // too so this is actually visible on Admin > Audit Logs instead of
        // being permanently write-only.
        $this->audit('faculty_overrides.recorded', 'faculty_assignment_override', (int) $payload['faculty_id'], null, [
            'subject_code'  => $overrideSubjectCode,
            'conflict_type' => (string) $payload['conflict_type'],
        ], $reason);

        return $this->response->setJSON(['ok' => true]);
    }

    /**
     * Set (or clear) a section's enrollment capacity. Null/omitted means
     * unlimited. Scoped the same way sync() scopes writes — the section's
     * program must be one of the chairperson's own department's programs.
     */
    public function setSectionCapacity()
    {
        $payload = $this->request->getJSON(true);

        if (! is_array($payload)) {
            return $this->fail('Invalid payload.');
        }

        foreach (['academic_year', 'program', 'year_level', 'section'] as $key) {
            if (! isset($payload[$key]) || ! is_string($payload[$key]) || $payload[$key] === '') {
                return $this->fail("Missing field: {$key}");
            }
        }

        $filters = $this->filters();

        foreach (['academic_year', 'program', 'year_level', 'section'] as $key) {
            // Same reasoning as sync(): $filters['section'] is a generic,
            // GET-query-string-guessed list that doesn't necessarily match
            // THIS payload's actual program/year_level for a JSON POST —
            // validate it directly against the real sections for the
            // payload's own program/year_level/academic_year instead.
            $allowed = $key === 'section'
                ? array_values(array_unique(array_filter(array_map(
                    'trim',
                    array_column(
                        db_connect()->table('sections')
                            ->select('section')
                            ->where('program', $payload['program'])
                            ->where('year_level', $payload['year_level'])
                            ->where('academic_year', AcademicYearModel::yearOnly($payload['academic_year']))
                            ->get()
                            ->getResultArray(),
                        'section'
                    )
                ), static fn ($n) => $n !== '')))
                : $filters[$key];

            if (! in_array($payload[$key], $allowed, true)) {
                if ($key === 'section' && $allowed === []) {
                    return $this->fail(
                        "No section exists yet for {$payload['program']}, {$payload['year_level']} "
                        . "({$payload['academic_year']})."
                    );
                }
                return $this->fail("Invalid or missing context: {$key}");
            }
        }

        $capacity = null;

        if (isset($payload['capacity']) && $payload['capacity'] !== '' && $payload['capacity'] !== null) {
            $capacity = (int) $payload['capacity'];

            if ($capacity < 1) {
                return $this->fail('Capacity must be a positive number, or left blank for unlimited.');
            }
        }

        $sections = new SectionModel();
        $section  = $sections->firstOrCreateForContext(
            AcademicYearModel::yearOnly($payload['academic_year']),
            $payload['program'],
            $payload['year_level'],
            $payload['section']
        );

        $sections->update($section['section_id'], ['capacity' => $capacity]);

        $this->audit('sections.capacity', 'section', $section['section_id'], ['capacity' => $section['capacity']], ['capacity' => $capacity], $payload['reason'] ?? null);

        return $this->response->setJSON(['ok' => true, 'capacity' => $capacity]);
    }

    /**
     * Sections page: create sections for the department up front (rather
     * than waiting for one to be plotted), and assign/unassign students to
     * them. A section created here IS automatically selectable in the
     * Schedule Plotting grid — its section list is read live from the
     * `sections` table (see sectionOptions()), never a fixed/hardcoded set.
     */
    public function sections()
    {
        $subDeptIds = $this->authorizedSubDeptIds();

        // forSubDepartment() takes one department code at a time, so a
        // chairperson delegated across more than one department needs it
        // called once per department and merged — otherwise a delegated
        // department's sections (and its students/roster below) would
        // silently never show up here.
        $sections = [];

        if ($subDeptIds !== []) {
            $codes = array_column(db_connect()->table('departments')->whereIn('dept_id', $subDeptIds)->get()->getResultArray(), 'code');
            $sectionModel = new SectionModel();

            foreach ($codes as $code) {
                $sections = array_merge($sections, $sectionModel->forSubDepartment($code));
            }

            $sections = array_values(array_column($sections, null, 'section_id'));
        }

        $sectionIds = array_column($sections, 'section_id');

        $roster = $sectionIds === [] ? [] : db_connect()->table('users u')
            ->select('u.id, u.username, u.section_id')
            ->join('auth_groups_users g', 'g.user_id = u.id')
            ->where('g.group', 'student')
            ->where('u.deleted_at', null)
            ->whereIn('u.section_id', $sectionIds)
            ->orderBy('u.username')
            ->get()
            ->getResultArray();

        $rosterBySection = [];
        foreach ($roster as $row) {
            $rosterBySection[(int) $row['section_id']][] = $row;
        }

        // Subject enrollments can exist for students who are not on the
        // roster (for example irregular students). They block deleting the
        // section, so the page must be able to show them.
        $enrollmentsBySection = [];

        if ($sectionIds !== []) {
            foreach (db_connect()->table('enrollments')
                ->select('section_id, COUNT(DISTINCT user_id) AS students, GROUP_CONCAT(DISTINCT subject_code ORDER BY subject_code SEPARATOR ", ") AS subjects')
                ->whereIn('section_id', $sectionIds)
                ->groupBy('section_id')
                ->get()
                ->getResultArray() as $row) {
                $enrollmentsBySection[(int) $row['section_id']] = ['students' => (int) $row['students'], 'subjects' => $row['subjects']];
            }
        }

        $students = db_connect()->table('users u')
            ->select('u.id, u.username, u.section_id, u.photo_mime')
            ->join('auth_groups_users g', 'g.user_id = u.id')
            ->where('g.group', 'student')
            ->where('u.deleted_at', null)
            ->orderBy('u.username')
            ->get()
            ->getResultArray();

        $deptPrograms = $this->authorizedDeptPrograms();

        // program name -> department name, so the directory can filter/tag
        // each section's card by department without a second query per row.
        $deptByProgram = [];
        foreach ($deptPrograms as $dp) {
            foreach ($dp['programs'] as $program) {
                $deptByProgram[$program] = $dp['name'];
            }
        }

        foreach ($sections as &$sec) {
            $sec['department'] = $deptByProgram[$sec['program']] ?? null;
        }
        unset($sec);

        return view('chairperson/sections', [
            'pageTitle' => 'Sections',
            'user'      => [
                'name' => auth()->user()->username ?? 'Chairperson',
                'role' => $this->chairpersonRoleLabel(),
            ],
            'deptName'        => $this->authorizedDeptNamesJoined(),
            'programs'        => $this->authorizedPrograms(),
            'deptPrograms'    => $deptPrograms,
            'yearLevels'      => self::FILTERS['year_level'],
            'academicYears'   => $this->creatableSectionYears(),
            'activeAcademicYear' => (new AcademicYearModel())->activeFormatted(),
            'sections'        => $sections,
            'rosterBySection' => $rosterBySection,
            'enrollmentsBySection' => $enrollmentsBySection,
            'students'        => $students,
        ]);
    }

    /**
     * This chairperson's authorized sections (and their rosters) for ONE
     * term, in the plain-array shape SectionsExporter::build() expects.
     * Mirrors sections()'s own query, filtered to $academicYear and joined
     * to `students` for student_number (sections()'s own roster query only
     * needs username, not the richer identity an export file needs).
     *
     * @return array{sections: list<array{program: string, year_level: string, section: string, capacity: ?int, status: string}>, roster: list<array{program: string, year_level: string, section: string, student_number: string, first_name: string, middle_name: string, last_name: string, email: string}>}
     */
    private function sectionsForExport(string $academicYear): array
    {
        $subDeptIds = $this->authorizedSubDeptIds();

        if ($subDeptIds === []) {
            return ['sections' => [], 'roster' => []];
        }

        $codes = array_column(db_connect()->table('departments')->whereIn('dept_id', $subDeptIds)->get()->getResultArray(), 'code');
        $sectionModel = new SectionModel();

        $sections = [];

        foreach ($codes as $code) {
            $sections = array_merge($sections, $sectionModel->forSubDepartment($code));
        }

        $sections = array_values(array_filter(
            array_column($sections, null, 'section_id'),
            static fn (array $s): bool => $s['academic_year'] === $academicYear
        ));

        $sectionIds = array_column($sections, 'section_id');

        $rosterRows = $sectionIds === [] ? [] : db_connect()->table('users u')
            ->select("u.section_id, s.student_number, u.first_name, u.middle_name, u.last_name, i.secret AS email")
            ->join('auth_groups_users g', 'g.user_id = u.id')
            ->join('students s', 's.user_id = u.id')
            ->join('auth_identities i', "i.user_id = u.id AND i.type = 'email_password'", 'left')
            ->where('g.group', 'student')
            ->where('u.deleted_at', null)
            ->whereIn('u.section_id', $sectionIds)
            ->orderBy('u.username')
            ->get()
            ->getResultArray();

        $sectionById = array_column($sections, null, 'section_id');

        $roster = array_map(static function (array $row) use ($sectionById): array {
            $sec = $sectionById[(int) $row['section_id']];

            return [
                'program'        => $sec['program'],
                'year_level'     => $sec['year_level'],
                'section'        => $sec['section'],
                'student_number' => $row['student_number'],
                'first_name'     => (string) ($row['first_name'] ?? ''),
                'middle_name'    => (string) ($row['middle_name'] ?? ''),
                'last_name'      => (string) ($row['last_name'] ?? ''),
                'email'          => (string) ($row['email'] ?? ''),
            ];
        }, $rosterRows);

        $exportSections = array_map(static fn (array $s): array => [
            'program'    => $s['program'],
            'year_level' => $s['year_level'],
            'section'    => $s['section'],
            'capacity'   => $s['capacity'] !== null ? (int) $s['capacity'] : null,
            'status'     => $s['status'],
        ], $sections);

        return ['sections' => $exportSections, 'roster' => $roster];
    }

    /**
     * GET chairperson/sections/export?academic_year=<term> — downloads a
     * two-sheet .xlsx workbook of this chairperson's authorized sections +
     * rosters for that term. No new authorization surface: a chairperson
     * with no department/no authorized sections just gets a header-only
     * workbook, same as the page's own empty state.
     */
    public function exportSections()
    {
        $academicYear = (string) $this->request->getGet('academic_year');
        $data         = $this->sectionsForExport($academicYear);
        $bytes        = SectionsExporter::toXlsxString(SectionsExporter::build($data['sections'], $data['roster']));

        $filename = 'Sections_'
            . preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $this->authorizedDeptNamesJoined())
            . '_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $academicYear) . '.xlsx';

        return $this->response
            ->setHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet')
            ->setHeader('Content-Disposition', "attachment; filename=\"{$filename}\"")
            ->setBody($bytes);
    }

    /**
     * Create a section for the department up front. Free-typed name — the
     * Schedule Plotting grid's section list is read live from this table,
     * not restricted to any fixed/hardcoded set (see sectionOptions()).
     */
    public function createSection()
    {
        $payload = $this->request->getJSON(true);

        if (! is_array($payload)) {
            return $this->fail('Invalid payload.');
        }

        foreach (['academic_year', 'program', 'year_level', 'section'] as $key) {
            if (! isset($payload[$key]) || ! is_string($payload[$key]) || trim($payload[$key]) === '') {
                return $this->fail("Missing field: {$key}");
            }
        }

        if ($this->authorizedSubDeptIds() === []) {
            return $this->fail('You are not assigned to a department.');
        }

        if (! in_array($payload['program'], $this->authorizedPrograms(), true)) {
            return $this->fail('Invalid program.');
        }

        if (! in_array($payload['year_level'], self::FILTERS['year_level'], true)) {
            return $this->fail('Invalid year level.');
        }

        if (! in_array($payload['academic_year'], $this->creatableSectionYears(), true)) {
            return $this->fail('Invalid academic year.');
        }

        $sectionName = trim($payload['section']);

        if (! preg_match('/^[A-Za-z0-9][A-Za-z0-9 _-]{0,19}$/', $sectionName)) {
            return $this->fail('Section name must be 1-20 letters/numbers (e.g. 1A, BIT2).');
        }

        $capacity = null;

        if (isset($payload['capacity']) && $payload['capacity'] !== '' && $payload['capacity'] !== null) {
            $capacity = (int) $payload['capacity'];

            if ($capacity < 1) {
                return $this->fail('Capacity must be a positive number, or left blank for unlimited.');
            }
        }

        $sections = new SectionModel();

        if ($sections->forContext($payload['academic_year'], $payload['program'], $payload['year_level'], $sectionName) !== null) {
            return $this->fail('That section already exists.');
        }

        $sections->insert([
            'academic_year' => $payload['academic_year'],
            'program'       => $payload['program'],
            'program_id'    => CollegeModel::programIdOfName($payload['program']),
            'year_level'    => $payload['year_level'],
            'section'       => $sectionName,
            'capacity'      => $capacity,
            'origin'        => 'manual',
        ]);

        $this->audit('sections.create', 'section', $sections->getInsertID(), null, $sections->find($sections->getInsertID()));

        return $this->response->setJSON(['ok' => true]);
    }

    /**
     * POST chairperson/sections/import — multipart upload of a Sections/
     * Roster .xlsx workbook plus the target academic_year. Parses the file
     * with SectionsImportParser then hands the rows to
     * processSectionsImport() for the actual create/skip/assign work.
     */
    public function importSections()
    {
        $rules = [
            'file'          => 'uploaded[file]|max_size[file,5120]|ext_in[file,xlsx]',
            'academic_year' => 'required',
        ];

        if (! $this->validate($rules)) {
            return $this->fail(implode(' ', $this->validator->getErrors()));
        }

        if ($this->authorizedSubDeptIds() === []) {
            return $this->fail('You are not assigned to a department.');
        }

        $targetTerm = (string) $this->request->getPost('academic_year');

        if (! in_array($targetTerm, $this->creatableSectionYears(), true)) {
            return $this->fail('Invalid academic year.');
        }

        $file = $this->request->getFile('file');

        if ($file === null || ! $file->isValid()) {
            return $this->fail('Upload failed. Please try again.');
        }

        $parsed = SectionsImportParser::parse($file->getTempName());

        if (! $parsed['ok']) {
            return $this->fail($parsed['error']);
        }

        $createMissingStudents = $this->request->getPost('create_missing_students') === '1';
        $report = $this->processSectionsImport($parsed['sections'], $parsed['roster'], $targetTerm, $createMissingStudents);

        if (! $report['ok']) {
            return $this->fail('Import failed and nothing was saved. Please try again.');
        }

        return $this->response->setJSON(['ok' => true, 'report' => $report]);
    }

    /**
     * The actual bulk create/skip/assign work for an import, given already-
     * parsed row arrays (see SectionsImportParser::parse()) and the target
     * term chosen on the import form. Validates each Sections row exactly
     * like createSection() does, and assigns each Roster row's student via
     * the same SectionBalancer::assignStudent() the page's own "Add a
     * student" control calls — no second validation path.
     *
     * @param list<array{row: int, program: ?string, year_level: ?string, section: ?string, capacity: ?string}> $sectionRows
     * @param list<array{row: int, program: ?string, year_level: ?string, section: ?string, student_number: ?string, first_name: ?string, middle_name: ?string, last_name: ?string, email: ?string}> $rosterRows
     *
     * @return array{ok: bool, sections: array{created: int, skipped: int, errors: list<array{row: int, reason: string}>}, roster: array{assigned: int, over_capacity: int, accounts_created: int, errors: list<array{row: int, reason: string}>}}
     */
    private function processSectionsImport(array $sectionRows, array $rosterRows, string $targetTerm, bool $createMissingStudents = false): array
    {
        $db = db_connect();
        $db->transStart();

        $sectionModel = new SectionModel();
        $authorizedPrograms = $this->authorizedPrograms();

        $created = 0;
        $skipped = 0;
        $sectionErrors = [];

        foreach ($sectionRows as $row) {
            // Trimmed, not case-normalized: a pasted-from-Excel trailing
            // space is an incidental mistake worth absorbing, but "BSIT" vs
            // "bsit" could genuinely be two different records — see the
            // import panel's own warning about matching Program/Year
            // Level/Section exactly against the Sections sheet.
            $program    = trim((string) ($row['program'] ?? ''));
            $yearLevel  = trim((string) ($row['year_level'] ?? ''));
            $sectionName = trim((string) ($row['section'] ?? ''));

            $error = null;

            if (! in_array($program, $authorizedPrograms, true)) {
                $error = 'Invalid program.';
            } elseif (! in_array($yearLevel, self::FILTERS['year_level'], true)) {
                $error = 'Invalid year level.';
            } elseif (! preg_match('/^[A-Za-z0-9][A-Za-z0-9 _-]{0,19}$/', $sectionName)) {
                $error = 'Section name must be 1-20 letters/numbers (e.g. 1A, BIT2).';
            }

            $capacity = null;

            if ($error === null && $row['capacity'] !== null && $row['capacity'] !== '') {
                $capacity = (int) $row['capacity'];

                if ($capacity < 1 || (string) $capacity !== trim((string) $row['capacity'])) {
                    $error = 'Capacity must be a positive number, or left blank for unlimited.';
                }
            }

            if ($error !== null) {
                $sectionErrors[] = ['row' => $row['row'], 'reason' => $error];
                continue;
            }

            if ($sectionModel->forContext($targetTerm, $program, $yearLevel, $sectionName) !== null) {
                $skipped++;
                continue;
            }

            $sectionModel->insert([
                'academic_year' => $targetTerm,
                'program'       => $program,
                'program_id'    => CollegeModel::programIdOfName($program),
                'year_level'    => $yearLevel,
                'section'       => $sectionName,
                'capacity'      => $capacity,
                'origin'        => 'manual',
            ]);

            $this->audit('sections.create', 'section', $sectionModel->getInsertID(), null, $sectionModel->find($sectionModel->getInsertID()));
            $created++;
        }

        $assigned = 0;
        $overCapacity = 0;
        $accountsCreated = 0;
        $rosterErrors = [];
        $studentModel = new StudentModel();
        $welcomeEmails = [];

        foreach ($rosterRows as $row) {
            $program     = trim((string) ($row['program'] ?? ''));
            $yearLevel   = trim((string) ($row['year_level'] ?? ''));
            $sectionName = trim((string) ($row['section'] ?? ''));
            $studentNumber = trim((string) ($row['student_number'] ?? ''));
            $firstName   = trim((string) ($row['first_name'] ?? ''));
            $middleName  = trim((string) ($row['middle_name'] ?? ''));
            $lastName    = trim((string) ($row['last_name'] ?? ''));
            $email       = trim((string) ($row['email'] ?? ''));

            if (! in_array($program, $authorizedPrograms, true)) {
                $rosterErrors[] = ['row' => $row['row'], 'reason' => 'Section does not belong to your department.'];
                continue;
            }

            $section = $sectionModel->forContext($targetTerm, $program, $yearLevel, $sectionName);

            if ($section === null || $this->ownSection((int) $section['section_id']) === null) {
                $rosterErrors[] = ['row' => $row['row'], 'reason' => 'Section not found in the target term.'];
                continue;
            }

            $student = $db->table('students s')
                ->select('s.user_id')
                ->join('users u', 'u.id = s.user_id')
                ->where('s.student_number', $studentNumber)
                ->where('u.deleted_at', null)
                ->get()
                ->getRowArray();

            if ($student === null && $createMissingStudents) {
                if ($firstName === '' || $lastName === '' || $email === '') {
                    $rosterErrors[] = ['row' => $row['row'], 'reason' => 'Missing name/email to create a new student.'];
                    continue;
                }

                $creation = $studentModel->createFromRoster([
                    'first_name'  => $firstName,
                    'middle_name' => $middleName !== '' ? $middleName : null,
                    'last_name'   => $lastName,
                    'email'       => $email,
                    'program_id'  => $section['program_id'] !== null ? (int) $section['program_id'] : null,
                ]);

                if (! $creation['ok']) {
                    $rosterErrors[] = ['row' => $row['row'], 'reason' => $creation['error']];
                    continue;
                }

                $student = ['user_id' => $creation['user_id']];
                $accountsCreated++;
                $welcomeEmails[] = [
                    'email'          => $email,
                    'first_name'     => $firstName,
                    'student_number' => $creation['student_number'],
                    'temp_password'  => $creation['temp_password'],
                ];
            }

            if ($student === null) {
                $rosterErrors[] = ['row' => $row['row'], 'reason' => 'Student not found.'];
                continue;
            }

            $result = (new SectionBalancer())->assignStudent(
                (int) $student['user_id'],
                (int) $section['section_id'],
                (int) auth()->id(),
                'chairperson'
            );

            if (! $result['ok']) {
                $rosterErrors[] = ['row' => $row['row'], 'reason' => $result['error']];
                continue;
            }

            $assigned++;

            if ($result['over_capacity'] ?? false) {
                $overCapacity++;
            }
        }

        $db->transComplete();

        if ($db->transStatus() === false) {
            $db->resetTransStatus();

            return [
                'ok'       => false,
                'sections' => ['created' => 0, 'skipped' => 0, 'errors' => []],
                'roster'   => ['assigned' => 0, 'over_capacity' => 0, 'accounts_created' => 0, 'errors' => []],
            ];
        }

        // Sent only now, after the commit — a rollback (e.g. a later row's
        // write failure) must not leave a student emailed credentials for
        // an account that no longer exists.
        foreach ($welcomeEmails as $welcome) {
            (new StudentWelcomeMailer())->send($welcome['email'], $welcome['first_name'], $welcome['student_number'], $welcome['temp_password']);
        }

        return [
            'ok'       => true,
            'sections' => ['created' => $created, 'skipped' => $skipped, 'errors' => $sectionErrors],
            'roster'   => ['assigned' => $assigned, 'over_capacity' => $overCapacity, 'accounts_created' => $accountsCreated, 'errors' => $rosterErrors],
        ];
    }

    /**
     * Bootstraps the first section for a program/year level/term that has
     * none yet — e.g. from the Dashboard's "Sections to Plot" panel, where a
     * program/year level has real curriculum demand but nothing to plot
     * into. Deliberately a POST the chairperson explicitly triggers (a
     * button click), not something that happens as a side effect of a page
     * load — see SectionBalancer::ensureBaseSection()'s own docblock.
     * Idempotent: a section created by someone else in the meantime is
     * returned as-is, never duplicated.
     */
    public function ensureSection()
    {
        // The dashboard's inline script posts JSON; the plain form fallback
        // (when that script can't run) posts form-encoded fields. Accept both
        // so the action always lands, never silently no-ops.
        // getJSON() throws on a non-JSON body, so it must only be called when
        // the request really is JSON (see IncomingRequest::getJSON()).
        $payload = $this->request->is('json') ? $this->request->getJSON(true) : null;

        if (! is_array($payload)) {
            $payload = $this->request->getPost();
        }

        if (! is_array($payload)) {
            return $this->fail('Invalid payload.');
        }

        foreach (['academic_year', 'program', 'year_level'] as $key) {
            if (! isset($payload[$key]) || ! is_string($payload[$key]) || trim($payload[$key]) === '') {
                return $this->fail("Missing field: {$key}");
            }
        }

        if (! in_array($payload['program'], $this->authorizedPrograms(), true)) {
            return $this->fail('Invalid program.');
        }

        if (! in_array($payload['year_level'], self::FILTERS['year_level'], true)) {
            return $this->fail('Invalid year level.');
        }

        if (! in_array($payload['academic_year'], $this->creatableAcademicYears(), true)) {
            return $this->fail('Invalid academic year.');
        }

        // The dashboard's "gap" panel posts the term-scoped academic_year
        // (see the view's hidden `academic_year` field, sourced from
        // $activeYear) — SectionBalancer::ensureBaseSection() resolves/
        // creates a `sections` row, which is year-scoped now.
        $section = (new SectionBalancer())->ensureBaseSection(
            AcademicYearModel::yearOnly($payload['academic_year']),
            $payload['program'],
            $payload['year_level'],
            (int) auth()->id(),
            'chairperson'
        );

        // AJAX (the dashboard's enhanced path) gets JSON and drives the
        // redirect itself. A plain form submission — JS unavailable, blocked
        // or intercepted — gets a real 302 to Schedule Plotting with the new
        // section pre-selected, so "Create section" always ends up creating
        // AND selecting one instead of dumping raw JSON on the user.
        if (! $this->request->isAJAX()) {
            return redirect()->to(site_url('chairperson/dashboard') . '?' . http_build_query([
                'ay_label'   => (string) ($payload['ay_label'] ?? ''),
                'semester'   => (string) ($payload['semester'] ?? ''),
                'program'    => $payload['program'],
                'year_level' => $payload['year_level'],
                'section'    => $section['section'],
            ]));
        }

        return $this->response->setJSON(['ok' => true, 'section' => $section['section']]);
    }

    /**
     * Delete a section — only if it belongs to this department AND has no
     * students assigned or enrolled. Blocked rather than cascaded so a
     * roster is never silently wiped out by a delete click.
     */
    public function deleteSection()
    {
        $payload = $this->request->getJSON(true);

        if (! is_array($payload) || empty($payload['section_id'])) {
            return $this->fail('Missing section.');
        }

        $section = $this->ownSection((int) $payload['section_id']);

        if ($section === null) {
            return $this->fail('That section does not belong to your department.');
        }

        $rosterCount = db_connect()->table('users')->where('section_id', $section['section_id'])->countAllResults();

        if ($rosterCount > 0) {
            return $this->fail("{$section['section']} still has {$rosterCount} student" . ($rosterCount === 1 ? '' : 's') . ' on its roster. Remove them first.');
        }

        $enrolled = db_connect()->table('enrollments')
            ->select('COUNT(DISTINCT user_id) AS students, GROUP_CONCAT(DISTINCT subject_code ORDER BY subject_code SEPARATOR ", ") AS subjects')
            ->where('section_id', $section['section_id'])
            ->get()
            ->getRowArray();

        if ((int) ($enrolled['students'] ?? 0) > 0) {
            $students = (int) $enrolled['students'];

            return $this->fail("{$section['section']} can't be deleted yet: {$students} student" . ($students === 1 ? ' is' : 's are')
                . " still enrolled in its subjects ({$enrolled['subjects']}). Drop those enrollments first.");
        }

        (new SectionModel())->delete($section['section_id']);

        $this->audit('sections.delete', 'section', $section['section_id'], $section, null);

        return $this->response->setJSON(['ok' => true]);
    }

    /**
     * Assign (or move) a student into one of this department's sections.
     */
    public function assignStudent()
    {
        $payload = $this->request->getJSON(true);

        if (! is_array($payload) || empty($payload['user_id']) || empty($payload['section_id'])) {
            return $this->fail('Missing student or section.');
        }

        $section = $this->ownSection((int) $payload['section_id']);

        if ($section === null) {
            return $this->fail('That section does not belong to your department.');
        }

        $student = db_connect()->table('users u')
            ->select('u.id')
            ->join('auth_groups_users g', 'g.user_id = u.id')
            ->where('g.group', 'student')
            ->where('u.id', (int) $payload['user_id'])
            ->get()
            ->getRowArray();

        if ($student === null) {
            return $this->fail('Student not found.');
        }

        $result = (new SectionBalancer())->assignStudent(
            (int) $student['id'],
            (int) $section['section_id'],
            (int) auth()->id(),
            'chairperson',
            isset($payload['override_reason']) && is_string($payload['override_reason']) ? $payload['override_reason'] : null
        );

        if (! $result['ok']) {
            return $this->response->setStatusCode(400)->setJSON([
                'ok'            => false,
                'error'         => $result['error'],
                'over_capacity' => $result['over_capacity'] ?? false,
            ]);
        }

        return $this->response->setJSON(['ok' => true, 'over_capacity' => $result['over_capacity'] ?? false]);
    }

    /**
     * Remove a student from their section, only if that section belongs to
     * this chairperson's own department.
     */
    public function unassignStudent()
    {
        $payload = $this->request->getJSON(true);

        if (! is_array($payload) || empty($payload['user_id'])) {
            return $this->fail('Missing student.');
        }

        $current = db_connect()->table('users')->select('section_id')->where('id', (int) $payload['user_id'])->get()->getRowArray();

        if ($current === null || $current['section_id'] === null || $this->ownSection((int) $current['section_id']) === null) {
            return $this->fail('That student is not in one of your sections.');
        }

        $userId    = (int) $payload['user_id'];
        $sectionId = (int) $current['section_id'];

        db_connect()->table('users')->where('id', $userId)->update(['section_id' => null]);

        // Section assignment and subject enrollment are tracked separately
        // (enrollments.section_id, not users.section_id) — without this, a
        // student unassigned from their section kept every "enrolled" row
        // pointing at that section, so their schedule/grading rosters still
        // showed classes they were no longer actually placed in. Drop each
        // one the normal way (recomputes tuition, writes a status-change
        // log) rather than a raw status update; holdOverride is set because
        // this is an administrative correction, not the student's own
        // voluntary drop, so an unrelated financial hold shouldn't block it.
        // An enrollment that already has a grade recorded is left alone —
        // drop() refuses those by design, which is correct here too.
        $enrollmentModel = new EnrollmentModel();
        $enrollmentIds   = db_connect()->table('enrollments')
            ->select('enrollment_id')
            ->where('user_id', $userId)
            ->where('section_id', $sectionId)
            ->where('status', 'enrolled')
            ->get()
            ->getResultArray();

        foreach ($enrollmentIds as $row) {
            $enrollmentModel->drop((int) $row['enrollment_id'], 'Removed from section by chairperson', (int) auth()->id(), $userId, true);
        }

        $this->audit('sections.unassign', 'section', $sectionId, ['user_id' => $userId, 'section_id' => $sectionId], ['section_id' => null]);

        return $this->response->setJSON(['ok' => true]);
    }

    /**
     * Read-only preview of what "Rebalance Sections" would do for one
     * program + year level + term: current vs proposed distribution, how
     * many students move, and the reason — nothing is written.
     */
    public function rebalancePreview()
    {
        $group = $this->ownGroup($this->request->getJSON(true));

        if (is_string($group)) {
            return $this->fail($group);
        }

        $analysis = (new SectionBalancer())->analyze(...$group);

        return $this->response->setJSON(['ok' => true, 'preview' => $this->presentAnalysis($analysis)]);
    }

    /**
     * Applies the rebalance. Requires a reason and an explicit confirmation
     * flag, so it can never happen as a side effect of viewing the page.
     */
    public function rebalanceApply()
    {
        $payload = $this->request->getJSON(true);
        $group   = $this->ownGroup($payload);

        if (is_string($group)) {
            return $this->fail($group);
        }

        if (empty($payload['confirm'])) {
            return $this->fail('Confirm the rebalance first.');
        }

        if (! $this->isActiveSchoolYear($group[0])) {
            return $this->fail('Only the active academic year can be rebalanced.');
        }

        $result = (new SectionBalancer())->apply($group[0], $group[1], $group[2], (int) auth()->id(), 'chairperson', (string) ($payload['reason'] ?? ''));

        if (! $result['ok']) {
            return $this->fail($result['error']);
        }

        return $this->response->setJSON([
            'ok'      => true,
            'moved'   => $result['moved'],
            'created' => $result['created'],
            'closed'  => $result['closed'],
        ]);
    }

    /**
     * Manual lifecycle control for one section: proposed / open / finalized /
     * locked / closed, and the auto-balance switch. Audited with a reason.
     */
    public function setSectionState()
    {
        $payload = $this->request->getJSON(true);

        if (! is_array($payload) || empty($payload['section_id'])) {
            return $this->fail('Missing section.');
        }

        $section = $this->ownSection((int) $payload['section_id']);

        if ($section === null) {
            return $this->fail('That section does not belong to your department.');
        }

        $reason = trim((string) ($payload['reason'] ?? ''));

        if ($reason === '') {
            return $this->fail('A reason is required.');
        }

        $update = [];

        if (isset($payload['status'])) {
            if (! in_array($payload['status'], ['proposed', 'open', 'finalized', 'locked', 'closed'], true)) {
                return $this->fail('Invalid status.');
            }

            if ($payload['status'] === 'closed'
                && db_connect()->table('users')->where('section_id', $section['section_id'])->countAllResults() > 0) {
                return $this->fail("Move this section's students out before closing it.");
            }

            $update['status'] = $payload['status'];
        }

        if (array_key_exists('auto_balance', $payload)) {
            $update['auto_balance'] = $payload['auto_balance'] ? 1 : 0;
        }

        if ($update === []) {
            return $this->fail('Nothing to change.');
        }

        (new SectionModel())->update($section['section_id'], $update);

        $this->audit('sections.state', 'section', $section['section_id'], array_intersect_key($section, $update), $update, $reason);

        return $this->response->setJSON(['ok' => true]);
    }

    /**
     * Validates {academic_year, program, year_level} against this
     * chairperson's department. Returns the triple, or an error string.
     *
     * @return list<string>|string
     */
    private function ownGroup($payload)
    {
        if (! is_array($payload)) {
            return 'Invalid payload.';
        }

        foreach (['academic_year', 'program', 'year_level'] as $key) {
            if (empty($payload[$key]) || ! is_string($payload[$key])) {
                return "Missing field: {$key}";
            }
        }

        if (! in_array($payload['program'], $this->authorizedPrograms(), true)) {
            return 'Invalid program.';
        }

        if (! in_array($payload['year_level'], self::FILTERS['year_level'], true)) {
            return 'Invalid year level.';
        }

        return [$payload['academic_year'], $payload['program'], $payload['year_level']];
    }

    private function presentAnalysis(array $a): array
    {
        return [
            'policy'            => $a['policy'],
            'sections'          => array_map(static fn ($s) => [
                'section_id' => (int) $s['section_id'], 'section' => $s['section'], 'status' => $s['status'],
                'count' => $s['count'], 'can_rebalance' => $s['can_rebalance'], 'block_reason' => $s['block_reason'],
            ], $a['sections']),
            'free_sections'     => array_map(static fn ($s) => $s['section'], $a['free_sections']),
            'current_sizes'     => $a['current_sizes'],
            'proposed_sizes'    => $a['plan']['sizes'],
            'students_affected' => $a['students_affected'],
            'has_changes'       => $a['has_changes'],
            'warnings'          => $a['plan']['warnings'],
            'explanation'       => $a['explanation'],
            'locked_count'      => $a['locked_count'],
        ];
    }

    private function audit(string $action, string $entity, $entityId, ?array $before, ?array $after, ?string $reason = null): void
    {
        (new AuditLogModel())->record($action, $entity, $entityId, $before, $after, $reason, (int) auth()->id(), 'chairperson');
    }

    /**
     * The section row, only if it belongs to a sub-department the
     * logged-in user is authorized to schedule for (their own, or one
     * they've been explicitly delegated). See SchedulingAuthorization.
     */
    private function ownSection(int $sectionId): ?array
    {
        return (new SchedulingAuthorization())->ownSection((int) auth()->id(), $sectionId);
    }

    /**
     * Filter options, with programs narrowed to the chairperson's own
     * department when they belong to one.
     */
    private function filters(): array
    {
        $filters                         = self::FILTERS;
        $filters['academic_year']        = $this->academicYears();
        // Not a real context key (contextFromRequest() only resolves
        // self::FILTERS + academic_year) — exposed so views can render the
        // Academic Year / Semester pair as two selects instead of one long
        // combined dropdown.
        $filters['academic_year_labels'] = $this->academicYearLabels();
        $filters['semester']             = ['1st', '2nd', 'Summer'];

        // A chairperson schedules for their own department(s)' programs...
        $ownPrograms = $this->authorizedPrograms();

        // ...PLUS any other program whose curriculum needs a subject this
        // department owns — e.g. General Subjects (no programs of its own)
        // still needs BSIT to show up here, since it's the only place its
        // RED101/GEC101/etc. classes can actually get plotted. The Classes
        // rail itself (see index()'s $subjects filter) still only ever
        // offers the subjects this department owns, even on a borrowed
        // program — sync() enforces the same rule on save.
        $borrowingPrograms = $this->borrowingProgramNames();

        $filters['program'] = array_values(array_unique(array_merge($ownPrograms, $borrowingPrograms)));

        // Sections come from what the department actually has, not a fixed
        // list, so a section created on the Sections page is plottable at once.
        $filters['section'] = $this->sectionOptions($filters['program']);

        return $filters;
    }

    /**
     * Every program (by display name) whose curriculum includes at least
     * one subject this chairperson's department(s) own, besides their own
     * programs — the "someone else needs my subject" side of scheduling.
     * Live, computed from current curriculum_subjects every call, never
     * cached.
     *
     * @return list<string>
     */
    private function borrowingProgramNames(): array
    {
        $subDeptIds = (new SchedulingAuthorization())->authorizedSubDeptIds((int) auth()->id());

        if ($subDeptIds === []) {
            return [];
        }

        $programIds = array_column(
            db_connect()->table('curriculum_subjects cs')
                ->select('c.program_id')
                ->distinct()
                ->join('curriculum c', 'c.curriculum_id = cs.curriculum_id')
                ->join('subjects s', 's.subject_id = cs.subject_id')
                ->whereIn('s.department_id', $subDeptIds)
                ->where('cs.is_active', 1)
                ->where('s.is_active', 1)
                ->get()
                ->getResultArray(),
            'program_id'
        );

        $names = [];

        foreach ($programIds as $programId) {
            $name = CollegeModel::programNameById((int) $programId);

            if ($name !== null) {
                $names[] = $name;
            }
        }

        sort($names);

        return $names;
    }

    /**
     * Section names for the plotting selector: the sections that actually
     * exist (Sections page) for the program, year level and term being
     * viewed, in natural order (BIT2 before BIT10). A section that only
     * appears in old plotted rows is not offered.
     *
     * When nothing exists for that exact context (say, a year level with no
     * sections yet) it offers that same PROGRAM's section names from other
     * year levels, so a new cohort can still be started — never another
     * program's sections, even one this chairperson also schedules for.
     * Only when the requested program has no sections anywhere (or the
     * request carries no program context at all, e.g. a JSON save) does it
     * fall back to the full department-wide list. A department with no
     * programs, or no sections at all yet, genuinely has nothing to offer —
     * this returns an empty list rather than any placeholder/fake names, so
     * the UI shows an honest empty state instead of fabricated options.
     *
     * @param list<string> $programs
     *
     * @return list<string>
     */
    private function sectionOptions(array $programs): array
    {
        if ($programs === []) {
            return [];
        }

        $names = static function ($query): array {
            $rows = array_column($query->select('section')->distinct()->get()->getResultArray(), 'section');
            $rows = array_values(array_unique(array_filter(array_map('trim', $rows), static fn ($n) => $n !== '')));
            natcasesort($rows);

            return array_values($rows);
        };

        $db       = db_connect();
        $program  = $this->request->getGet('program');
        $year     = $this->request->getGet('year_level');
        $ayLabel  = $this->request->getGet('ay_label');
        $semester = $this->request->getGet('semester');
        $academicYear = (is_string($ayLabel) && is_string($semester))
            ? AcademicYearModel::format($ayLabel, $semester)
            : null;

        // The year_level param is absent exactly when contextFromRequest()
        // is about to smart-jump to a borrowed-subject year level (see
        // bestYearLevelForBorrowedSubject() — the Program switch's client
        // side deliberately strips year_level/section so that jump can
        // happen). Without this, sectionOptions() wouldn't know which year
        // level contextFromRequest() is about to land on, and would
        // broaden to every year level's sections instead (e.g. leaking
        // IT2/IT3/IT4 into a 1st-Year-only view).
        if ($year === null && is_string($program) && $academicYear !== null) {
            $year = $this->bestYearLevelForBorrowedSubject($program, $academicYear);
        }

        // Narrow to what is being viewed when the request says so (page
        // loads); JSON saves carry no query string and get the department-wide list.
        if (is_string($program) && in_array($program, $programs, true)) {
            if (is_string($year) && in_array($year, self::FILTERS['year_level'], true)) {
                $scoped = $db->table('sections')->where('program', $program)->where('year_level', $year);

                if ($academicYear !== null) {
                    $scoped->where('academic_year', AcademicYearModel::yearOnly($academicYear));
                }

                // A specific year level IS known/targeted here — whatever
                // sections exist for it (even none) is the honest answer.
                // Previously this fell through to other year levels' names
                // when empty, silently presenting a DIFFERENT year's
                // section as if it were valid for this one — the chair
                // would pick it, and the save would then correctly reject
                // it as invalid, with no clue why. An empty list instead
                // lets the view show a plain "No section created yet" —
                // the real, immediate problem — not a disguised one.
                return $names($scoped);
            }

            // Year level itself isn't known/resolved at all — nothing
            // honest to scope to, so offer this PROGRAM's section names
            // from any year level purely as a starting reference point
            // (never another program's).
            $found = $names($db->table('sections')->where('program', $program));

            if ($found !== []) {
                return $found;
            }
        }

        // No program in the query string at all (e.g. a bare first-login
        // page load, before any filter has been explicitly picked) — scope
        // to just the program AND year level that will actually end up as
        // the default (the same $allowed[0] fallback contextFromRequest()
        // uses for 'program', and self::FILTERS['year_level'][0] for
        // 'year_level'), not every program/year the department owns.
        // Leaving year_level unfiltered here leaked every year level's
        // section names together (e.g. IT1-IT4 all showing under a
        // 1st-Year-only view) the same way leaving program unfiltered
        // leaked another program's section name across programs.
        $defaultProgram   = $programs[0];
        $defaultYearLevel = self::FILTERS['year_level'][0] ?? null;

        if ($defaultYearLevel !== null) {
            $found = $names($db->table('sections')->where('program', $defaultProgram)->where('year_level', $defaultYearLevel));
            if ($found !== []) {
                return $found;
            }
        }

        return $names($db->table('sections')->where('program', $defaultProgram));
    }

    /**
     * Resolve the plotting context from query params, falling back to the
     * first option of each filter.
     */
    private function contextFromRequest(): array
    {
        // The Academic Year / Semester pair is submitted as two separate
        // selects (friendlier than one long combined dropdown) and combined
        // here into the single `academic_year` value the rest of the app
        // already expects everywhere (plotted_schedules, faculty_assignments,
        // sections all just store this one string).
        $ayLabel    = $this->request->getGet('ay_label');
        $aySemester = $this->request->getGet('semester');
        $yearLevelRequested = $this->request->getGet('year_level');

        $context               = [];
        $requestedComboMissing = false;

        foreach ($this->filters() as $key => $allowed) {
            if ($key === 'academic_year_labels') {
                continue; // view-only data, not a real context key
            }

            if ($key === 'academic_year' && $ayLabel !== null && $aySemester !== null) {
                $value = AcademicYearModel::format($ayLabel, $aySemester);
            } else {
                $value = $this->request->getGet($key);
            }

            $isValid = in_array($value, $allowed, true);

            // Only academic_year's fallback is worth surfacing: it means the
            // chairperson picked a Year/Semester combination that has no
            // matching row in Admin > Academic Years, so the page silently
            // reverted to a different term instead of showing what they
            // asked for.
            if ($key === 'academic_year' && $ayLabel !== null && $aySemester !== null && !$isValid) {
                $requestedComboMissing = true;
            }

            $context[$key] = $isValid ? $value : ($allowed[0] ?? '');
        }

        $context['missing_term_combo'] = $requestedComboMissing
            ? AcademicYearModel::format($ayLabel, $aySemester)
            : null;

        // Recover the raw label + semester backing the resolved
        // `academic_year` value (whatever it ended up being — explicit or
        // fallback) so the two-select UI shows the term it actually landed
        // on, not the invalid combination that was requested.
        foreach ((new AcademicYearModel())->findAll() as $row) {
            if (AcademicYearModel::format($row['label'], $row['semester']) === $context['academic_year']) {
                $context['ay_label'] = $row['label'];
                $context['semester'] = $row['semester'];
                break;
            }
        }

        // Section identity is year-scoped, not term-scoped — sections no
        // longer get a new row per semester. Anywhere a `sections` row is
        // looked up/anchored uses this instead of $context['academic_year'],
        // which stays term-scoped for plotted_schedules/faculty_assignments.
        $context['section_year'] = isset($context['ay_label']) ? AcademicYearModel::format($context['ay_label']) : AcademicYearModel::yearOnly($context['academic_year']);

        // Smart default for a BORROWED program (one that needs this
        // department's subject but isn't owned by it — see
        // borrowingProgramNames()): when the chairperson didn't explicitly
        // pick a year level, jump straight to whichever year level actually
        // has this department's subject in that program's curriculum this
        // semester, instead of defaulting to 1st Year and making them click
        // through every year level hoping to find where the work is.
        if ($yearLevelRequested === null) {
            $smartYearLevel = $this->bestYearLevelForBorrowedSubject($context['program'], $context['academic_year']);
            if ($smartYearLevel !== null) {
                $context['year_level'] = $smartYearLevel;
            }
        }

        // $context['section'] above was resolved from filters()['section']
        // (sectionOptions()), which reads 'year_level' straight off the raw
        // query string — exactly the value the smart jump above may have
        // just overridden. When no year_level was requested at all,
        // sectionOptions() can't scope to one and falls back to every
        // section across every year level of this program, so its default
        // can be a DIFFERENT year level's section (e.g. "A" from 1st Year)
        // leaking into this request's actual (possibly smart-jumped) 2nd
        // Year view. Re-validate directly against the section genuinely
        // scoped to the final resolved (academic_year, program,
        // year_level) — the same precise, unambiguous query sync() itself
        // uses to accept a save — so the page's embedded context never
        // disagrees with what a save will actually accept.
        $preciseSections = array_values(array_unique(array_filter(array_map(
            'trim',
            array_column(
                db_connect()->table('sections')
                    ->select('section')
                    ->where('program', $context['program'])
                    ->where('year_level', $context['year_level'])
                    ->where('academic_year', $context['section_year'])
                    ->get()
                    ->getResultArray(),
                'section'
            )
        ), static fn ($n) => $n !== '')));

        if ($preciseSections !== [] && ! in_array($context['section'], $preciseSections, true)) {
            $context['section'] = $preciseSections[0];
        }

        return $context;
    }

    /**
     * The lowest year level, for the given program and term, whose
     * curriculum requires a subject owned by this chairperson's
     * authorized department(s). Null if the program isn't a borrowing
     * program, or has no such requirement this semester.
     */
    private function bestYearLevelForBorrowedSubject(string $program, string $academicYear): ?string
    {
        // Only apply to a BORROWED program (not owned by any department this
        // chairperson is authorized for) — their own program keeps the
        // normal "1st Year" default, since jumping around would be
        // surprising for the day-to-day case this wasn't designed for.
        if (in_array($program, $this->authorizedPrograms(), true)) {
            return null;
        }

        $subDeptIds = $this->authorizedSubDeptIds();
        if ($subDeptIds === []) {
            return null;
        }

        $programId = CollegeModel::programIdOfName($program);
        if ($programId === null) {
            return null;
        }

        $semester = TermCurriculum::semesterOf($academicYear);
        if ($semester === null) {
            return null;
        }

        $yearLevel = db_connect()->table('curriculum_subjects cs')
            ->select('cs.year_level')
            ->join('curriculum cu', 'cu.curriculum_id = cs.curriculum_id')
            ->join('subjects s', 's.subject_id = cs.subject_id')
            ->where('cu.program_id', $programId)
            ->where('cs.semester', $semester)
            ->where('cs.is_active', 1)
            ->where('s.is_active', 1)
            ->whereIn('s.department_id', $subDeptIds)
            ->orderBy('cs.year_level', 'ASC')
            ->get(1)
            ->getRow('year_level');

        if ($yearLevel === null) {
            return null;
        }

        $labels = ['1st Year', '2nd Year', '3rd Year', '4th Year'];
        return $labels[((int) $yearLevel) - 1] ?? null;
    }

    /**
     * Real enrolled headcount for a section, falling back to the capacity
     * policy's target for its program/year level when the section has no
     * students yet (mirrors suggest()'s own $headcount resolution above).
     */
    private function sectionHeadcount(string $sectionYear, string $program, string $yearLevel, string $section): int
    {
        $row = (new SectionModel())->forContext($sectionYear, $program, $yearLevel, $section);

        $headcount = $row === null ? 0 : (int) db_connect()->table('users u')
            ->join('auth_groups_users g', 'g.user_id = u.id')
            ->where('g.group', 'student')->where('u.deleted_at', null)->where('u.section_id', $row['section_id'])
            ->countAllResults();

        if ($headcount > 0) {
            return $headcount;
        }

        return (int) (new CapacityPolicyModel())->resolve(['program' => $program, 'year_level' => $yearLevel])['target'];
    }

    private function rowToBlock(array $row): array
    {
        // An offering-linked row's own section/year_level/program columns
        // are always NULL by design (see PlottedScheduleModel's docblock) —
        // the client used to silently fall back to whatever section/program
        // the VIEWER currently had selected whenever these came back null
        // (see chairperson-plotting.js's overviewSectionLabel()), which made
        // every offering-linked class in the Room Overview/room picker look
        // like it belonged to the viewer's own section even when it had
        // nothing to do with it — including a fully UNATTACHED offering
        // (0 rows in offering_sections, left behind by an unmerge; still
        // genuinely occupies the room, but isn't any section's commitment
        // any more). Resolve the real attached section(s) here instead, so
        // the label shown is honest either way.
        [$section, $yearLevel, $program] = $row['offering_id'] !== null
            ? $this->offeringSectionLabel((int) $row['offering_id'])
            : [$row['section'], $row['year_level'], $row['program']];

        return [
            'day'          => (int) $row['day'],
            'code'         => $row['subject_code'],
            'title'        => $row['subject_title'],
            'prof'         => $row['prof'],
            'room'         => $row['room'],
            'theme'        => $row['theme'],
            'start'        => substr($row['start_time'], 0, 5),
            'end'          => substr($row['end_time'], 0, 5),
            'time_label'   => $row['time_label'],
            'section'      => $section,
            'year_level'   => $yearLevel,
            'program'      => $program,
            // Lets the grid show "who else is in this class" on the
            // viewer's OWN block for a merged subject — previously that was
            // only visible on the standalone Merged Classes page, nowhere
            // in the grid itself.
            'is_merged'    => $row['offering_id'] !== null,
            'roster_count' => $row['offering_id'] !== null ? $this->offeringRosterCount((int) $row['offering_id']) : null,
            // Only actually used by the client for the "Unattached offering"
            // ghost block (its one available action is releasing it — see
            // OfferingController::releaseUnattached()); harmless to include
            // on every other block too, since it's already visible to this
            // chairperson via is_merged/roster_count.
            'offering_id'  => $row['offering_id'] !== null ? (int) $row['offering_id'] : null,
        ];
    }

    /** @var array<int, int> offering_id => roster_count */
    private array $offeringRosterCountCache = [];

    private function offeringRosterCount(int $offeringId): int
    {
        return $this->offeringRosterCountCache[$offeringId]
            ??= (new CourseOfferingModel())->rosterCount($offeringId);
    }

    /** @var array<int, array{0: ?string, 1: ?string, 2: ?string}> offering_id => [section, year_level, program] */
    private array $offeringSectionLabelCache = [];

    /**
     * The real section(s) currently attached to an offering, for display —
     * never the viewer's own context. Multiple attached sections (a genuine
     * merge) are joined ("A & B"); a year_level/program that disagrees
     * across attached sections is shown as "Mixed" rather than picking one
     * arbitrarily; zero attached sections (a schedule left behind by an
     * unmerge — see CourseOfferingModel::unmergeSection()) is reported as
     * such, not silently hidden behind someone else's label.
     *
     * @return array{0: ?string, 1: ?string, 2: ?string} [section, year_level, program]
     */
    private function offeringSectionLabel(int $offeringId): array
    {
        if (isset($this->offeringSectionLabelCache[$offeringId])) {
            return $this->offeringSectionLabelCache[$offeringId];
        }

        $sections = db_connect()->table('offering_sections os')
            ->select('s.section, s.year_level, s.program')
            ->join('sections s', 's.section_id = os.section_id')
            ->where('os.offering_id', $offeringId)
            ->get()
            ->getResultArray();

        if ($sections === []) {
            return $this->offeringSectionLabelCache[$offeringId] = [null, 'Unattached', null];
        }

        $sectionNames = array_values(array_unique(array_column($sections, 'section')));
        $yearLevels   = array_values(array_unique(array_column($sections, 'year_level')));
        $programs     = array_values(array_unique(array_column($sections, 'program')));

        return $this->offeringSectionLabelCache[$offeringId] = [
            implode(' & ', $sectionNames),
            count($yearLevels) === 1 ? $yearLevels[0] : 'Mixed',
            count($programs) === 1 ? $programs[0] : 'Mixed',
        ];
    }

    private function toMinutes(string $hhmm): int
    {
        [$h, $m] = array_map('intval', explode(':', $hhmm));

        return $h * 60 + $m;
    }

    private function fail(string $message)
    {
        return $this->response->setStatusCode(400)->setJSON(['ok' => false, 'error' => $message]);
    }

    /**
     * Department overview: quick stats for the chairperson's own department
     * in the active academic year, plus a way back into Schedule Plotting.
     */
    public function overview()
    {
        $account   = auth()->user();
        $deptModel = new CollegeModel();

        // Scoped to every department this chairperson is authorized for —
        // their own home department PLUS any delegated to them (see
        // SchedulingAuthorization::authorizedSubDeptIds(), the same source
        // of truth Subject Ownership/Curriculum Builder already use) —
        // never just subDeptOfUser()'s single home department, which would
        // silently hide a delegated department's programs from this page.
        $subDeptIds = (new SchedulingAuthorization())->authorizedSubDeptIds((int) auth()->id());

        $deptNames = [];
        $programs  = [];

        if ($subDeptIds !== []) {
            foreach (db_connect()->table('departments')->whereIn('dept_id', $subDeptIds)->orderBy('name')->get()->getResultArray() as $row) {
                $deptNames[(int) $row['dept_id']] = $row['name'];
            }

            foreach ($subDeptIds as $id) {
                $programs = array_merge($programs, $deptModel->programsOfSubDept($id));
            }

            $programs = array_values(array_unique($programs));
        }

        $activeYearRow = (new AcademicYearModel())->where('is_active', 1)->first();
        $activeYear    = $activeYearRow === null ? null : AcademicYearModel::format($activeYearRow['label'], $activeYearRow['semester']);

        $plottedClasses = 0;
        $curriculumSet  = 0;
        $curriculumSlots = count($programs) * count(self::FILTERS['year_level']);

        // Per-section gaps in MY OWN programs' schedules — distinct from
        // needsPlottingCount below, which is cross-department demand for
        // subjects I own. This answers "how complete is my own section's
        // schedule," surfaced on the dashboard as "Sections to Plot" so a
        // chairperson doesn't have to click through every program/year/
        // section combo on Schedule Plotting to find out.
        $plottingGaps = [];

        if ($programs !== [] && $activeYear !== null) {
            $plottedClasses = (new PlottedScheduleModel())
                ->where('academic_year', $activeYear)
                ->whereIn('program', $programs)
                ->countAllResults();

            foreach ($programs as $program) {
                foreach (self::FILTERS['year_level'] as $yearLevel) {
                    $contextSubjects = $this->termSubjectCodes(['academic_year' => $activeYear, 'program' => $program, 'year_level' => $yearLevel]);

                    if ($contextSubjects !== null) {
                        $curriculumSet++;
                    }

                    if ($contextSubjects === null || $contextSubjects === [] || $subDeptIds === []) {
                        continue;
                    }

                    // Only subjects this department actually owns — a
                    // required-but-borrowed subject isn't this chairperson's
                    // to plot from here (see Shared Subject Requests), so
                    // counting it as "to plot" would just point at a dead end.
                    $ownedCodes = array_column(
                        (new SubjectModel())
                            ->whereIn('subject_code', $contextSubjects)
                            ->whereIn('department_id', $subDeptIds)
                            ->findAll(),
                        'subject_code'
                    );

                    if ($ownedCodes === []) {
                        continue;
                    }

                    $sections = array_column(
                        db_connect()->table('sections')
                            ->select('section')
                            ->where(['program' => $program, 'year_level' => $yearLevel, 'academic_year' => AcademicYearModel::yearOnly($activeYear)])
                            ->distinct()
                            ->get()
                            ->getResultArray(),
                        'section'
                    );

                    // Curriculum demand doesn't wait on a section existing
                    // (yearLevelsNeedingAttention(), which drives the Year
                    // level dropdown's own "N to plot" badge, checks the
                    // same thing with no section requirement either) — a
                    // program/year level with real pending subjects but no
                    // section yet is still a real gap. The view's button
                    // posts to ensureSection() (an explicit click, never a
                    // GET side effect — see SectionBalancer::ensureBaseSection())
                    // to bootstrap one, then goes straight to Schedule
                    // Plotting with it selected; 'url' is the no-JS fallback.
                    if ($sections === []) {
                        $plottingGaps[] = [
                            'program'       => $program,
                            'year_level'    => $yearLevel,
                            'section'       => null,
                            'missing_count' => count($ownedCodes),
                            'missing_codes' => $ownedCodes,
                            'academicYear'  => $activeYear,
                            // ay_label/semester travel with the form's POST so
                            // ensureSection() can rebuild the Schedule
                            // Plotting URL for its no-JS redirect fallback
                            // without re-parsing the combined academic_year.
                            'ayLabel'       => $activeYearRow['label'],
                            'semester'      => $activeYearRow['semester'],
                            'ensureUrl'     => site_url('chairperson/sections/ensure'),
                            'plotUrlBase'   => site_url('chairperson/dashboard') . '?' . http_build_query([
                                'ay_label'   => $activeYearRow['label'],
                                'semester'   => $activeYearRow['semester'],
                                'program'    => $program,
                                'year_level' => $yearLevel,
                            ]),
                            'url'           => site_url('chairperson/sections'),
                        ];
                        continue;
                    }

                    foreach ($sections as $section) {
                        $plottedCodes = array_column(
                            db_connect()->table('plotted_schedules')
                                ->select('subject_code')
                                ->where([
                                    'academic_year' => $activeYear, 'program' => $program,
                                    'year_level' => $yearLevel, 'section' => $section,
                                ])
                                ->distinct()
                                ->get()
                                ->getResultArray(),
                            'subject_code'
                        );

                        $missing = array_values(array_diff($ownedCodes, $plottedCodes));

                        if ($missing === []) {
                            continue;
                        }

                        $plottingGaps[] = [
                            'program'       => $program,
                            'year_level'    => $yearLevel,
                            'section'       => $section,
                            'missing_count' => count($missing),
                            'missing_codes' => $missing,
                            'url'           => site_url('chairperson/dashboard') . '?' . http_build_query([
                                'ay_label'   => $activeYearRow['label'],
                                'semester'   => $activeYearRow['semester'],
                                'program'    => $program,
                                'year_level' => $yearLevel,
                                'section'    => $section,
                            ]),
                        ];
                    }
                }
            }

            usort($plottingGaps, static fn (array $a, array $b): int => $b['missing_count'] <=> $a['missing_count']);
        }

        $facultyCount = $subDeptIds === [] ? 0 : db_connect()->table('users u')
            ->join('auth_groups_users g', 'g.user_id = u.id')
            ->where('g.group', 'faculty')
            ->whereIn('u.sub_department_id', $subDeptIds)
            ->where('u.deleted_at', null)
            ->countAllResults();

        // Same numbers the sidebar's own badges show (chairperson/_nav.php,
        // via this same ChairpersonBadgeCounts library) — the Attention
        // Needed panel below surfaces every one of them, not just plotting
        // gaps and swap approvals, so a chair never has to discover a
        // backlog by happening to click into that section. Also the single
        // source for needs_plotting_count below, rather than this method
        // reimplementing that SubjectDemandService walk a second time.
        $badgeCounts = (new ChairpersonBadgeCounts())->forUser((int) auth()->id());

        // Live count of classes (any department's section) that need one of
        // MY owned subjects plotted — mirrors
        // Chairperson\OfferingController::needsPlottingList(). See Merged
        // Classes -> "Needs Plotting" to act on them.
        $needsPlottingCount = $badgeCounts['shared-subjects'];

        // A chairperson delegated across more than one department sees them
        // all named here (not just their home one) — singular phrasing when
        // there's only one, since that's the overwhelmingly common case and
        // reads better than "1 department".
        $deptName = count($deptNames) === 1 ? reset($deptNames) : ($deptNames === [] ? null : implode(', ', $deptNames));

        $deptSections = [];
        if ($programs !== [] && $activeYear !== null) {
            $deptSections = db_connect()->table('sections')
                ->select('section_id, program, year_level, section, capacity, status')
                ->where('academic_year', AcademicYearModel::yearOnly($activeYear))
                ->whereIn('program', $programs)
                ->orderBy('program')
                ->orderBy('year_level')
                ->orderBy('section')
                ->get()
                ->getResultArray();
        }

        return view('chairperson/overview', [
            'pageTitle' => 'Dashboard',
            'user' => [
                'name' => $account->username ?? 'Chairperson',
                'role' => (count($deptNames) === 1 ? reset($deptNames) . ' - ' : '') . 'Chairperson',
            ],
            'deptName'     => $deptName,
            'deptCount'    => count($deptNames),
            'activeYear'   => $activeYear,
            'programs'     => $programs,
            'plottingGaps' => $plottingGaps,
            'deptSections' => $deptSections,
            'stats' => [
                'plotted_classes'     => $plottedClasses,
                'faculty_count'       => $facultyCount,
                'pending_approvals'   => count($this->swapApprovals()),
                'curriculum_set'      => $curriculumSet,
                'curriculum_slots'    => $curriculumSlots,
                'needs_plotting_count' => $needsPlottingCount,
                'grade_approvals_count'       => $badgeCounts['grade-approvals'],
                'grade_change_requests_count' => $badgeCounts['grade-change-requests'],
                'enlistment_approvals_count'  => $badgeCounts['enlistment-approvals'],
                'placement_requests_count'    => $badgeCounts['placement-requests'],
            ],
        ]);
    }

    /**
     * Self-service account page: view/edit display name, view department,
     * change password.
     */
    public function profile()
    {
        $account    = auth()->user();
        $userId     = (int) auth()->id();
        $subDeptIds = $this->authorizedSubDeptIds();
        $deptCodes  = $subDeptIds === [] ? [] : array_column(
            db_connect()->table('departments')->whereIn('dept_id', $subDeptIds)->orderBy('name')->get()->getResultArray(),
            'code'
        );

        $photoMime = db_connect()->table('users')->select('photo_mime')->where('id', $userId)->get()->getRowArray()['photo_mime'] ?? null;

        $myAffiliatedDeptIds = array_column((new FacultyDepartmentModel())->departmentsForFacultyBatch([$userId])[$userId] ?? [], 'sub_dept_id');

        return view('chairperson/profile', [
            'pageTitle' => 'Profile',
            'user' => [
                'name' => $account->username ?? 'Chairperson',
                'role' => $this->chairpersonRoleLabel(),
            ],
            'account' => [
                'id'         => $userId,
                'username'   => $account->username ?? '',
                'email'      => $account->getEmail() ?? '',
                'photo_mime' => $photoMime,
            ],
            'deptName' => $this->authorizedDeptNamesJoined(),
            'deptCode' => $deptCodes === [] ? null : implode(', ', $deptCodes),

            // "Also teach" self-service (see addFacultyAccess()) — lets a
            // chairperson become an assignable instructor in their own
            // department without needing an admin to use Add Faculty.
            'hasDepartment'   => $subDeptIds !== [],
            'alreadyFaculty'  => array_intersect($myAffiliatedDeptIds, $subDeptIds) !== [],
            'coChairs'        => $this->coChairCandidates($subDeptIds, $userId),
        ]);
    }

    /**
     * Co-chairpersons (primary or delegated) of any department this
     * chairperson is authorized for, excluding themselves — the "existing
     * accounts within their department" addFacultyAccess() may also mark as
     * faculty, alongside the chairperson themselves.
     *
     * @param list<int> $subDeptIds
     *
     * @return list<array{id:int, username:string, already_faculty:bool}>
     */
    private function coChairCandidates(array $subDeptIds, int $excludeUserId): array
    {
        if ($subDeptIds === []) {
            return [];
        }

        $db = db_connect();

        $primary = $db->table('users u')
            ->select('u.id, u.username')
            ->join('auth_groups_users g', 'g.user_id = u.id')
            ->where('g.group', 'chairperson')
            ->whereIn('u.sub_department_id', $subDeptIds)
            ->where('u.deleted_at', null)
            ->get()->getResultArray();

        $delegated = $db->table('users u')
            ->select('u.id, u.username')
            ->join('department_schedulers sds', 'sds.user_id = u.id')
            ->whereIn('sds.department_id', $subDeptIds)
            ->where('u.deleted_at', null)
            ->get()->getResultArray();

        $byId = [];

        foreach (array_merge($primary, $delegated) as $row) {
            $id = (int) $row['id'];

            if ($id === $excludeUserId) {
                continue;
            }

            $byId[$id] = $row['username'];
        }

        if ($byId === []) {
            return [];
        }

        $affiliated = (new FacultyDepartmentModel())->departmentsForFacultyBatch(array_keys($byId));

        $out = [];

        foreach ($byId as $id => $username) {
            $out[] = [
                'id'              => $id,
                'username'        => $username,
                'already_faculty' => array_intersect(array_column($affiliated[$id] ?? [], 'sub_dept_id'), $subDeptIds) !== [],
            ];
        }

        usort($out, static fn (array $a, array $b): int => strcasecmp($a['username'], $b['username']));

        return $out;
    }

    /**
     * Self-service: marks either this chairperson, or an existing
     * co-chairperson of one of their own departments, as faculty — granting
     * both the Shield 'faculty' group and a faculty_departments affiliation
     * (never a brand-new account; that stays Admin's via Add Faculty on
     * Admin\DepartmentController). Without this, facultyPanel()/sync()'s
     * assignable-instructor list has no path for a chairperson to appear in
     * it unless an admin separately adds them as faculty.
     */
    public function addFacultyAccess()
    {
        $subDeptIds = $this->authorizedSubDeptIds();

        if ($subDeptIds === []) {
            return redirect()->back()->with('errors', ['You are not assigned to a department yet.']);
        }

        $myId   = (int) auth()->id();
        $userId = (int) ($this->request->getPost('user_id') ?: $myId);

        if ($userId !== $myId) {
            $eligible = in_array($userId, array_column($this->coChairCandidates($subDeptIds, $myId), 'id'), true);

            if (! $eligible) {
                return redirect()->back()->with('errors', ['That account is not eligible — only yourself or a co-chairperson of your department can be added this way.']);
            }
        }

        $users = auth()->getProvider();
        $user  = $users->findById($userId);

        if ($user === null || ! $user->active) {
            return redirect()->back()->with('errors', ['Selected account not found or inactive.']);
        }

        if (! $user->inGroup('faculty')) {
            $user->addGroup('faculty');
        }

        // FacultyDepartmentModel::syncPrimaryToUser() itself now skips any
        // chairperson/dean account, so this can never overwrite the
        // target's own leadership identity — see that method's docblock.
        $fd = new FacultyDepartmentModel();

        foreach ($subDeptIds as $subDeptId) {
            $fd->addAffiliation($userId, $subDeptId, false, $myId, 'chairperson');
        }

        $message = $userId === $myId
            ? 'You can now be assigned to teach subjects in your department.'
            : "{$user->username} can now be assigned to teach subjects in your department.";

        return redirect()->to('/chairperson/profile')->with('message', $message);
    }

    /**
     * Removes a faculty affiliation addFacultyAccess() granted (self or a
     * co-chairperson), across every department this chairperson is
     * authorized for. For the account's OWN affiliation this fully
     * retracts faculty status even if it's their only/primary one; for
     * someone else's, only a secondary affiliation may be removed this way
     * — see Dean\CollegeController::removeFacultyAccess()'s identical
     * reasoning.
     */
    public function removeFacultyAccess()
    {
        $subDeptIds = $this->authorizedSubDeptIds();

        if ($subDeptIds === []) {
            return redirect()->back()->with('errors', ['You are not assigned to a department yet.']);
        }

        $myId   = (int) auth()->id();
        $userId = (int) ($this->request->getPost('user_id') ?: $myId);

        $fd         = new FacultyDepartmentModel();
        $removedAny = false;
        $hadPrimary = false;

        // Secondaries first: addFacultyAccess() affiliates a multi-department
        // chairperson with EVERY authorized department (one primary + the
        // rest secondary). Checking "is the primary my only affiliation?"
        // before those secondaries are gone always saw count > 1, sent the
        // primary to removeAffiliation() — which refuses primaries — and
        // silently left the account still faculty.
        foreach ($fd->departmentsForFaculty($userId) as $aff) {
            if ($aff['is_primary'] || ! in_array($aff['sub_dept_id'], $subDeptIds, true)) {
                continue;
            }

            if ($fd->removeAffiliation($userId, $aff['sub_dept_id'], $myId, 'chairperson')['ok']) {
                $removedAny = true;
            }
        }

        // Re-read after the secondaries are gone: for the account's OWN
        // affiliation, a primary that's now the last one left is removed
        // outright (fully opting out). Someone else's primary is never
        // touched here, and neither is a primary that still has an
        // affiliation outside this chairperson's departments to fall back on.
        $remaining = $fd->departmentsForFaculty($userId);

        if ($userId === $myId && count($remaining) === 1
            && $remaining[0]['is_primary']
            && in_array($remaining[0]['sub_dept_id'], $subDeptIds, true)) {
            $fd->where('user_id', $userId)->where('department_id', $remaining[0]['sub_dept_id'])->where('status', 'active')->delete();
            $hadPrimary = true;
            $removedAny = true;
        }

        if (! $removedAny) {
            return redirect()->back()->with('errors', ['That faculty affiliation was not found.']);
        }

        if ($hadPrimary) {
            $users = auth()->getProvider();
            $user  = $users->findById($userId);

            if ($user !== null && $user->inGroup('faculty')) {
                $user->removeGroup('faculty');
            }
        }

        return redirect()->to('/chairperson/profile')->with('message', 'Faculty access removed.');
    }

    /**
     * Same contract as StudentController::uploadPhoto() — generic
     * users.photo_blob/photo_mime storage, keyed by auth()->id(), not tied
     * to anything student-specific.
     */
    public function uploadPhoto()
    {
        $userId = (int) auth()->id();

        $rules = [
            'photo' => 'uploaded[photo]|max_size[photo,2048]|ext_in[photo,jpg,jpeg,png,webp]|mime_in[photo,image/jpeg,image/png,image/webp]|is_image[photo]',
        ];

        if (! $this->validate($rules)) {
            return redirect()->to('/chairperson/profile')->with('errors', $this->validator->getErrors());
        }

        $file = $this->request->getFile('photo');

        if ($file === null || ! $file->isValid()) {
            return redirect()->to('/chairperson/profile')->with('errors', ['Upload failed. Please try again.']);
        }

        db_connect()->table('users')->where('id', $userId)->update([
            'photo_blob' => file_get_contents($file->getTempName()),
            'photo_mime' => $file->getClientMimeType(),
        ]);

        return redirect()->to('/chairperson/profile')->with('message', 'Profile photo updated.');
    }

    /** Same contract as StudentController::removePhoto(). */
    public function removePhoto()
    {
        db_connect()->table('users')->where('id', (int) auth()->id())->update([
            'photo_blob' => null,
            'photo_mime' => null,
        ]);

        return redirect()->to('/chairperson/profile')->with('message', 'Profile photo removed.');
    }

    public function updateProfile()
    {
        $username = trim((string) $this->request->getPost('username'));

        if ($username === '' || mb_strlen($username) > 100) {
            return redirect()->back()->with('errors', ['Name is required (max 100 characters).']);
        }

        $users = auth()->getProvider();
        $user  = auth()->user();
        $user->username = $username;
        $users->save($user);

        return redirect()->to('/chairperson/profile')->with('message', 'Profile updated.');
    }

    public function updatePassword()
    {
        $current = (string) $this->request->getPost('current_password');
        $new     = (string) $this->request->getPost('new_password');
        $confirm = (string) $this->request->getPost('confirm_password');

        if ($current === '' || $new === '' || $confirm === '') {
            return redirect()->back()->with('errors', ['All password fields are required.']);
        }

        if ($new !== $confirm) {
            return redirect()->back()->with('errors', ['New password and confirmation do not match.']);
        }

        $account = auth()->user();
        $result  = auth()->check(['email' => $account->getEmail(), 'password' => $current]);

        if (! $result->isOK()) {
            return redirect()->back()->with('errors', ['Current password is incorrect.']);
        }

        if (mb_strlen($new) < 8) {
            return redirect()->back()->with('errors', ['New password must be at least 8 characters.']);
        }

        $users = auth()->getProvider();
        $user  = auth()->user();
        $user->password = $new;
        $users->save($user);

        return redirect()->to('/chairperson/profile')->with('message', 'Password changed.');
    }
}
