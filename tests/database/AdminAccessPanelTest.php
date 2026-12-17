<?php

use CodeIgniter\Shield\Entities\User;
use CodeIgniter\Shield\Test\AuthenticationTesting;
use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;
use CodeIgniter\Test\FeatureTestTrait;
use Tests\Support\Traits\SeedsUsers;

/**
 * HTTP-level coverage for the admin access panel: route/target guards,
 * preset application, per-permission diffing, and the capped-preset step
 * on admin creation (store) and promotion into the admin group (update).
 *
 * @internal
 */
final class AdminAccessPanelTest extends CIUnitTestCase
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

    private function fresh(int $id)
    {
        return auth()->getProvider()->findById($id);
    }

    private function preset(string $slug, string $group = 'admin'): array
    {
        return (new Config\AuthGroups())->presets[$group][$slug]['permissions'];
    }

    private function denialUrl(): string
    {
        return rtrim(site_url('/'), '/');
    }

    /**
     * Overrides Shield's AuthenticationTesting::actingAs(): its Session
     * authenticator throws on a second login while the session still holds
     * a logged-in user, and these tests switch actors between requests.
     * Logging the previous actor out first lets a test call actingAs()
     * as many times as it needs.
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

    public function testPanelGuards(): void
    {
        $super     = $this->makeUser(3100, 'superadmin');
        $super2    = $this->makeUser(3101, 'superadmin');
        $this->makeUser(3102, 'admin', 'admin.access');
        $registrar = $this->makeUser(3103, 'registrar');

        // Admin targets stay gated on users.manage-admins: the panel route
        // filter passes on users.edit, but the controller re-check refuses.
        $editor = $this->makeUser(3104, 'admin', 'admin.access', 'users.edit');
        $this->actingAs($editor);
        $this->get('/admin/users/3102/access')->assertStatus(403);

        // …while the same users.edit-only actor CAN open a staff target's
        // panel — non-admin targets need only users.edit.
        $this->actingAs($editor);
        $this->get('/admin/users/' . $registrar->id . '/access')->assertStatus(200);

        $this->actingAs($super);

        // Sanity: an admin-only target renders the panel.
        $this->get('/admin/users/3102/access')->assertStatus(200);

        // Target scope: superadmin target and self-edit → 403; a staff
        // (registrar) target is a manageable target too.
        $this->get('/admin/users/' . $super2->id . '/access')->assertStatus(403);
        $this->get('/admin/users/' . $super->id . '/access')->assertStatus(403);
        $this->get('/admin/users/' . $registrar->id . '/access')->assertStatus(200);

        // Mutating actions enforce the same guards, not just the GET.
        $this->actingAs($super);
        $this->withSession()->post('/admin/users/' . $super->id . '/access/apply-preset', [
            'preset' => 'full-administrator', csrf_token() => csrf_hash(),
        ])->assertStatus(403);
        $this->withSession()->post('/admin/users/' . $super2->id . '/access/update', [
            'permissions' => ['admin.access'], csrf_token() => csrf_hash(),
        ])->assertStatus(403);

        // A staff target is accepted by the mutating actions (redirects
        // back to the panel rather than 403) when the hidden `as` names a
        // held group.
        $this->actingAs($super);
        $this->withSession()->post('/admin/users/' . $registrar->id . '/access/update', [
            'as' => 'registrar', 'permissions' => ['students.view'], csrf_token() => csrf_hash(),
        ])->assertRedirect();
    }

    public function testApplyPresetReplacesPermissionsAndCapsToActor(): void
    {
        $super = $this->makeUser(3200, 'superadmin');

        // Superadmin: preset fully applied (previous extra is replaced).
        $this->makeUser(3201, 'admin', 'admin.access', 'branding.manage');

        $this->actingAs($super);
        $result = $this->withSession()->post('/admin/users/3201/access/apply-preset', [
            'as' => 'admin', 'preset' => 'academic-structure-admin', csrf_token() => csrf_hash(),
        ]);
        $result->assertRedirect();

        $this->assertEqualsCanonicalizing($this->preset('academic-structure-admin'), $this->fresh(3201)->getPermissions());
        $this->seeInDatabase('audit_logs', ['action' => 'user.access_changed', 'entity_id' => '3201']);

        // Invalid slug: rejected, permissions untouched.
        $before = $this->fresh(3201)->getPermissions();
        $this->actingAs($super);
        $this->withSession()->post('/admin/users/3201/access/apply-preset', [
            'as' => 'admin', 'preset' => 'no-such-preset', csrf_token() => csrf_hash(),
        ])->assertRedirect();
        $this->assertEqualsCanonicalizing($before, $this->fresh(3201)->getPermissions());

        // Capped: an admin actor can only apply what they themselves hold.
        $actor = $this->makeUser(3202, 'admin', 'admin.access', 'users.manage-admins', 'programs.manage', 'users.edit');
        $this->actingAs($actor);
        $this->withSession()->post('/admin/users/3201/access/apply-preset', [
            'as' => 'admin', 'preset' => 'full-administrator', csrf_token() => csrf_hash(),
        ])->assertRedirect();

        $this->assertEqualsCanonicalizing(
            ['admin.access', 'users.manage-admins', 'programs.manage', 'users.edit'],
            $this->fresh(3201)->getPermissions()
        );
    }

    public function testUpdateAccessDiffsAgainstCurrentAndCapsToActor(): void
    {
        $super = $this->makeUser(3300, 'superadmin');
        $this->makeUser(3301, 'admin', 'admin.access', 'curriculum.manage', 'branding.manage');

        // Full admin: removes unchecked, adds newly checked, keeps the rest.
        $this->actingAs($super);
        $this->withSession()->post('/admin/users/3301/access/update', [
            'as' => 'admin',
            'permissions' => ['admin.access', 'curriculum.manage', 'programs.manage'],
            csrf_token() => csrf_hash(),
        ])->assertRedirect();

        $this->assertEqualsCanonicalizing(
            ['admin.access', 'curriculum.manage', 'programs.manage'],
            $this->fresh(3301)->getPermissions()
        );
        $this->seeInDatabase('audit_logs', ['action' => 'user.access_changed', 'entity_id' => '3301']);

        // Capped actor: cannot add a permission they don't hold, and cannot
        // strip one they can't manage.
        $actor = $this->makeUser(3302, 'admin', 'admin.access', 'users.manage-admins', 'programs.manage');
        $this->actingAs($actor);
        $this->withSession()->post('/admin/users/3301/access/update', [
            'as' => 'admin',
            'permissions' => ['admin.access', 'programs.manage', 'branding.manage'],
            csrf_token() => csrf_hash(),
        ])->assertRedirect();

        $fresh = $this->fresh(3301);
        $this->assertTrue($fresh->can('programs.manage'));
        $this->assertFalse($fresh->can('branding.manage'));
        // curriculum.manage is outside the actor's grantable set — untouched.
        $this->assertTrue($fresh->can('curriculum.manage'));
    }

    public function testStoreAdminRequiresManageAdminsAndAppliesCappedPreset(): void
    {
        // users.create without users.manage-admins: cannot create an admin.
        $limited = $this->makeUser(3400, 'admin', 'admin.access', 'users.create', 'users.edit');
        $this->actingAs($limited);
        $this->withSession()->post('/admin/users/store', [
            'username' => 'Blocked Admin', 'email' => 'blocked@example.com', 'role' => 'admin',
            'admin_preset' => 'full-administrator', csrf_token() => csrf_hash(),
        ])->assertStatus(403);
        $this->dontSeeInDatabase('users', ['username' => 'Blocked Admin']);

        // The same account may still create a non-admin account.
        $this->actingAs($limited);
        $this->withSession()->post('/admin/users/store', [
            'username' => 'Plain Faculty', 'email' => 'faculty@example.com', 'role' => 'faculty',
            csrf_token() => csrf_hash(),
        ])->assertRedirect();
        $this->seeInDatabase('users', ['username' => 'Plain Faculty']);

        // With users.manage-admins: created admin gets the preset, capped.
        $manager = $this->makeUser(3401, 'admin', 'admin.access', 'users.create', 'users.edit', 'users.manage-admins');
        $this->actingAs($manager);
        $this->withSession()->post('/admin/users/store', [
            'username' => 'Capped Admin', 'email' => 'capped@example.com', 'role' => 'admin',
            'admin_preset' => 'full-administrator', csrf_token() => csrf_hash(),
        ])->assertRedirect();

        $created = db_connect()->table('users')->where('username', 'Capped Admin')->get()->getRowArray();
        $this->assertNotNull($created);
        $createdUser = $this->fresh((int) $created['id']);
        $this->assertSame(['admin'], $createdUser->getGroups());
        $this->assertEqualsCanonicalizing(
            ['admin.access', 'users.create', 'users.edit', 'users.manage-admins'],
            $createdUser->getPermissions()
        );
        $this->seeInDatabase('audit_logs', ['action' => 'user.access_changed', 'entity_id' => (string) $created['id']]);

        // Unknown preset: rejected up front, no account created.
        $super = $this->makeUser(3402, 'superadmin');
        $this->actingAs($super);
        $this->withSession()->post('/admin/users/store', [
            'username' => 'Bad Preset Admin', 'email' => 'badpreset@example.com', 'role' => 'admin',
            'admin_preset' => 'no-such-preset', csrf_token() => csrf_hash(),
        ])->assertRedirect();
        $this->dontSeeInDatabase('users', ['username' => 'Bad Preset Admin']);
    }

    public function testUpdatePromotionToAdminAppliesPresetAndIsGuarded(): void
    {
        $this->makeUser(3501, 'registrar');
        $this->makeUser(3502, 'registrar');
        $this->makeUser(3503, 'admin', 'admin.access');

        // Editor without users.manage-admins.
        $editor = $this->makeUser(3504, 'admin', 'admin.access', 'users.edit');

        // Editing a non-admin account with a non-admin role still works.
        $this->actingAs($editor);
        $this->withSession()->post('/admin/users/update/3501', [
            'username' => 'Reg One', 'email' => 'reg1@example.com', 'role' => 'registrar', csrf_token() => csrf_hash(),
        ])->assertRedirect();
        $this->seeInDatabase('users', ['id' => 3501, 'username' => 'Reg One']);

        // Promotion into admin — and editing an admin target — need manage-admins.
        $this->actingAs($editor);
        $this->withSession()->post('/admin/users/update/3502', [
            'username' => 'Reg Two', 'email' => 'reg2@example.com', 'role' => 'admin',
            'admin_preset' => 'full-administrator', csrf_token() => csrf_hash(),
        ])->assertStatus(403);
        $this->seeInDatabase('auth_groups_users', ['user_id' => 3502, 'group' => 'registrar']);

        $this->actingAs($editor);
        $this->withSession()->post('/admin/users/update/3503', [
            'username' => 'testuser3503', 'email' => 'admin3@example.com', 'role' => 'admin', csrf_token() => csrf_hash(),
        ])->assertStatus(403);

        // Promoter with manage-admins: promotion lands the capped preset.
        $promoter = $this->makeUser(3505, 'admin', 'admin.access', 'users.edit', 'users.manage-admins', 'curriculum.manage');
        $this->actingAs($promoter);
        $this->withSession()->post('/admin/users/update/3502', [
            'username' => 'Reg Two', 'email' => 'reg2@example.com', 'role' => 'admin',
            'admin_preset' => 'academic-structure-admin', csrf_token() => csrf_hash(),
        ])->assertRedirect();

        $promoted = $this->fresh(3502);
        $this->assertSame(['admin'], $promoted->getGroups());
        $this->assertEqualsCanonicalizing(['admin.access', 'curriculum.manage'], $promoted->getPermissions());
        $this->seeInDatabase('audit_logs', ['action' => 'user.role_changed', 'entity_id' => '3502']);
        $this->seeInDatabase('audit_logs', ['action' => 'user.access_changed', 'entity_id' => '3502']);
    }

    public function testRolloutCommandAppliesDefaultPresetsToEachRole(): void
    {
        $this->makeUser(3600, 'admin'); // bare admin — nothing synced yet
        $this->makeUser(3601, 'admin', 'admin.access', 'branding.manage');
        $this->makeUser(3602, 'superadmin');
        $this->makeUser(3603, 'registrar');
        $this->makeUser(3604, 'faculty');
        $this->makeUser(3605, 'dean');
        $this->makeUser(3606, 'chairperson');
        $this->makeUser(3607, 'finance');
        $this->makeUser(3608, 'student');

        // Dry-run (the default) writes nothing.
        command('auth:apply-role-presets');
        $this->assertSame([], $this->fresh(3600)->getPermissions() ?? []);
        $this->assertSame([], $this->fresh(3603)->getPermissions() ?? []);

        // --commit syncs each role's default preset onto its accounts.
        command('auth:apply-role-presets --commit');

        $this->assertEqualsCanonicalizing($this->preset('full-administrator'), $this->fresh(3600)->getPermissions());
        $this->assertEqualsCanonicalizing($this->preset('full-administrator'), $this->fresh(3601)->getPermissions());
        $this->assertEqualsCanonicalizing($this->preset('full-registrar', 'registrar'), $this->fresh(3603)->getPermissions());
        $this->assertEqualsCanonicalizing($this->preset('full-faculty', 'faculty'), $this->fresh(3604)->getPermissions());
        $this->assertEqualsCanonicalizing($this->preset('full-dean', 'dean'), $this->fresh(3605)->getPermissions());
        $this->assertEqualsCanonicalizing($this->preset('full-chairperson', 'chairperson'), $this->fresh(3606)->getPermissions());
        $this->assertEqualsCanonicalizing($this->preset('full-finance', 'finance'), $this->fresh(3607)->getPermissions());

        // Non-manageable groups are untouched: the student still has no
        // per-user permissions, superadmin still rides the matrix wildcards.
        $this->assertSame([], $this->fresh(3608)->getPermissions() ?? []);
        $this->assertTrue($this->fresh(3602)->can('curriculum.manage'));
    }

    public function testSuperadminTargetsCannotBeManagedByAdminGroupActors(): void
    {
        $super = $this->makeUser(3700, 'superadmin');
        $this->makeUser(3701, 'superadmin');

        // Full Administrator capabilities — but not a superadmin actor.
        $actor = $this->makeUser(3702, 'admin', 'admin.access', 'users.edit', 'users.manage-admins');

        // Demotion via update() is blocked…
        $this->actingAs($actor);
        $this->withSession()->post('/admin/users/update/3701', [
            'username' => 'testuser3701', 'email' => 'super2@example.com', 'role' => 'admin', csrf_token() => csrf_hash(),
        ])->assertStatus(403);
        $this->seeInDatabase('auth_groups_users', ['user_id' => 3701, 'group' => 'superadmin']);

        // …as are the other takeover doors: password reset and (de)activation.
        $this->actingAs($actor);
        $this->withSession()->post('/admin/users/reset-password/3701', [
            'password' => 'newpassword123', csrf_token() => csrf_hash(),
        ])->assertStatus(403);

        $this->actingAs($actor);
        $this->withSession()->post('/admin/users/deactivate/3701', [csrf_token() => csrf_hash()])->assertStatus(403);

        $this->actingAs($actor);
        $this->withSession()->post('/admin/users/activate/3701', [csrf_token() => csrf_hash()])->assertStatus(403);
        $this->seeInDatabase('users', ['id' => 3701, 'active' => 1]);

        // A superadmin actor is not blocked by this guard.
        $this->actingAs($super);
        $this->withSession()->post('/admin/users/update/3701', [
            'username' => 'testuser3701', 'email' => 'super2@example.com', 'role' => 'admin', csrf_token() => csrf_hash(),
        ])->assertRedirect();
    }

    /**
     * Applies the role's default preset to a fresh staff target, then
     * verifies the checkbox grid can remove one permission and add it back.
     */
    private function assertStaffPermissionToggle(string $group, string $slug, int $actorId, int $targetId, string $revoked): void
    {
        $super = $this->makeUser($actorId, 'superadmin');
        $list  = $this->preset($slug, $group);
        $this->makeUser($targetId, $group, ...$list);

        // The panel renders for a staff target (its role catalog, not admin's).
        $this->actingAs($super);
        $this->get('/admin/users/' . $targetId . '/access')->assertStatus(200);

        $remaining = array_values(array_diff($list, [$revoked]));
        $this->assertNotSame([], $remaining);

        // Remove one permission via the checkbox grid.
        $this->actingAs($super);
        $this->withSession()->post('/admin/users/' . $targetId . '/access/update', [
            'as' => $group, 'permissions' => $remaining, csrf_token() => csrf_hash(),
        ])->assertRedirect();

        $fresh = $this->fresh($targetId);
        $this->assertFalse($fresh->can($revoked), "{$group}: {$revoked} should be removable");
        $this->assertTrue($fresh->can($remaining[0]), "{$group}: other permissions should remain");

        // Add it back.
        $this->actingAs($super);
        $this->withSession()->post('/admin/users/' . $targetId . '/access/update', [
            'as' => $group, 'permissions' => $list, csrf_token() => csrf_hash(),
        ])->assertRedirect();

        $this->assertTrue($this->fresh($targetId)->can($revoked), "{$group}: {$revoked} should be re-grantable");
    }

    public function testRegistrarPermissionCanBeRemovedAndAddedIndividually(): void
    {
        $this->assertStaffPermissionToggle('registrar', 'full-registrar', 3800, 3801, 'documents.issue');
    }

    public function testFacultyPermissionCanBeRemovedAndAddedIndividually(): void
    {
        $this->assertStaffPermissionToggle('faculty', 'full-faculty', 3900, 3901, 'grades.manage');
    }

    public function testDeanPermissionCanBeRemovedAndAddedIndividually(): void
    {
        $this->assertStaffPermissionToggle('dean', 'full-dean', 4000, 4001, 'college.manage');
    }

    public function testChairpersonPermissionCanBeRemovedAndAddedIndividually(): void
    {
        $this->assertStaffPermissionToggle('chairperson', 'full-chairperson', 4100, 4101, 'grades.view');
    }

    public function testFinancePermissionCanBeRemovedAndAddedIndividually(): void
    {
        $this->assertStaffPermissionToggle('finance', 'full-finance', 4200, 4201, 'finance.cashier');
    }

    public function testAdminManagingStaffDoesNotNeedToHoldThePermissions(): void
    {
        // Actor holds users.edit (enough to open a staff target's panel)
        // but none of the faculty catalog itself.
        $actor = $this->makeUser(4300, 'admin', 'admin.access', 'users.edit');
        $this->makeUser(4301, 'faculty', 'grades.view');

        // Panel renders for the staff target, uncapped.
        $this->actingAs($actor);
        $this->get('/admin/users/4301/access')->assertStatus(200);

        // Grant grades.manage — a permission the actor does NOT hold.
        $this->actingAs($actor);
        $this->withSession()->post('/admin/users/4301/access/update', [
            'as' => 'faculty', 'permissions' => ['grades.view', 'grades.manage'], csrf_token() => csrf_hash(),
        ])->assertRedirect();
        $this->assertTrue($this->fresh(4301)->can('grades.manage'));

        // Applying the role's preset is uncapped too.
        $this->actingAs($actor);
        $this->withSession()->post('/admin/users/4301/access/apply-preset', [
            'as' => 'faculty', 'preset' => 'full-faculty', csrf_token() => csrf_hash(),
        ])->assertRedirect();
        $this->assertEqualsCanonicalizing($this->preset('full-faculty', 'faculty'), $this->fresh(4301)->getPermissions());

        // …and a permission can be revoked back off.
        $this->actingAs($actor);
        $this->withSession()->post('/admin/users/4301/access/update', [
            'as' => 'faculty', 'permissions' => ['grades.view'], csrf_token() => csrf_hash(),
        ])->assertRedirect();
        $this->assertEqualsCanonicalizing(['grades.view'], $this->fresh(4301)->getPermissions());

        // The staff-target path never opens an admin or superadmin target.
        $this->makeUser(4302, 'admin', 'admin.access');
        $this->makeUser(4303, 'superadmin');
        $this->actingAs($actor);
        $this->get('/admin/users/4302/access')->assertStatus(403);
        $this->get('/admin/users/4303/access')->assertStatus(403);
    }

    public function testAdminManagingAdminIsStillCappedToActorsPermissions(): void
    {
        // Actor can manage admins and holds programs.manage — but NOT
        // branding.manage.
        $actor = $this->makeUser(4310, 'admin', 'admin.access', 'users.edit', 'users.manage-admins', 'programs.manage');
        $this->makeUser(4311, 'admin', 'admin.access');

        // Checkbox save: branding.manage is filtered out; programs.manage
        // (held by the actor) is granted.
        $this->actingAs($actor);
        $this->withSession()->post('/admin/users/4311/access/update', [
            'as' => 'admin', 'permissions' => ['admin.access', 'programs.manage', 'branding.manage'], csrf_token() => csrf_hash(),
        ])->assertRedirect();

        $fresh = $this->fresh(4311);
        $this->assertTrue($fresh->can('programs.manage'));
        $this->assertFalse($fresh->can('branding.manage'));

        // Preset apply stays capped too: full-administrator lands only the
        // permissions the actor itself holds.
        $this->actingAs($actor);
        $this->withSession()->post('/admin/users/4311/access/apply-preset', [
            'as' => 'admin', 'preset' => 'full-administrator', csrf_token() => csrf_hash(),
        ])->assertRedirect();

        $this->assertEqualsCanonicalizing(
            ['admin.access', 'users.edit', 'users.manage-admins', 'programs.manage'],
            $this->fresh(4311)->getPermissions()
        );
    }

    public function testDualGroupAccountIsManagedPerSelectedAsGroup(): void
    {
        $super = $this->makeUser(4400, 'superadmin');

        // Mirror a real dual-role account (dean + faculty).
        $this->makeUser(4401, 'dean', ...$this->preset('full-dean', 'dean'));
        db_connect()->table('auth_groups_users')->insert(['user_id' => 4401, 'group' => 'faculty', 'created_at' => date('Y-m-d H:i:s')]);

        // Both held slices render (plus the default slice); a forged `as`
        // naming a group the target doesn't hold is refused.
        $this->actingAs($super);
        $this->get('/admin/users/4401/access')->assertStatus(200);
        $this->actingAs($super);
        $this->get('/admin/users/4401/access?as=dean')->assertStatus(200);
        $this->actingAs($super);
        $this->get('/admin/users/4401/access?as=faculty')->assertStatus(200);
        $this->actingAs($super);
        $this->get('/admin/users/4401/access?as=registrar')->assertStatus(403);

        // Faculty slice edits only the faculty catalog…
        $this->actingAs($super);
        $this->withSession()->post('/admin/users/4401/access/update', [
            'as' => 'faculty', 'permissions' => ['grades.manage'], csrf_token() => csrf_hash(),
        ])->assertRedirect();

        $fresh = $this->fresh(4401);
        $this->assertFalse($fresh->can('grades.view')); // removed via faculty slice
        $this->assertTrue($fresh->can('grades.manage'));
        $this->assertTrue($fresh->can('college.manage')); // dean-only — untouched

        // …and the dean slice edits only the dean catalog.
        $this->actingAs($super);
        $this->withSession()->post('/admin/users/4401/access/update', [
            'as' => 'dean', 'permissions' => ['grades.manage', 'grades.view'], csrf_token() => csrf_hash(),
        ])->assertRedirect();

        $fresh = $this->fresh(4401);
        $this->assertTrue($fresh->can('grades.view'));      // re-added via dean slice
        $this->assertFalse($fresh->can('college.manage'));  // removed via dean slice
        $this->assertTrue($fresh->can('grades.manage'));

        // Forged `as` on POST is refused and changes nothing; a POST with
        // no `as` at all is refused too — never inferred.
        $this->actingAs($super);
        $this->withSession()->post('/admin/users/4401/access/update', [
            'as' => 'registrar', 'permissions' => [], csrf_token() => csrf_hash(),
        ])->assertStatus(403);

        $this->actingAs($super);
        $this->withSession()->post('/admin/users/4401/access/update', [
            'permissions' => [], csrf_token() => csrf_hash(),
        ])->assertStatus(403);

        $this->actingAs($super);
        $this->withSession()->post('/admin/users/4401/access/apply-preset', [
            'as' => 'registrar', 'preset' => 'full-registrar', csrf_token() => csrf_hash(),
        ])->assertStatus(403);

        $this->assertTrue($this->fresh(4401)->can('grades.view')); // unchanged by refused posts

        // Applying the faculty preset through the faculty slice works.
        $this->actingAs($super);
        $this->withSession()->post('/admin/users/4401/access/apply-preset', [
            'as' => 'faculty', 'preset' => 'full-faculty', csrf_token() => csrf_hash(),
        ])->assertRedirect();
        $this->assertEqualsCanonicalizing($this->preset('full-faculty', 'faculty'), $this->fresh(4401)->getPermissions());

        // On a dual admin+staff account the per-slice gate still applies: a
        // users.edit-only actor can manage the staff slice but not the
        // admin slice.
        $this->makeUser(4403, 'admin', 'admin.access');
        db_connect()->table('auth_groups_users')->insert(['user_id' => 4403, 'group' => 'faculty', 'created_at' => date('Y-m-d H:i:s')]);
        $editor = $this->makeUser(4404, 'admin', 'admin.access', 'users.edit');

        $this->actingAs($editor);
        $this->get('/admin/users/4403/access?as=faculty')->assertStatus(200);
        $this->actingAs($editor);
        $this->get('/admin/users/4403/access?as=admin')->assertStatus(403);

        // An account holding superadmin alongside a manageable group is
        // still refused outright.
        $this->makeUser(4402, 'admin', 'admin.access');
        db_connect()->table('auth_groups_users')->insert(['user_id' => 4402, 'group' => 'superadmin', 'created_at' => date('Y-m-d H:i:s')]);
        $this->actingAs($super);
        $this->get('/admin/users/4402/access')->assertStatus(403);
    }
}
