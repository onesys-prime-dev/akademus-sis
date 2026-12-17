<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Rollout for the admin access-panel change: every existing admin-group
 * account gets the "Full Administrator" preset synced as per-user
 * permissions, so trimming AuthGroups::$matrix['admin'] down to
 * admin.access takes nothing away from accounts that exist today.
 *
 * Run once, by hand, when deploying (before or immediately after the
 * matrix trim goes live). Dry-run by default — pass --commit to write.
 */
class ApplyAdminAccessPreset extends BaseCommand
{
    protected $group       = 'Auth';
    protected $name        = 'auth:apply-admin-preset';
    protected $description = 'Applies the Full Administrator preset to every existing admin-group account (dry-run unless --commit).';
    protected $usage       = 'auth:apply-admin-preset [--commit]';
    protected $options     = ['--commit' => 'Actually sync the permissions. Without it nothing is changed.'];

    public function run(array $params)
    {
        // CLI::getOption() reads CLI's own parsed-argv state (spark); when
        // invoked in-process via command() the parsed flag only shows up in
        // $params — accept either (same convention as the other --commit
        // commands).
        $commit   = CLI::getOption('commit') !== null || array_key_exists('commit', $params);
        $preset   = config('AuthGroups')->presets['admin']['full-administrator']['permissions'] ?? [];
        $provider = auth()->getProvider();

        $userIds = array_map('intval', array_column(
            db_connect()->table('auth_groups_users')
                ->select('user_id')
                ->where('group', 'admin')
                ->get()
                ->getResultArray(),
            'user_id'
        ));

        CLI::write(($commit ? 'COMMIT' : 'DRY RUN') . ' — applying "Full Administrator" to ' . count($userIds) . ' admin-group account(s).', 'yellow');

        $done = 0;

        foreach ($userIds as $id) {
            $user = $provider->findById($id);

            if ($user === null) {
                CLI::error("  user #{$id} not found — skipped.");

                continue;
            }

            $before  = $user->getPermissions() ?? [];
            $missing = array_diff($preset, $before);

            CLI::write("  {$user->username} (#{$id}) — holds " . count($before) . ', would gain ' . count($missing));

            if (! $commit) {
                continue;
            }

            $user->syncPermissions(...$preset);
            $done++;
        }

        CLI::write(
            $commit
                ? "\nSynced {$done} admin account(s)."
                : "\nDry run only — re-run with --commit to apply.",
            'yellow'
        );

        return EXIT_SUCCESS;
    }
}
