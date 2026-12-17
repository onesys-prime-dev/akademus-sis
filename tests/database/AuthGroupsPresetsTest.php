<?php

use CodeIgniter\Test\CIUnitTestCase;
use CodeIgniter\Test\DatabaseTestTrait;

/**
 * Pins the admin matrix trim and the new permission presets: a bare
 * admin-group account (no permissions ever synced) must get only the
 * baseline `admin.access`, presets must grant exactly what they list, and
 * `superadmin` must stay unaffected by the trim.
 *
 * @internal
 */
final class AuthGroupsPresetsTest extends CIUnitTestCase
{
    use DatabaseTestTrait;

    protected $refresh   = true;
    protected $namespace = ['CodeIgniter\Shield', 'CodeIgniter\Settings', 'App'];

    private function userIn(string $group, int $id)
    {
        $db = db_connect();
        $db->table('users')->insert(['id' => $id, 'username' => "acl{$id}", 'active' => 1]);
        $db->table('auth_groups_users')->insert(['user_id' => $id, 'group' => $group, 'created_at' => date('Y-m-d H:i:s')]);

        return auth()->getProvider()->findById($id);
    }

    public function testBareAdminHasOnlyBaselineAccess(): void
    {
        $admin = $this->userIn('admin', 2001);

        $this->assertTrue($admin->can('admin.access'));
        $this->assertFalse($admin->can('users.create'));
        $this->assertFalse($admin->can('students.view'));
        $this->assertFalse($admin->can('curriculum.manage'));
    }

    public function testFullAdministratorPresetGrantsEveryListedPermission(): void
    {
        $admin  = $this->userIn('admin', 2002);
        $preset = (new Config\AuthGroups())->presets['admin']['full-administrator']['permissions'];

        $admin->syncPermissions(...$preset);

        foreach ($preset as $permission) {
            $this->assertTrue($admin->can($permission), "expected can({$permission})");
        }
    }

    public function testAcademicStructureAdminPresetExcludesUserManagement(): void
    {
        $admin  = $this->userIn('admin', 2003);
        $preset = (new Config\AuthGroups())->presets['admin']['academic-structure-admin']['permissions'];

        $admin->syncPermissions(...$preset);

        $this->assertTrue($admin->can('curriculum.manage'));
        $this->assertFalse($admin->can('users.create'));
        $this->assertFalse($admin->can('users.manage-admins'));
    }

    public function testSuperadminIsUnaffectedByTheAdminMatrixTrim(): void
    {
        $super = $this->userIn('superadmin', 2004);

        $this->assertTrue($super->can('students.view'));
        $this->assertTrue($super->can('curriculum.manage'));
        $this->assertTrue($super->can('users.manage-admins'));
    }

    public function testStaffRoleMatricesAreTrimmedAndDefaultPresetsMatchTheirOldGrants(): void
    {
        $config  = new Config\AuthGroups();
        $roles   = [
            'registrar'   => 'full-registrar',
            'faculty'     => 'full-faculty',
            'dean'        => 'full-dean',
            'chairperson' => 'full-chairperson',
            'finance'     => 'full-finance',
        ];

        $id = 2005;

        foreach ($roles as $group => $slug) {
            $this->assertSame([], $config->matrix[$group], "matrix for {$group} must be trimmed to empty");

            $user = $this->userIn($group, $id++);
            $list = $config->presets[$group][$slug]['permissions'];

            foreach ($list as $permission) {
                $this->assertFalse($user->can($permission), "bare {$group} must not get {$permission} from the matrix");
            }

            $user->syncPermissions(...$list);

            foreach ($list as $permission) {
                $this->assertTrue($user->can($permission), "expected {$group} can({$permission})");
            }
        }
    }
}
