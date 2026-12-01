<?php

namespace Tests\Feature\Security;

use Database\Seeders\TagorePrototypeSeeder;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreProductionBootstrapSeederTest extends TestCase
{
    public function test_production_seeder_uses_explicit_school_allowlist_and_skips_demo_fallback_users(): void
    {
        $suffix = bin2hex(random_bytes(5));
        $targetSchoolId = DB::table('schools')->insertGetId([
            'name' => 'Tagore Production Allowlist QA '.$suffix,
            'email' => 'allowlist-target-'.$suffix.'@tagore-demo.local',
            'phone' => '9000000002',
            'status' => 1,
            'slug' => 'allowlist-target-'.$suffix,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $unlistedSchoolId = DB::table('schools')->insertGetId([
            'name' => 'Unlisted Production QA '.$suffix,
            'email' => 'allowlist-unlisted-'.$suffix.'@tagore-demo.local',
            'phone' => '9000000003',
            'status' => 1,
            'slug' => 'allowlist-unlisted-'.$suffix,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $fallbackStudentCount = DB::table('users')->where('email', 'tagore-demo-student@example.com')->count();
        $previousEnvironment = config('app.env');
        $previousSchoolIds = config('tagore.school_ids');
        config([
            'app.env' => 'production',
            'tagore.school_ids' => (string) $targetSchoolId,
        ]);

        try {
            app(TagorePrototypeSeeder::class)->run();
        } finally {
            config([
                'app.env' => $previousEnvironment,
                'tagore.school_ids' => $previousSchoolIds,
            ]);
        }

        $this->assertDatabaseHas('tagore_institutions', ['school_id' => $targetSchoolId, 'status' => 'active']);
        $this->assertDatabaseMissing('tagore_institutions', ['school_id' => $unlistedSchoolId]);
        $this->assertSame($fallbackStudentCount, DB::table('users')->where('email', 'tagore-demo-student@example.com')->count());
    }
}
