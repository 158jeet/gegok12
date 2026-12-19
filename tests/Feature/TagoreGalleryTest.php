<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TagoreGalleryTest extends TestCase
{
    public function test_authorized_owner_can_upload_view_and_delete_event_gallery_photos(): void
    {
        $owner=User::query()->where('email','demoschool@mailinator.com')->firstOrFail();
        $institution=DB::table('tagore_institutions')->where('status','active')->firstOrFail();
        $academicYearId=DB::table('academic_years')->where('school_id',$institution->school_id)->value('id');
        $this->assertNotNull($academicYearId);
        Storage::fake(config('filesystems.default'));

        $eventId=DB::table('events')->insertGetId([
            'school_id'=>$institution->school_id,
            'academic_year_id'=>$academicYearId,
            'batch'=>'2026',
            'select_type'=>'school',
            'title'=>'Gallery acceptance event',
            'description'=>'Photos for the event gallery acceptance test.',
            'repeats'=>0,
            'freq'=>0,
            'location'=>'Main campus',
            'category'=>'education',
            'organised_by'=>'Tagore',
            'color'=>'#2563eb',
            'start_date'=>now(),
            'end_date'=>now()->addHour(),
            'allDay'=>0,
            'status'=>'active',
            'created_by'=>$owner->id,
            'updated_by'=>$owner->id,
            'created_at'=>now(),
            'updated_at'=>now(),
        ]);

        $response=$this->actingAs($owner)->post(route('tagore.gallery.events.upload',$eventId),[
            'photos'=>[UploadedFile::fake()->image('campus-event.jpg',900,600)],
        ]);
        $response->assertRedirect()->assertSessionHas('success','1 event photo(s) uploaded.');

        $image=DB::table('event_galleries')->where('event_id',$eventId)->firstOrFail();
        Storage::assertExists($image->path);

        $this->actingAs($owner)->get(route('tagore.gallery.index'))
            ->assertOk()->assertSee('Events')->assertSee('Gallery acceptance event');

        $this->actingAs($owner)->delete(route('tagore.gallery.images.destroy',$image->id))
            ->assertRedirect()->assertSessionHas('success','Gallery image deleted.');
        $this->assertDatabaseMissing('event_galleries',['id'=>$image->id]);
        Storage::assertMissing($image->path);

        $teacher=User::query()->where('usergroup_id',5)->whereNull('deleted_at')->orderBy('id')->firstOrFail();
        $this->actingAs($teacher)->get(route('tagore.gallery.index'))
            ->assertOk()->assertSee('Gallery acceptance event')->assertDontSee('Upload photos')->assertDontSee('Delete image');
        $this->actingAs($teacher)->post(route('tagore.gallery.events.upload',$eventId),[
            'photos'=>[UploadedFile::fake()->image('teacher-upload.jpg',900,600)],
        ])->assertForbidden();
        $this->actingAs($teacher)->delete(route('tagore.gallery.images.destroy',999999))->assertForbidden();
    }
}
