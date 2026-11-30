<?php

/**
 * Single source of truth for the student portal's sidebar. Every student
 * view used to redefine this array inline (8 copies), which let it drift —
 * 5 of 7 copies had the COR/COE help text swapped (claimed COR needs a
 * downpayment and COE doesn't; GeneratedDocumentModel::corEligibility()/
 * coeEligibility() show it's the other way around: COR only needs active
 * enrollment, COE additionally needs at least one payment made). `require`
 * this file instead of inlining the array so the sidebar — and its help
 * text — can't diverge again, mirroring chairperson/_nav.php's and
 * faculty/_nav.php's identical fix for the same class of problem.
 *
 * @return array<string, array<string, array{label: string, icon: string, url: string, help?: array{title: string, text: string}}>>
 */
return [
    '' => [
        'dashboard' => ['label' => 'Dashboard', 'icon' => 'home', 'url' => 'student/dashboard', 'help' => [
            'title' => 'Student Dashboard',
            'text'  => "Your at-a-glance view: today's schedule, upcoming classes, and recent grade/tuition activity. Use the sidebar to get to any other part of your student portal.",
        ]],
        'tuition' => ['label' => 'Tuition & Fees', 'icon' => 'payments', 'url' => 'student/tuition', 'help' => [
            'title' => 'Tuition & Fees',
            'text'  => "Your current assessment, payment history, and balance. Upload proof of an off-site payment here for Finance to review, or see your installment schedule.",
        ]],
        'schedule' => ['label' => 'My Schedule', 'icon' => 'calendar_month', 'url' => 'student/schedule', 'help' => [
            'title' => 'My Schedule',
            'text'  => "Your weekly class schedule for the current term — days, times, rooms, and instructors for everything you're enrolled in.",
        ]],
        'grades' => ['label' => 'My Grades', 'icon' => 'grade', 'url' => 'student/grades', 'help' => [
            'title' => 'My Grades',
            'text'  => "Your official grades, term by term — enrolled subjects show up right away; the final grade appears once it's locked by the registrar.",
        ]],
        'curriculum' => ['label' => 'Curriculum Checklist', 'icon' => 'checklist', 'url' => 'student/curriculum', 'help' => [
            'title' => 'Curriculum Checklist',
            'text'  => "Your whole curriculum, year by year, checked off against your locked grades: passed, failed, enrolled now, or still remaining — plus your computed GWA.",
        ]],
        'enlistment' => ['label' => 'Enlistment', 'icon' => 'playlist_add_check', 'url' => 'student/enlistment', 'help' => [
            'title' => 'Enlistment',
            'text'  => "Select your subjects for next term and submit them for approval. Only available while your department's enlistment window is open; otherwise you'll enroll directly once sections open.",
        ]],
        'documents' => ['label' => 'Documents', 'icon' => 'description', 'url' => 'student/documents', 'help' => [
            'title' => 'Documents',
            'text'  => "Request a Certificate of Registration (available once you're enrolled, balance or not) or Certificate of Enrollment (needs at least a downpayment), and track their status.",
        ]],
        'clearance' => ['label' => 'Clearance', 'icon' => 'verified', 'url' => 'student/clearance', 'help' => [
            'title' => 'Clearance Status',
            'text'  => "Read-only status of your graduation clearance case, one row per office that needs to sign off (e.g. Accounting, Library). Opened by the registrar once you're a graduation candidate.",
        ]],
    ],
];
