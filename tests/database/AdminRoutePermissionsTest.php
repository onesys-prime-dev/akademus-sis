<?php

use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\Traits\SeedsUsers;

/**
 * Every route in the admin group layers a per-action permission filter on
 * top of the group check (same deny-by-default pattern as finance/registrar).
 * A bare admin-group account (matrix grants only admin.access) must be
 * denied each of them, and holding the matching permission must pass.
 *
 * @internal
 */
final class AdminRoutePermissionsTest extends CIUnitTestCase
{
    use AuthenticationTesting;
    use DatabaseTestTrait;
    use FeatureTestTrait;
    use SeedsUsers;

    protected $refresh   = true;
    protected $namespace = ['CodeIgniter\Shield', 'CodeIgniter\Settings', 'App'];

    private function adminWith(int $id, string ...$permissions)
    {
        $this->seedUsers($id);
        db_connect()->table('auth_groups_users')->insert(['user_id' => $id, 'group' => 'admin', 'created_at' => date('Y-m-d H:i:s')]);
        $user = auth()->getProvider()->findById($id);
        $user->syncPermissions(...$permissions);

        return $user;
    }

    private function assertDeniedRedirect($result): void
    {
        $result->assertRedirect();
        $this->assertSame(rtrim(site_url('/'), '/'), $result->getRedirectUrl());
    }

    /** @dataProvider gatedRoutes */
    public function testPermissionIsRequired(string $permission, string $method, string $uri): void
    {
        $withoutIt = $this->adminWith(3001, 'admin.access');
        $this->actingAs($withoutIt);
        $result = $method === 'GET' ? $this->get($uri) : $this->withSession()->post($uri, [csrf_token() => csrf_hash()]);
        $this->assertDeniedRedirect($result);

        $withIt = $this->adminWith(3002, 'admin.access', $permission);
        $this->actingAs($withIt);
        $result = $method === 'GET' ? $this->get($uri) : $this->withSession()->post($uri, [csrf_token() => csrf_hash()]);
        $result->assertStatus(200); // a 4xx/5xx here would mean the permission filter itself rejected it
    }

    public static function gatedRoutes(): array
    {
        return [
            'programs'          => ['programs.manage', 'GET', '/admin/programs'],
            'subjects'          => ['subjects.manage', 'GET', '/admin/subjects'],
            'curriculum'        => ['curriculum.manage', 'GET', '/admin/curriculum'],
            'colleges'          => ['org-structure.manage', 'GET', '/admin/colleges'],
            'rooms'             => ['facilities.manage', 'GET', '/admin/rooms'],
            'academic-years'    => ['academic-years.manage', 'GET', '/admin/academic-years'],
            'academic-settings' => ['academic-settings.manage', 'GET', '/admin/academic-settings'],
            'branding'          => ['branding.manage', 'GET', '/admin/branding'],
            'grading-scales'    => ['grading-scales.manage', 'GET', '/admin/grading-scales'],
            'audit-logs'        => ['system.audit', 'GET', '/admin/audit-logs'],
        ];
    }

    public function testUsersRosterNeedsCreateOrEdit(): void
    {
        // Academic-only admin holds neither users.create nor users.edit.
        $this->actingAs($this->adminWith(3011, 'admin.access', 'curriculum.manage'));
        $this->assertDeniedRedirect($this->get('/admin/users'));

        // Either users.create or users.edit is enough (comma = OR).
        $this->actingAs($this->adminWith(3012, 'admin.access', 'users.create'));
        $this->get('/admin/users')->assertStatus(200);

        $this->actingAs($this->adminWith(3013, 'admin.access', 'users.edit'));
        $this->get('/admin/users')->assertStatus(200);
    }

    public function testDashboardAndRolesStayGroupGatedOnly(): void
    {
        // Informational pages that reveal nothing beyond "you're an admin":
        // a bare admin-group account (admin.access only) still sees them.
        $this->actingAs($this->adminWith(3020, 'admin.access'));

        $this->get('/admin/roles')->assertStatus(200);
        $this->get('/admin/dashboard')->assertStatus(200);
    }
}
