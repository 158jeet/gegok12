<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class TagoreDemoAccountsSeeder extends Seeder
{
    public function run(): void
    {
        // Demo identities must never be created or modified on a production installation.
        if (app()->environment('production')) {
            $this->command?->warn('Skipping Tagore demo accounts in production.');
            return;
        }

        $now = now();

        // Give administrator acceptance a separate, unlinked synthetic school to attach.
        // This fixture is created only in non-production environments and is idempotent.
        if (app()->environment('testing') && !DB::table('schools')->where('slug', 'tagore-acceptance-unlinked-school')->exists()) {
            DB::table('schools')->insert([
                'name' => 'Tagore Acceptance Unlinked School',
                'email' => 'acceptance-unlinked-school@tagore-demo.local',
                'phone' => '9000000001',
                'status' => 1,
                'slug' => 'tagore-acceptance-unlinked-school',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $existingOwner = DB::table('users')
            ->where('email', 'owner@tagore-demo.local')
            ->orderBy('id')
            ->first(['id', 'school_id', 'deleted_at']);
        $schoolQuery = DB::table('schools')->whereNull('deleted_at');
        if ($existingOwner && $existingOwner->school_id) {
            $schoolQuery->where('id', $existingOwner->school_id);
        }
        $school = $schoolQuery->orderBy('id')->first(['id', 'name']);
        if (!$school) {
            $this->command?->warn('Tagore demo accounts skipped: no active school fixture exists.');
            return;
        }

        $groupId = DB::table('tagore_groups')->where('code', 'TAGORE')->value('id');
        $institutionId = DB::table('tagore_institutions')->where('school_id', $school->id)->value('id');
        if (!$institutionId && $groupId) {
            // Keep the demo seeder self-healing if a prior prototype seed omitted
            // this institution. This path is unreachable in production (guarded above).
            $institutionId = DB::table('tagore_institutions')->insertGetId([
                'tagore_group_id' => $groupId,
                'school_id' => $school->id,
                'code' => 'TAGORE-' . $school->id,
                'display_name' => $school->name,
                'type' => 'school',
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
        if (!$institutionId) {
            throw new \RuntimeException('Tagore demo accounts require an active Tagore institution fixture.');
        }

        $roleIds = DB::table('tagore_roles')->pluck('id','code')->all();
        $accounts = [
            ['owner@tagore-demo.local','Tagore Demo Owner',3,'OWNER'],
            ['principal@tagore-demo.local','Tagore Demo Principal',4,'PRINCIPAL'],
            ['branch-admin@tagore-demo.local','Tagore Demo Branch Admin',13,'BRANCH_ADMIN'],
            ['coordinator@tagore-demo.local','Tagore Demo Coordinator',13,'COORDINATOR'],
            ['teacher@tagore-demo.local','Tagore Demo Teacher',5,'TEACHER'],
            ['accounts@tagore-demo.local','Tagore Demo Accounts',11,'ACCOUNTS'],
            ['cashier@tagore-demo.local','Tagore Demo Cashier',13,'CASHIER'],
            ['fees@tagore-demo.local','Tagore Demo Fee Editor',13,'FEE_EDITOR'],
            ['parent@tagore-demo.local','Tagore Demo Parent',7,'PARENT'],
            ['student@tagore-demo.local','Tagore Demo Student',6,'STUDENT'],
        ];

        $ids = [];
        foreach ($accounts as [$email,$name,$group,$role]) {
            // Preserve existing accounts and credentials; only create missing local demo fixtures.
            $existing = DB::table('users')->where('email', $email)->orderBy('id')->first(['id', 'deleted_at']);
            if ($existing) {
                $id = $existing->id;
                if (app()->environment('testing')) {
                    DB::table('users')->where('id', $id)->update([
                        'school_id' => $school->id,
                        'usergroup_id' => $group,
                        'status' => 'active',
                        'deleted_at' => null,
                        'updated_at' => $now,
                    ]);
                }
            } else {
                $id = DB::table('users')->insertGetId([
                    'name' => $name,
                    'email' => $email,
                    'password' => Hash::make('Tagore@2026!'),
                    'school_id' => $school->id,
                    'usergroup_id' => $group,
                    'status' => 'active',
                    'email_verified' => true,
                    'email_verified_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
            $ids[$role] = $id;
            $roleId = $roleIds[$role] ?? null;
            if ($roleId) {
                // OWNER is the single group-wide administrator, never an institution-scoped account.
                $roleInstitutionId = $role === 'OWNER' ? null : $institutionId;
                if ($role === 'OWNER') {
                    if (app()->environment('testing')) {
                        DB::table('tagore_user_roles')
                            ->where('role_id', $roleId)
                            ->where('user_id', '!=', $id)
                            ->update(['status' => 'inactive', 'updated_at' => $now]);
                    }
                    // The demo Owner is a single group-wide identity. Retire any
                    // legacy institution-scoped Owner rows before establishing the
                    // nullable institution assignment explicitly (SQLite treats
                    // nullable composite keys differently from ordinary keys).
                    DB::table('tagore_user_roles')
                        ->where('user_id', $id)
                        ->where('role_id', $roleId)
                        ->whereNotNull('institution_id')
                        ->update(['status' => 'inactive', 'updated_at' => $now]);

                    $globalOwner = DB::table('tagore_user_roles')
                        ->where('user_id', $id)
                        ->where('role_id', $roleId)
                        ->whereNull('institution_id')
                        ->first(['id']);
                    if ($globalOwner) {
                        DB::table('tagore_user_roles')->where('id', $globalOwner->id)
                            ->update(['status' => 'active', 'updated_at' => $now]);
                    } else {
                        DB::table('tagore_user_roles')->insert([
                            'user_id' => $id,
                            'role_id' => $roleId,
                            'institution_id' => null,
                            'status' => 'active',
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }
                } else {
                    DB::table('tagore_user_roles')->updateOrInsert(
                        ['user_id' => $id, 'role_id' => $roleId, 'institution_id' => $roleInstitutionId],
                        ['status' => 'active', 'updated_at' => $now, 'created_at' => $now]
                    );
                }
            }
        }

        if (isset($ids['PARENT'], $ids['STUDENT'])) {
            DB::table('tagore_parent_students')->updateOrInsert(
                ['parent_user_id' => $ids['PARENT'], 'student_id' => $ids['STUDENT']],
                ['relationship' => 'Guardian', 'is_primary' => true, 'is_guardian' => true, 'status' => 'active', 'updated_at' => $now, 'created_at' => $now]
            );
        }

        // The synthetic demo student must have a verified grade/institution record so
        // student-facing Olympiad eligibility tests exercise the real class filter.
        // Reassert the single Owner invariant after every other demo fixture has
        // been prepared. This catches accidental role deactivation by a later
        // fixture step and fails loudly instead of leaving all Owner routes at 403.
        $ownerUser = DB::table('users')
            ->where('email', 'owner@tagore-demo.local')
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->first(['id']);
        $ownerRoleId = DB::table('tagore_roles')->where('code', 'OWNER')->value('id');
        if (!$ownerUser || !$ownerRoleId) {
            throw new \RuntimeException('The Tagore demo Owner user or OWNER role is missing.');
        }

        DB::table('tagore_user_roles')
            ->where('role_id', $ownerRoleId)
            ->where('user_id', '!=', $ownerUser->id)
            ->update(['status' => 'inactive', 'updated_at' => $now]);
        DB::table('tagore_user_roles')
            ->where('user_id', $ownerUser->id)
            ->where('role_id', $ownerRoleId)
            ->whereNotNull('institution_id')
            ->update(['status' => 'inactive', 'updated_at' => $now]);

        $globalOwner = DB::table('tagore_user_roles')
            ->where('user_id', $ownerUser->id)
            ->where('role_id', $ownerRoleId)
            ->whereNull('institution_id')
            ->first(['id']);
        if ($globalOwner) {
            DB::table('tagore_user_roles')->where('id', $globalOwner->id)
                ->update(['status' => 'active', 'updated_at' => $now]);
        } else {
            DB::table('tagore_user_roles')->insert([
                'user_id' => $ownerUser->id,
                'role_id' => $ownerRoleId,
                'institution_id' => null,
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $ownerIsActive = DB::table('tagore_user_roles')
            ->where('user_id', $ownerUser->id)
            ->where('role_id', $ownerRoleId)
            ->whereNull('institution_id')
            ->where('status', 'active')
            ->exists();
        if (!$ownerIsActive) {
            throw new \RuntimeException('The Tagore demo Owner must have exactly one active group-wide OWNER assignment.');
        }

        if (isset($ids['STUDENT'], $ids['TEACHER'])) {
            $academicYear = DB::table('academic_years')->where('school_id', $school->id)->where('status', 1)->orderByDesc('id')->first(['id']);
            $standard = DB::table('standards')->where('school_id', $school->id)->where('status', 1)->where('order', 9)->first(['id']);
            if (!$standard) {
                $standard = DB::table('standards')->where('school_id', $school->id)->where('status', 1)->where('name', '6')->first(['id']);
            }
            $section = DB::table('sections')->where('school_id', $school->id)->where('status', 1)->orderBy('id')->first(['id']);

            if ($academicYear && $standard && $section) {
                $standardLink = DB::table('standards_link')
                    ->where('school_id', $school->id)->where('academic_year_id', $academicYear->id)
                    ->where('standard_id', $standard->id)->where('section_id', $section->id)->first(['id']);
                $standardLinkId = $standardLink?->id;
                if (!$standardLinkId) {
                    $standardLinkId = DB::table('standards_link')->insertGetId([
                        'school_id' => $school->id, 'academic_year_id' => $academicYear->id,
                        'class_teacher_id' => $ids['TEACHER'], 'standard_id' => $standard->id,
                        'section_id' => $section->id, 'no_of_students' => 1, 'status' => 1,
                        'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
                DB::table('student_academics')->updateOrInsert(
                    ['school_id' => $school->id, 'academic_year_id' => $academicYear->id, 'user_id' => $ids['STUDENT']],
                    ['standardLink_id' => $standardLinkId, 'roll_number' => 'TAGORE-DEMO-STUDENT-001', 'updated_at' => $now, 'created_at' => $now]
                );
            }

            // The browser audit needs real, institution-scoped legacy fee-import
            // detail records. Keep these fixtures strictly inside the disposable
            // testing database; they create no fee obligations or financial entries.
            if (app()->environment('testing') && isset($ids['STUDENT'], $ids['OWNER'])) {
                $sourceName = 'tagore-e2e-legacy-fee-import.xlsx';
                $batch = DB::table('tagore_fee_import_batches')
                    ->where('institution_id', $institutionId)
                    ->where('source_name', $sourceName)
                    ->first(['id']);

                $batchValues = [
                    'academic_year_id' => DB::table('academic_years')->where('school_id', $school->id)->where('status', 1)->orderByDesc('id')->value('id'),
                    'created_by' => $ids['OWNER'],
                    'source_type' => 'xlsx',
                    'import_type' => 'opening_balance',
                    'status' => 'needs_review',
                    'row_count' => 2,
                    'success_count' => 0,
                    'error_count' => 1,
                    'mapping_json' => json_encode(['synthetic_test_data' => true, 'matching' => 'manual_review']),
                    'notes' => 'Synthetic browser-acceptance fixture only. Contains no live fee ledger entries.',
                    'updated_at' => $now,
                ];

                if ($batch) {
                    DB::table('tagore_fee_import_batches')->where('id', $batch->id)->update($batchValues);
                    $batchId = (int) $batch->id;
                } else {
                    $batchId = DB::table('tagore_fee_import_batches')->insertGetId($batchValues + [
                        'institution_id' => $institutionId,
                        'source_name' => $sourceName,
                        'created_at' => $now,
                    ]);
                }

                DB::table('tagore_fee_import_rows')->updateOrInsert(
                    ['batch_id' => $batchId, 'row_number' => 2],
                    [
                        'row_type' => 'student_master',
                        'source_hash' => hash('sha256', 'tagore-e2e-unmatched-student'),
                        'external_student_key' => 'LEGACY-E2E-UNMATCHED-001',
                        'student_id' => null,
                        'gross_amount' => null,
                        'discount_amount' => null,
                        'concession_amount' => null,
                        'paid_amount' => null,
                        'opening_balance' => 0,
                        'status' => 'error',
                        'error_message' => 'Synthetic unmatched student; manual mapping required.',
                        'raw_json' => json_encode(['data' => [
                            'STUDENT NAME' => 'Legacy Acceptance Sample',
                            "FATHER'S NAME" => 'Unmatched Guardian',
                            'MOBILE' => '0000000000',
                        ]]),
                        'updated_at' => $now,
                        'created_at' => $now,
                    ]
                );

                DB::table('tagore_fee_import_rows')->updateOrInsert(
                    ['batch_id' => $batchId, 'row_number' => 3],
                    [
                        'row_type' => 'ledger_reference',
                        'source_hash' => hash('sha256', 'tagore-e2e-ledger-reference'),
                        'external_student_key' => 'LEGACY-E2E-REFERENCE-001',
                        'student_id' => $ids['STUDENT'],
                        'gross_amount' => 0,
                        'discount_amount' => 0,
                        'concession_amount' => 0,
                        'paid_amount' => 0,
                        'opening_balance' => 0,
                        'status' => 'reference',
                        'error_message' => null,
                        'raw_json' => json_encode(['data' => [
                            'STUDENT NAME' => 'Tagore Demo Student',
                            'BALANCE' => '0.00',
                        ]]),
                        'updated_at' => $now,
                        'created_at' => $now,
                    ]
                );
            }
        }
    }
}
