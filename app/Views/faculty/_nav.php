<?php

/**
 * Single source of truth for the faculty portal's sidebar. Every faculty
 * view used to redefine this array inline (6 copies), which let newer items
 * silently drift — "Correction Requests" was only present on the 3 grading
 * pages and missing from Dashboard/Schedule/Availability/Profile. `require`
 * this file instead of inlining the array so the sidebar can never diverge
 * again — mirrors chairperson/_nav.php's exact fix for the same problem.
 *
 * @return array<string, array<string, array{label: string, icon: string, url: string, help?: array{title: string, text: string}}>>
 */
return [
    '' => [
        'dashboard' => ['label' => 'Dashboard', 'icon' => 'dashboard', 'url' => 'faculty/dashboard', 'help' => [
            'title' => 'Teaching Loads',
            'text'  => "Your assigned classes and units for the term, plus any loads still unassigned that you could pick up. Offer or request a swap with a colleague here — it only transfers once your chairperson approves it.",
        ]],
        'schedule' => ['label' => 'Schedule', 'icon' => 'calendar_month', 'url' => 'faculty/schedule', 'help' => [
            'title' => 'My Schedule',
            'text'  => "Your weekly teaching schedule — days, times, rooms, and sections for everything you're currently assigned.",
        ]],
        'availability' => ['label' => 'Availability', 'icon' => 'event_available', 'url' => 'faculty/availability', 'help' => [
            'title' => 'Availability',
            'text'  => "Set the times you're available to teach — what your chairperson sees when assigning you to a class while plotting the schedule.",
        ]],
        'grading' => ['label' => 'Grading', 'icon' => 'grade', 'url' => 'faculty/grading', 'help' => [
            'title' => 'Grading',
            'text'  => "Enter and submit grades for your classes. Once submitted, a class moves into the chair → dean → registrar approval chain and you can no longer edit it directly — use Correction Requests for that.",
        ]],
        'grading-change-requests' => ['label' => 'Correction Requests', 'icon' => 'history_edu', 'url' => 'faculty/grading/change-requests', 'help' => [
            'title' => 'Correction Requests',
            'text'  => "Request a change to a grade that's already locked and official. It needs chair, then dean, then registrar sign-off before the correction actually applies.",
        ]],
    ],
];
