<?php

namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use Config\AuthGroups;

class RoleController extends BaseController
{
    /**
     * Presentational accents only — which groups exist and what each can do
     * comes from Config\AuthGroups (CodeIgniter Shield's one source of
     * truth for roles/permissions), so this legend can never drift out of
     * sync with what's actually enforced on every filtered route.
     */
    private const ACCENTS = [
        'superadmin'  => ['color' => '#be123c', 'bg' => '#ffe4e6'],
        'admin'       => ['color' => '#5b21b6', 'bg' => '#ede9fe'],
        'dean'        => ['color' => '#6d28d9', 'bg' => '#ede9fe'],
        'chairperson' => ['color' => '#1d4ed8', 'bg' => '#e8eeff'],
        'faculty'     => ['color' => '#059669', 'bg' => '#e6f7ef'],
        'registrar'   => ['color' => '#0e7490', 'bg' => '#e0f2fe'],
        'finance'     => ['color' => '#b45309', 'bg' => '#fef3c7'],
        'student'     => ['color' => '#d97706', 'bg' => '#fff2db'],
        'user'        => ['color' => '#475569', 'bg' => '#f1f5f9'],
    ];

    public function index()
    {
        $config = new AuthGroups();

        $roleModel = [];

        foreach ($config->matrix as $group => $grants) {
            $info   = $config->groups[$group] ?? ['title' => ucfirst($group)];
            $accent = self::ACCENTS[$group] ?? ['color' => '#475569', 'bg' => '#f1f5f9'];

            $roleModel[] = [
                'role'  => $info['title'],
                'color' => $accent['color'],
                'bg'    => $accent['bg'],
                'perms' => $this->describeGrants($config->permissions, $grants),
            ];
        }

        return view('admin/roles/index', [
            'pageTitle'   => 'Roles',
            'activeAdmin' => 'roles',
            'roleModel'   => $roleModel,
        ]);
    }

    /**
     * Expands a group's grant list from AuthGroups::$matrix — which may
     * include 'foo.*' wildcards — into the human-readable descriptions of
     * every permission it actually unlocks, pulled from AuthGroups::$permissions.
     *
     * @return string[]
     */
    private function describeGrants(array $permissions, array $grants): array
    {
        if ($grants === []) {
            return ['No administrative permissions — access is limited to their own portal pages.'];
        }

        $out = [];

        foreach ($grants as $grant) {
            if (str_ends_with($grant, '.*')) {
                $prefix = substr($grant, 0, -1); // keep the trailing dot

                foreach ($permissions as $key => $description) {
                    if (str_starts_with($key, $prefix)) {
                        $out[$key] = $description;
                    }
                }

                continue;
            }

            if (isset($permissions[$grant])) {
                $out[$grant] = $permissions[$grant];
            }
        }

        return array_values($out);
    }
}
