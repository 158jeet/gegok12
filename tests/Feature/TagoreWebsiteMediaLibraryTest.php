<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class TagoreWebsiteMediaLibraryTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_upload_and_reuse_an_institution_scoped_image(): void
    {
        Storage::fake('public');
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->firstOrFail();

        $this->actingAs($owner)->post(route('tagore.website.media.store'), [
            'institution_id' => $institution->id,
            'alt_text' => 'Students working on a science project',
            'media_file' => UploadedFile::fake()->image('science-lab.jpg')->size(512),
        ])->assertRedirect(route('tagore.website.index'));

        $asset = DB::table('tagore_website_media')->where('institution_id', $institution->id)->firstOrFail();
        $this->assertStringStartsWith('tagore-websites/'.$institution->id.'/', $asset->path);
        $this->assertSame('Students working on a science project', $asset->alt_text);
        Storage::disk('public')->assertExists($asset->path);

        $publicUrl = Storage::disk('public')->url($asset->path);
        $this->actingAs($owner)->get(route('tagore.website.index'))
            ->assertOk()
            ->assertSee('Institution media library')
            ->assertSee('science-lab.jpg')
            ->assertSee($publicUrl);
    }

    public function test_media_library_rejects_svg_and_cross_institution_uploads(): void
    {
        Storage::fake('public');
        $principalAssignment = DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('r.code', 'PRINCIPAL')
            ->where('ur.status', 'active')
            ->where('r.status', 'active')
            ->whereNotNull('ur.institution_id')
            ->first(['ur.user_id', 'ur.institution_id']);
        $this->assertNotNull($principalAssignment);
        $principal = User::query()->findOrFail($principalAssignment->user_id);
        $otherInstitution = DB::table('tagore_institutions')
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->where('id', '<>', $principalAssignment->institution_id)
            ->first();
        $this->assertNotNull($otherInstitution);

        $this->actingAs($principal)->post(route('tagore.website.media.store'), [
            'institution_id' => $principalAssignment->institution_id,
            'alt_text' => 'Unsafe vector image',
            'media_file' => UploadedFile::fake()->create('payload.svg', 1, 'image/svg+xml'),
        ])->assertSessionHasErrors('media_file');

        $this->actingAs($principal)->post(route('tagore.website.media.store'), [
            'institution_id' => $otherInstitution->id,
            'alt_text' => 'Other institution image',
            'media_file' => UploadedFile::fake()->image('other.jpg'),
        ])->assertNotFound();

        $this->assertDatabaseCount('tagore_website_media', 0);
    }
}
