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

    private function preset(string $slug): array
    {
        return (new Config\AuthGroups())->presets['admin'][$slug]['permissions'];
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
        $target    = $this->makeUser(3102, 'admin', 'admin.access');
        $registrar = $this->makeUser(3103, 'registrar');

        // Route filter: editing admin access requires users.manage-admins.
        $this->actingAs($this->makeUser(3104, 'admin', 'admin.access', 'users.edit'));
        $result = $this->get('/admin/users/3102/access');
        $result->assertRedirect();
        $this->assertSame($this->denialUrl(), $result->getRedirectUrl());

        $this->actingAs($super);

        // Sanity: an admin-only target renders the panel.
        $this->get('/admin/users/3102/access')->assertStatus(200);

        // Target scope: non-admin target, superadmin target, self-edit → 403.
        $this->get('/admin/users/' . $registrar->id . '/access')->assertStatus(403);
        $this->get('/admin/users/' . $super2->id . '/access')->assertStatus(403);
        $this->get('/admin/users/' . $super->id . '/access')->assertStatus(403);

        // Mutating actions enforce the same guards, not just the GET.
        $this->actingAs($super);
        $this->withSession()->post('/admin/users/' . $super->id . '/access/apply-preset', [
            'preset' => 'full-administrator', csrf_token() => csrf_hash(),
        ])->assertStatus(403);
        $this->withSession()->post('/admin/users/' . $registrar->id . '/access/update', [
            'permissions' => ['admin.access'], csrf_token() => csrf_hash(),
        ])->assertStatus(403);
    }

    public function testApplyPresetReplacesPermissionsAndCapsToActor(): void
    {
        $super = $this->makeUser(3200, 'superadmin');

        // Superadmin: preset fully applied (previous extra is replaced).
        $this->makeUser(3201, 'admin', 'admin.access', 'branding.manage');

        $this->actingAs($super);
        $result = $this->withSession()->post('/admin/users/3201/access/apply-preset', [
            'preset' => 'academic-structure-admin', csrf_token() => csrf_hash(),
        ]);
        $result->assertRedirect();

        $this->assertEqualsCanonicalizing($this->preset('academic-structure-admin'), $this->fresh(3201)->getPermissions());
        $this->seeInDatabase('audit_logs', ['action' => 'user.access_changed', 'entity_id' => '3201']);

        // Invalid slug: rejected, permissions untouched.
        $before = $this->fresh(3201)->getPermissions();
        $this->actingAs($super);
        $this->withSession()->post('/admin/users/3201/access/apply-preset', [
            'preset' => 'no-such-preset', csrf_token() => csrf_hash(),
        ])->assertRedirect();
        $this->assertEqualsCanonicalizing($before, $this->fresh(3201)->getPermissions());

        // Capped: an admin actor can only apply what they themselves hold.
        $actor = $this->makeUser(3202, 'admin', 'admin.access', 'users.manage-admins', 'programs.manage', 'users.edit');
        $this->actingAs($actor);
        $this->withSession()->post('/admin/users/3201/access/apply-preset', [
            'preset' => 'full-administrator', csrf_token() => csrf_hash(),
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

    public function testRolloutCommandAppliesFullAdministratorToAdminsOnly(): void
    {
        $this->makeUser(3600, 'admin'); // bare admin — nothing synced yet
        $this->makeUser(3601, 'admin', 'admin.access', 'branding.manage');
        $this->makeUser(3602, 'superadmin');
        $this->makeUser(3603, 'registrar');

        // Dry-run (the default) writes nothing.
        command('auth:apply-admin-preset');
        $this->assertSame([], $this->fresh(3600)->getPermissions() ?? []);

        // --commit syncs the full preset onto every admin-group account.
        command('auth:apply-admin-preset --commit');
        $preset = $this->preset('full-administrator');

        $this->assertEqualsCanonicalizing($preset, $this->fresh(3600)->getPermissions());
        $this->assertEqualsCanonicalizing($preset, $this->fresh(3601)->getPermissions());

        // Nobody outside the admin group is touched.
        $this->assertSame([], $this->fresh(3603)->getPermissions() ?? []);
        $this->assertTrue($this->fresh(3602)->can('curriculum.manage')); // superadmin via matrix, unaffected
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
}
