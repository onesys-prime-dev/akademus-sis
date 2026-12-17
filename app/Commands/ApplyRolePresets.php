<?php

namespace App\Commands;

use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;

/**
 * Rollout for the staff access-panel change: every existing account in a
 * manageable role gets that role's default preset synced as per-user
 * permissions, so trimming the group matrices to empty baselines takes
 * nothing away from accounts that exist today.
 *
 * Run once, by hand, when deploying (before or immediately after the
 * matrix trim goes live). Dry-run by default — pass --commit to write.
 */
class ApplyRolePresets extends BaseCommand
{
    protected $group       = 'Auth';
    protected $name        = 'auth:apply-role-presets';
    protected $description = 'Applies each manageable role\'s default preset to every existing account in that role (dry-run unless --commit).';
    protected $usage       = 'auth:apply-role-presets [--commit]';
    protected $options     = ['--commit' => 'Actually sync the permissions. Without it nothing is changed.'];

    private const ROLE_PRESETS = [
        'admin'       => 'full-administrator',
        'registrar'   => 'full-registrar',
        'faculty'     => 'full-faculty',
        'dean'        => 'full-dean',
        'chairperson' => 'full-chairperson',
        'finance'     => 'full-finance',
    ];

    public function run(array $params)
    {
        // CLI::getOption() reads CLI's own parsed-argv state (spark); when
        // invoked in-process via command() the parsed flag only shows up in
        // $params — accept either (same convention as the other --commit
        // commands).
        $commit   = CLI::getOption('commit') !== null || array_key_exists('commit', $params);
        $config   = config('AuthGroups');
        $provider = auth()->getProvider();
        $synced   = 0;

        foreach (self::ROLE_PRESETS as $group => $presetSlug) {
            $preset = $config->presets[$group][$presetSlug] ?? null;

            if ($preset === null) {
                CLI::error("preset {$group}/{$presetSlug} is not defined — skipped.");

                continue;
            }

            $userIds = array_map('intval', array_column(
                db_connect()->table('auth_groups_users')
                    ->select('user_id')
                    ->where('group', $group)
                    ->get()
                    ->getResultArray(),
                'user_id'
            ));

            CLI::write(($commit ? 'COMMIT' : 'DRY RUN') . " — applying \"{$preset['label']}\" to " . count($userIds) . " {$group}-group account(s).", 'yellow');

            $done = 0;

            foreach ($userIds as $id) {
                $user = $provider->findById($id);

                if ($user === null) {
                    CLI::error("  user #{$id} not found — skipped.");

                    continue;
                }

                $before  = $user->getPermissions() ?? [];
                $missing = array_diff($preset['permissions'], $before);

                CLI::write("  {$user->username} (#{$id}) — holds " . count($before) . ', would gain ' . count($missing));

                if (! $commit) {
                    continue;
                }

                $user->syncPermissions(...$preset['permissions']);
                $done++;
            }

            $synced += $done;
        }

        CLI::write(
            $commit
                ? "\nSynced {$synced} account(s) across " . count(self::ROLE_PRESETS) . ' role group(s).'
                : "\nDry run only — re-run with --commit to apply.",
            'yellow'
        );

        return EXIT_SUCCESS;
    }
}
