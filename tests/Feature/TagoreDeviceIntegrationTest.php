<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreDeviceIntegrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if(DB::transactionLevel()>0) DB::rollBack();
        parent::tearDown();
    }

    private function ownerInstitution(): array
    {
        $owner=User::query()->where('email','owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution=DB::table('tagore_institutions')->where('school_id',$owner->school_id)->where('status','active')->firstOrFail();
        return [$owner,$institution];
    }

    private function registerDevice(int $institutionId,int $ownerId,string $code,string $type,string $secret): int
    {
        return (int)DB::table('tagore_device_integrations')->insertGetId([
            'institution_id'=>$institutionId,'device_code'=>$code,'device_name'=>'QA '.$code,'device_type'=>$type,
            'secret_encrypted'=>Crypt::encryptString($secret),'secret_hash'=>hash('sha256',$secret),
            'status'=>'active','created_by'=>$ownerId,'created_at'=>now(),'updated_at'=>now(),
        ]);
    }

    private function signedPost(string $deviceCode,string $secret,string $eventKey,array $payload,?int $timestamp=null)
    {
        $body=json_encode($payload,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $timestamp=(string)($timestamp??now()->timestamp);
        $signature=hash_hmac('sha256',$timestamp.'.'.$body,$secret);
        return $this->call('POST',route('tagore.devices.ingest',$deviceCode),[],[],[],[
            'CONTENT_TYPE'=>'application/json',
            'HTTP_X_TAGORE_TIMESTAMP'=>$timestamp,
            'HTTP_X_TAGORE_SIGNATURE'=>$signature,
            'HTTP_IDEMPOTENCY_KEY'=>$eventKey,
        ],$body);
    }

    public function test_biometric_ingestion_verifies_hmac_replay_window_and_idempotency(): void
    {
        [$owner,$institution]=$this->ownerInstitution();
        $secret=bin2hex(random_bytes(32));
        $this->registerDevice((int)$institution->id,(int)$owner->id,'QA-BIO-01','biometric',$secret);
        $payload=['employee_code'=>'EMP-QA-01','punched_at'=>now()->toIso8601String(),'direction'=>'in'];

        $this->signedPost('QA-BIO-01',$secret,'punch-001',$payload)->assertAccepted()->assertJson(['accepted'=>true,'duplicate'=>false]);
        $this->signedPost('QA-BIO-01',$secret,'punch-001',$payload)->assertOk()->assertJson(['accepted'=>true,'duplicate'=>true]);
        $this->signedPost('QA-BIO-01',$secret,'punch-001b',$payload)->assertOk()->assertJson(['accepted'=>true,'duplicate'=>true]);
        $this->assertSame(2,DB::table('tagore_device_ingestion_events')->whereIn('event_key',['punch-001','punch-001b'])->count());
        $this->assertSame(1,DB::table('tagore_device_biometric_punches')->where('employee_code','EMP-QA-01')->count());
        $this->assertDatabaseHas('tagore_device_biometric_punches',['employee_code'=>'EMP-QA-01','status'=>'pending','direction'=>'in']);

        $conflictingPayload=$payload;
        $conflictingPayload['direction']='out';
        $this->signedPost('QA-BIO-01',$secret,'punch-001',$conflictingPayload)->assertStatus(409);

        $staleTimestamp=now()->subMinutes(10)->timestamp;
        $this->signedPost('QA-BIO-01',$secret,'punch-stale',$payload,$staleTimestamp)->assertUnauthorized();

        $body=json_encode($payload,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
        $this->call('POST',route('tagore.devices.ingest','QA-BIO-01'),[],[],[],[
            'CONTENT_TYPE'=>'application/json','HTTP_X_TAGORE_TIMESTAMP'=>(string)now()->timestamp,
            'HTTP_X_TAGORE_SIGNATURE'=>str_repeat('0',64),'HTTP_IDEMPOTENCY_KEY'=>'bad-signature',
        ],$body)->assertUnauthorized();
    }

    public function test_gps_ingestion_requires_vehicle_mapping_and_stores_institution_scoped_locations(): void
    {
        [$owner,$institution]=$this->ownerInstitution();
        $vehicleCode='QA-GPS-'.bin2hex(random_bytes(3));
        $vehicleId=DB::table('tagore_transport_vehicles')->insertGetId([
            'institution_id'=>$institution->id,'registration_no'=>$vehicleCode,'vehicle_type'=>'bus',
            'capacity'=>40,'status'=>'active','created_at'=>now(),'updated_at'=>now(),
        ]);
        $secret=bin2hex(random_bytes(32));
        $this->registerDevice((int)$institution->id,(int)$owner->id,'QA-GPS-01','vehicle_gps',$secret);
        $payload=[
            'vehicle_code'=>$vehicleCode,'latitude'=>28.1234567,'longitude'=>75.1234567,
            'speed_kph'=>32.5,'observed_at'=>now()->toIso8601String(),
        ];
        $this->signedPost('QA-GPS-01',$secret,'gps-001',$payload)->assertAccepted()->assertJson(['accepted'=>true]);
        $this->assertDatabaseHas('tagore_device_vehicle_locations',[
            'vehicle_id'=>$vehicleId,'institution_id'=>$institution->id,'latitude'=>'28.1234567','longitude'=>'75.1234567',
        ]);
    }

    public function test_device_integration_workspace_renders_staff_attendance_without_blade_errors(): void
    {
        [$owner] = $this->ownerInstitution();

        $this->actingAs($owner)->get(route('tagore.device-integrations.index'))
            ->assertOk()
            ->assertSee('Process reconciled staff attendance')
            ->assertSee('Recent vehicle locations');
    }

    public function test_reconciled_punch_must_map_to_an_active_user_in_the_same_institution(): void
    {
        [$owner,$institution]=$this->ownerInstitution();
        $teacher=DB::table('tagore_user_roles as ur')->join('tagore_roles as r','r.id','=','ur.role_id')
            ->where('ur.institution_id',$institution->id)->where('ur.status','active')->where('r.code','TEACHER')->value('ur.user_id');
        $this->assertNotNull($teacher);
        $secret=bin2hex(random_bytes(32));
        $deviceId=$this->registerDevice((int)$institution->id,(int)$owner->id,'QA-BIO-02','biometric',$secret);
        $eventId=DB::table('tagore_device_ingestion_events')->insertGetId([
            'device_id'=>$deviceId,'event_key'=>'punch-reconcile','event_type'=>'biometric_punch',
            'payload_hash'=>hash('sha256','qa'),'payload_json'=>json_encode(['employee_code'=>'EMP-QA-02','punched_at'=>now()->toIso8601String()]),
            'status'=>'accepted','processed_at'=>now(),'created_at'=>now(),'updated_at'=>now(),
        ]);
        $punchId=DB::table('tagore_device_biometric_punches')->insertGetId([
            'institution_id'=>$institution->id,'device_id'=>$deviceId,'event_id'=>$eventId,
            'employee_code'=>'EMP-QA-02','punched_at'=>now(),'direction'=>'in','status'=>'pending',
            'created_at'=>now(),'updated_at'=>now(),
        ]);
        $this->actingAs($owner)->patch(route('tagore.device-integrations.punches.reconcile',$punchId),[
            'user_id'=>$teacher,'note'=>'Matched against employee register.',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('tagore_device_biometric_punches',[
            'id'=>$punchId,'mapped_user_id'=>$teacher,'status'=>'reconciled','reconciled_by'=>$owner->id,
        ]);
    }
}
