<?php

declare(strict_types=1);

/**
 * This file is part of CodeIgniter Shield.
 *
 * (c) CodeIgniter Foundation <admin@codeigniter.com>
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace Config;

use CodeIgniter\Shield\Config\AuthGroups as ShieldAuthGroups;

class AuthGroups extends ShieldAuthGroups
{
    /**
     * --------------------------------------------------------------------
     * Default Group
     * --------------------------------------------------------------------
     * The group that a newly registered user is added to.
     */
    public string $defaultGroup = 'user';

    /**
     * --------------------------------------------------------------------
     * Groups
     * --------------------------------------------------------------------
     * An associative array of the available groups in the system, where the keys
     * are the group names and the values are arrays of the group info.
     *
     * Whatever value you assign as the key will be used to refer to the group
     * when using functions such as:
     *      $user->addGroup('superadmin');
     *
     * @var array<string, array<string, string>>
     *
     * @see https://codeigniter4.github.io/shield/quick_start_guide/using_authorization/#change-available-groups for more info
     */
    public array $groups = [

        /* ------------------- DEMO EXAMPLES -----------------------
        'developer' => [
            'title'       => 'Developer',
            'description' => 'Site programmers.',
        ],
        'user' => [
            'title'       => 'User',
            'description' => 'General users of the site. Often customers.',
        ],
        'beta' => [
            'title'       => 'Beta User',
            'description' => 'Has access to beta-level features.',
        ],
        */

        // SIS 
        'superadmin' => [
            'title'       => 'Super Admin',
            'description' => 'has access to all',
        ],

        'admin' => [
            'title'       => 'Administrator',
            'description' => 'System Administrator',
        ],

        'registrar' => [
            'title'       => 'Registrar',
            'description' => 'Registrar staff',
        ],

        'faculty' => [
            'title'       => 'Faculty',
            'description' => 'Faculty members',
        ],

        'dean' => [
            'title'       => 'Dean',
            'description' => 'College deans',
        ],

        'chairperson' => [
            'title'       => 'Chairperson',
            'description' => 'Department chairpersons',
        ],

        'finance' => [
            'title'       => 'Finance',
            'description' => 'Finance/Accounting staff',
        ],

        'student' => [
            'title'       => 'Student',
            'description' => 'Student users',
        ],

        'user' => [
            'title'       => 'User',
            'description' => 'General users of the site. Often customers.',
        ],
    ];

    /**
     * --------------------------------------------------------------------
     * Permissions
     * --------------------------------------------------------------------
     * The available permissions in the system.
     *
     * If a permission is not listed here it cannot be used.
     */
    public array $permissions = [
        'admin.access'        => 'Can access the sites admin area',
        'admin.settings'      => 'Can access the main site settings',
        'users.manage-admins' => 'Can manage other admins',
        'users.create'        => 'Can create new non-admin users',
        'users.edit'          => 'Can edit existing non-admin users',
        'users.delete'        => 'Can delete existing non-admin users',
        'students.view'       => 'Can look up any student record',
        'students.manage'     => "Can change a student's status, curriculum and enrollments (add, drop, prerequisite override)",
        'college.manage'       => 'Can view their college\'s departments/faculty/students, assign/reassign department chairpersons, add departments, and edit college details (own college only)',
        'fees.view'            => 'Can view tuition rates and student fee assessments',
        'fees.manage'          => 'Can set tuition rates and record student payments',
        'grades.manage'        => 'Can submit, recommend, note, approve, or lock grades at any workflow stage',
        'grades.view'          => 'Can view grade records and approval history',
        'calendar.manage'      => 'Can set grading and registration windows on academic terms',
        'calendar.override'    => 'Can submit/enroll outside an open grading or registration window',
        'enrollment.override'  => 'Can override prerequisite or capacity checks when enrolling a student',
        'clearance.manage'     => 'Can initiate, clear, deny, and finalize graduation clearance cases',
        'documents.issue'      => 'Can generate and release official student documents (TOR, certificates)',
        'enlistment.manage'    => 'Can give final approval on a submitted enlistment cart, converting it into real enrollments',
        'finance.view'         => 'Can view finance dashboards, ledgers, and reports',
        'finance.assess'       => 'Can manage discounts/scholarships applied to student assessments',
        'finance.cashier'      => 'Can record payments and review payment proofs',
        'finance.manage'       => 'Can manage financial holds, official receipts, and finance configuration',
        'finance.override'     => 'Can bypass a financial hold or unpaid-balance gate',
        'programs.manage'          => 'Can create, edit, and transfer degree programs',
        'subjects.manage'          => 'Can create, edit, and manage subject substitutions',
        'curriculum.manage'        => 'Can create, edit, and manage curricula and their subjects',
        'org-structure.manage'     => 'Can manage colleges, departments, department faculty, and affiliations',
        'facilities.manage'        => 'Can manage rooms and floors',
        'academic-years.manage'    => 'Can create academic years, set/sync the active year, and run rollovers',
        'academic-settings.manage' => 'Can manage academic settings',
        'branding.manage'          => 'Can manage site branding',
        'grading-scales.manage'    => 'Can manage grading scales',
        'system.audit'             => 'Can view audit logs and academic health oversight tools',
        // 'beta.access'        => 'Can access beta-level features',
    ];

    /**
     * --------------------------------------------------------------------
     * Presets
     * --------------------------------------------------------------------
     * Named bundles of permissions, keyed by group then preset slug. A
     * preset is a convenient starting point for `syncPermissions()` — not
     * a Shield group — so individual permissions can still be toggled on
     * top of it afterward.
     */
    public array $presets = [
        'admin' => [
            'full-administrator' => [
                'label'       => 'Full Administrator',
                'permissions' => [
                    'admin.access', 'programs.manage', 'subjects.manage',
                    'curriculum.manage', 'org-structure.manage',
                    'facilities.manage', 'academic-years.manage',
                    'academic-settings.manage', 'branding.manage',
                    'grading-scales.manage', 'system.audit',
                    'users.create', 'users.edit', 'users.delete',
                    'users.manage-admins', 'students.view', 'students.manage',
                    'fees.view', 'fees.manage',
                ],
            ],
            'academic-structure-admin' => [
                'label'       => 'Academic Structure Admin',
                'permissions' => [
                    'admin.access', 'programs.manage', 'subjects.manage',
                    'curriculum.manage', 'org-structure.manage',
                    'facilities.manage', 'academic-years.manage',
                    'grading-scales.manage',
                ],
            ],
            'user-access-admin' => [
                'label'       => 'User & Access Admin',
                'permissions' => [
                    'admin.access', 'users.create', 'users.edit',
                    'users.delete', 'users.manage-admins',
                ],
            ],
        ],
        // One default preset per staff role, reproducing exactly what that
        // role's group matrix granted before it was trimmed — used by the
        // rollout command so existing accounts lose nothing on deploy, and
        // as the starting bundle for newly created/promoted accounts.
        // Individual permissions can still be toggled from the access panel.
        'registrar' => [
            'full-registrar' => [
                'label'       => 'Full Registrar',
                'permissions' => [
                    'students.view', 'students.manage', 'fees.view',
                    'grades.manage', 'grades.view', 'calendar.manage',
                    'calendar.override', 'enrollment.override',
                    'clearance.manage', 'documents.issue', 'enlistment.manage',
                ],
            ],
        ],
        'faculty' => [
            'full-faculty' => [
                'label'       => 'Full Faculty',
                'permissions' => ['grades.manage', 'grades.view'],
            ],
        ],
        'dean' => [
            'full-dean' => [
                'label'       => 'Full Dean',
                'permissions' => ['grades.manage', 'grades.view', 'college.manage'],
            ],
        ],
        'chairperson' => [
            'full-chairperson' => [
                'label'       => 'Full Chairperson',
                'permissions' => ['grades.manage', 'grades.view'],
            ],
        ],
        'finance' => [
            'full-finance' => [
                'label'       => 'Full Finance',
                'permissions' => [
                    'fees.view', 'fees.manage', 'finance.view', 'finance.assess',
                    'finance.cashier', 'finance.manage', 'finance.override',
                ],
            ],
        ],
    ];

    /**
     * --------------------------------------------------------------------
     * Permissions Matrix
     * --------------------------------------------------------------------
     * Maps permissions to groups.
     *
     * This defines group-level permissions.
     */
    public array $matrix = [
        'superadmin' => [
            'admin.*',
            'users.*',
            'students.*',
            'college.*',
            'fees.*',
            'grades.*',
            'calendar.*',
            'enrollment.*',
            'clearance.*',
            'documents.*',
            'finance.*',
            'enlistment.manage',
            'programs.*',
            'subjects.*',
            'curriculum.*',
            'org-structure.*',
            'facilities.*',
            'academic-years.*',
            'academic-settings.*',
            'branding.*',
            'grading-scales.*',
            'system.*',
        ],
        // Trimmed to a minimal baseline: Shield's can() is additive-only
        // (group matrix OR user permission, never a user-level subtraction
        // from the matrix), so every real admin capability must come from
        // a per-user permission (applied via a preset's syncPermissions(),
        // then adjusted with addPermission()/removePermission()) rather
        // than this matrix — otherwise per-user restriction would be
        // impossible for every admin-group account.
        'admin' => [
            'admin.access',
        ],
        // Staff roles trimmed to an empty baseline for the same reason as
        // admin above: their capability now comes from per-user permissions
        // seeded by that role's preset (see $presets) and adjusted from the
        // access panel. `can()` cannot subtract a matrix grant per user, so
        // a non-empty matrix would make per-account restriction impossible.
        'registrar'   => [],
        'faculty'     => [],
        'dean'        => [],
        'chairperson' => [],
        'finance'     => [],
        'student'     => [],
        'user'        => [],
    ];
}
