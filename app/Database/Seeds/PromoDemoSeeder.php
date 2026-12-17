<?php

namespace App\Database\Seeds;

use CodeIgniter\Database\Seeder;

/**
 * Resets passwords on existing dev-fixture accounts (seeded by
 * SISDevelopmentSeeder / TestUsersSeeder) to one known demo password per
 * role, and creates a generic registrar demo account, so the promo video
 * capture script can log in as every role without touching real data.
 */
class PromoDemoSeeder extends Seeder
{
    private const DEMO_PASSWORD = 'PromoDemo123!';

    public function run()
    {
        $users = auth()->getProvider();

        $resetByEmail = [
            'admin2@test.com',
            'chairperson@test.com',
            'dean1@test.com',
            'finance1@test.com',
            'devstudent.DEV-APP-00001@example.test',
        ];

        foreach ($resetByEmail as $email) {
            $user = $users->findByCredentials(['email' => $email]);

            if ($user === null) {
                echo "Skipping {$email} (not found)\n";
                continue;
            }

            $user->fill(['password' => self::DEMO_PASSWORD]);
            $users->save($user);
            echo "Password reset for {$email}\n";
        }

        $this->ensureAccount($users, 'registrar1', 'registrar1@test.com', 'registrar');
        $this->ensureAccount($users, 'facultypromo1', 'facultypromo1@test.com', 'faculty');
    }

    private function ensureAccount($users, string $username, string $email, string $group): void
    {
        $user = $users->findByCredentials(['email' => $email]);

        if ($user === null) {
            $users->save(['username' => $username, 'active' => 1]);
            $user = $users->findById($users->getInsertID());
            $user->createEmailIdentity([
                'email'    => $email,
                'password' => self::DEMO_PASSWORD,
            ]);
            $user->addGroup($group);
            echo "Created {$email} ({$group})\n";

            return;
        }

        $user->fill(['password' => self::DEMO_PASSWORD]);
        $users->save($user);
        echo "Password reset for {$email}\n";
    }
}
