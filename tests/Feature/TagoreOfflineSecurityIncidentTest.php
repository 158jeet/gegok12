<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreOfflineSecurityIncidentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) DB::rollBack();
        parent::tearDown();
    }

    public function test_offline_incident_sync_is_idempotent_and_rejects_payload_reuse(): void
    {
        $owner=User::query()->where('email','owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution=DB::table('tagore_institutions')->where('status','active')->whereNull('deleted_at')->firstOrFail();
        $clientReference=(string)\Illuminate\Support\Str::uuid();
        $payload=[
            'client_reference'=>$clientReference,
            'institution_id'=>(int)$institution->id,
            'incident_type'=>'security',
            'severity'=>'high',
            'occurred_at'=>now()->subMinutes(10)->toDateTimeString(),
            'location'=>'North gate',
            'description'=>'Offline incident capture acceptance record.',
            'emergency_contact_name'=>'Duty officer',
            'emergency_contact_phone'=>'9999999999',
        ];

        $first=$this->actingAs($owner)->postJson(route('tagore.security.offline.sync'),$payload)
            ->assertCreated()->assertJsonPath('status','synced');
        $incidentId=(int)$first->json('incident_id');
        $this->assertDatabaseHas('tagore_security_incidents',[
            'id'=>$incidentId,'institution_id'=>$institution->id,
            'client_reference'=>$clientReference,'capture_source'=>'offline_sync',
        ]);

        $this->postJson(route('tagore.security.offline.sync'),$payload)
            ->assertOk()->assertJsonPath('status','already_synced')->assertJsonPath('incident_id',$incidentId);
        $this->assertSame(1,DB::table('tagore_security_incidents')->where('institution_id',$institution->id)
            ->where('client_reference',$clientReference)->count());

        $payload['description']='Tampered payload using the same offline UUID.';
        $this->postJson(route('tagore.security.offline.sync'),$payload)->assertStatus(409);
        $this->assertSame(1,DB::table('tagore_security_incidents')->where('institution_id',$institution->id)
            ->where('client_reference',$clientReference)->count());
    }

    public function test_offline_guard_capture_page_is_available_to_authorized_owner(): void
    {
        $owner=User::query()->where('email','owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $this->actingAs($owner)->get(route('tagore.security.offline'))->assertOk()
            ->assertSee('Campus incident capture')->assertSee('Pending synchronisation');
    }
}
