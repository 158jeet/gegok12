<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreInboxTest extends TestCase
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

    public function test_user_sees_only_their_own_notifications_and_can_mark_one_read(): void
    {
        $user = User::query()->where('email', 'parent@tagore-demo.local')->firstOrFail();
        $other = User::query()->where('email', 'teacher@tagore-demo.local')->firstOrFail();
        $ownId = (string) \Illuminate\Support\Str::uuid();
        $otherId = (string) \Illuminate\Support\Str::uuid();
        $now = now();

        DB::table('notifications')->insert([
            ['id'=>$ownId,'type'=>'App\Notifications\NewMessageNotification','notifiable_type'=>User::class,'notifiable_id'=>$user->id,'data'=>json_encode(['data'=>['title'=>'Fee update','message'=>'Installment due']]),'read_at'=>null,'created_at'=>$now,'updated_at'=>$now],
            ['id'=>$otherId,'type'=>'App\Notifications\NewMessageNotification','notifiable_type'=>User::class,'notifiable_id'=>$other->id,'data'=>json_encode(['data'=>['title'=>'Private teacher note','message'=>'Not for parent']]),'read_at'=>null,'created_at'=>$now,'updated_at'=>$now],
        ]);

        $this->actingAs($user)->get(route('tagore.inbox.index'))->assertOk()->assertSee('Fee update')->assertDontSee('Private teacher note');
        $this->actingAs($user)->patch(route('tagore.inbox.read',$ownId))->assertRedirect();
        $this->assertNotNull(DB::table('notifications')->where('id',$ownId)->value('read_at'));
        $this->assertNull(DB::table('notifications')->where('id',$otherId)->value('read_at'));
    }

    public function test_user_cannot_mark_another_users_notification_read(): void
    {
        $user = User::query()->where('email', 'parent@tagore-demo.local')->firstOrFail();
        $other = User::query()->where('email', 'teacher@tagore-demo.local')->firstOrFail();
        $id = (string) \Illuminate\Support\Str::uuid();
        DB::table('notifications')->insert([
            'id'=>$id,'type'=>'App\Notifications\NewMessageNotification','notifiable_type'=>User::class,'notifiable_id'=>$other->id,
            'data'=>json_encode(['data'=>['title'=>'Private note']]),'created_at'=>now(),'updated_at'=>now(),
        ]);
        $this->actingAs($user)->patch(route('tagore.inbox.read',$id))->assertNotFound();
        $this->assertNull(DB::table('notifications')->where('id',$id)->value('read_at'));
    }

    public function test_user_can_mark_all_of_their_notifications_read(): void
    {
        $user = User::query()->where('email', 'parent@tagore-demo.local')->firstOrFail();
        $ids = [(string) \Illuminate\Support\Str::uuid(),(string) \Illuminate\Support\Str::uuid()];
        foreach ($ids as $id) DB::table('notifications')->insert([
            'id'=>$id,'type'=>'App\Notifications\NewMessageNotification','notifiable_type'=>User::class,'notifiable_id'=>$user->id,
            'data'=>json_encode(['data'=>'Test notification']),'created_at'=>now(),'updated_at'=>now(),
        ]);
        $this->actingAs($user)->post(route('tagore.inbox.read-all'))->assertRedirect();
        $this->assertSame(0, DB::table('notifications')->where('notifiable_type',User::class)->where('notifiable_id',$user->id)->whereNull('read_at')->count());
    }
}
