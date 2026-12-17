<?php

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\Traits\SeedsUsers;

/**
 * Route-layer coverage for the staff-role permission filters added with the
 * staff access panel: registrar grade approvals/overrides, dean's college
 * pages, faculty grading, chairperson grade approvals. Each route is denied
 * for a bare role account (matrix trimmed to empty) and allowed once the
 * matching per-user permission is synced.
 *
 * @internal
 */
final class StaffRoutePermissionsTest extends CIUnitTestCase
{
    use AuthenticationTesting;
    use DatabaseTestTrait;
    use FeatureTestTrait;
    use SeedsUsers;

    protected $refresh   = true;
    protected $namespace = ['CodeIgniter\Shield', 'CodeIgniter\Settings', 'App'];

    private function makeUser(int $id, string $group, string ...$permissions)
    {
        $this->seedUsers($id);
        db_connect()->table('auth_groups_users')->insert(['user_id' => $id, 'group' => $group, 'created_at' => date('Y-m-d H:i:s')]);
        $user = auth()->getProvider()->findById($id);

        if ($permissions !== []) {
            $user->syncPermissions(...$permissions);
        }

        return $user;
    }

    private function deniedUrl(): string
    {
        return rtrim(site_url('/'), '/');
    }

    /**
     * Same logout-first override as AdminAccessPanelTest: Shield's Session
     * authenticator throws on a second login while logged in, and this
     * test switches actors between requests.
     */
    public function actingAs(User $user, bool $pending = false): self
    {
        $authenticator = auth('session')->getAuthenticator();

        if ($authenticator->loggedIn()) {
            $authenticator->logout();
        }

        if ($pending) {
            $authenticator->startLogin($user);
        } else {
            $authenticator->login($user);
        }

        return $this;
    }

    private function assertDenied($result): void
    {
        $result->assertRedirect();
        $this->assertSame($this->deniedUrl(), $result->getRedirectUrl());
    }

    public function testNewlyGatedStaffRoutesRequireTheirPermission(): void
    {
        $cases = [
            ['registrar', '/registrar/grade-approvals', 'grades.view'],
            ['dean', '/dean/college', 'college.manage'],
            ['faculty', '/faculty/grading', 'grades.view'],
            ['chairperson', '/chairperson/grade-approvals', 'grades.view'],
        ];

        $id = 5000;

        foreach ($cases as [$group, $uri, $permission]) {
            // Bare role account: matrix trimmed, no per-user permission yet.
            $this->actingAs($this->makeUser($id++, $group));
            $this->assertDenied($this->get($uri));

            // With the matching permission synced, the route passes the filter.
            $this->actingAs($this->makeUser($id++, $group, $permission));
            $this->get($uri)->assertStatus(200);
        }
    }

    public function testRegistrarOverrideActionsRequireEnrollmentOverride(): void
    {
        // Granting/revoking a student-progress override is an
        // enrollment.override action — a bare registrar is denied before the
        // controller runs.
        $this->actingAs($this->makeUser(5100, 'registrar'));
        $this->assertDenied($this->withSession()->post('/registrar/student-progress/grant-override', [
            csrf_token() => csrf_hash(),
        ]));

        // The informational student-progress page itself stays ungated
        // (group-only), same as before.
        $this->actingAs($this->makeUser(5101, 'registrar'));
        $this->get('/registrar/student-progress')->assertStatus(200);
    }
}
