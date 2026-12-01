<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class BootstrapTagoreOwner extends Command
{
    protected $signature = 'tagore:owner:bootstrap';

    protected $description = 'Create the one group-wide Tagore Owner account from one-time environment credentials.';

    public function handle(): int
    {
        $ownerAssignments = DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->join('users as u', 'u.id', '=', 'ur.user_id')
            ->where('r.code', 'OWNER')
            ->where('ur.status', 'active')
            ->get(['ur.user_id', 'ur.institution_id', 'u.email', 'u.status', 'u.deleted_at']);

        $ownerUserIds = $ownerAssignments->pluck('user_id')->unique()->values();
        if ($ownerUserIds->count() > 1 || $ownerAssignments->count() > 1) {
            $this->error('Multiple active Owner assignments exist. Resolve them manually; the bootstrap command will not create another administrator.');
            return self::FAILURE;
        }

        if ($ownerUserIds->count() === 1) {
            $existing = $ownerAssignments->first();
            if ($existing->institution_id !== null) {
                $this->error('The existing Owner assignment is institution-scoped. Convert it to the single group-wide assignment before continuing.');
                return self::FAILURE;
            }
            if ($existing->deleted_at !== null || $existing->status !== 'active') {
                $this->error('The existing group-wide Owner account is disabled or deleted. Restore it securely; the bootstrap command will not create a second Owner.');
                return self::FAILURE;
            }
            $this->info('The single group-wide Owner account already exists. No account or password was changed.');
            return self::SUCCESS;
        }

        $email = trim((string) getenv('TAGORE_OWNER_EMAIL'));
        $name = trim((string) getenv('TAGORE_OWNER_NAME'));
        $password = (string) getenv('TAGORE_OWNER_PASSWORD');

        // Remove the secret from the process environment immediately; it is never logged.
        putenv('TAGORE_OWNER_PASSWORD');
        unset($_ENV['TAGORE_OWNER_PASSWORD'], $_SERVER['TAGORE_OWNER_PASSWORD']);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $name === '' || strlen($name) > 255) {
            $this->error('Set a valid TAGORE_OWNER_EMAIL and TAGORE_OWNER_NAME before first production bootstrap.');
            return self::FAILURE;
        }

        if (app()->environment('production') && preg_match('/\.(local|test)$/i', $email)) {
            $this->error('A production Owner email must use a real, deliverable domain.');
            return self::FAILURE;
        }

        $strongPassword = strlen($password) >= 16
            && preg_match('/[A-Z]/', $password)
            && preg_match('/[a-z]/', $password)
            && preg_match('/[0-9]/', $password)
            && preg_match('/[^A-Za-z0-9]/', $password);
        if (!$strongPassword) {
            $this->error('TAGORE_OWNER_PASSWORD must be at least 16 characters and include uppercase, lowercase, numeric and special characters.');
            return self::FAILURE;
        }

        if (DB::table('users')->where('email', $email)->exists()) {
            $this->error('The configured Owner email already belongs to a user. Use a dedicated Owner account; no existing user was promoted.');
            return self::FAILURE;
        }

        $schoolId = DB::table('tagore_institutions as i')
            ->join('schools as s', 's.id', '=', 'i.school_id')
            ->where('i.status', 'active')
            ->whereNull('i.deleted_at')
            ->whereNull('s.deleted_at')
            ->orderBy('i.id')
            ->value('i.school_id');

        if (!$schoolId || !DB::table('usergroups')->where('id', 3)->exists()) {
            $this->error('A seeded Tagore institution and legacy SchoolAdmin user group are required before Owner bootstrap.');
            return self::FAILURE;
        }

        $roleId = DB::table('tagore_roles')->where('code', 'OWNER')->value('id');
        if (!$roleId) {
            $this->error('The Tagore OWNER role is missing. Run the safe Tagore prototype role seeder first.');
            return self::FAILURE;
        }

        $now = now();
        $userId = DB::transaction(function () use ($schoolId, $name, $email, $password, $roleId, $now): int {
            $userId = DB::table('users')->insertGetId([
                'school_id' => $schoolId,
                'usergroup_id' => 3,
                'name' => $name,
                'email' => $email,
                'password' => Hash::make($password),
                'status' => 'active',
                'is_activated' => true,
                'email_verified' => true,
                'email_verified_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('tagore_user_roles')->insert([
                'user_id' => $userId,
                'role_id' => $roleId,
                'institution_id' => null,
                'status' => 'active',
                'start_date' => $now->toDateString(),
                'end_date' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            return (int) $userId;
        });

        Log::notice('Tagore group-wide Owner account bootstrapped.', [
            'user_id' => $userId,
            'email' => $email,
        ]);

        $this->info('Created the single group-wide Owner account for '.$email.'. The temporary bootstrap password was not displayed or logged.');
        return self::SUCCESS;
    }
}
