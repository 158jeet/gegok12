<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class TagoreWebsiteCmsVisualBuilderTest extends TestCase
{
    public function test_owner_can_save_and_preview_secure_visual_sections(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        DB::table('tagore_website_sites')->updateOrInsert(
            ['institution_id' => $institution->id],
            ['site_key' => 'visual-builder-' . $institution->id, 'site_name' => $institution->display_name,
             'status' => 'draft', 'locale' => 'en', 'created_at' => now(), 'updated_at' => now()]
        );
        $site = DB::table('tagore_website_sites')->where('institution_id', $institution->id)->firstOrFail();

        $this->actingAs($owner)->get(route('tagore.dashboard'))
            ->assertOk()->assertSee('Website CMS')->assertSee('CRM and calling')->assertSee('Communications');
        $this->actingAs($owner)->get(route('tagore.website.index'))
            ->assertOk()->assertSee('Visual page builder')->assertSee('tg-builder-canvas')->assertSee('Move up')->assertSee('Admissions landing page');

        $blocks = [
            ['type' => 'image', 'image_url' => 'https://cdn.example.org/campus.jpg', 'image_alt' => 'Campus', 'caption' => 'Our campus'],
            ['type' => 'gallery', 'heading' => 'Campus gallery', 'images_json' => json_encode(['https://cdn.example.org/gallery-1.jpg', 'https://cdn.example.org/gallery-2.jpg'])],
            ['type' => 'testimonial', 'quote' => 'A supportive learning community.', 'author' => 'Parent representative'],
            ['type' => 'contact', 'heading' => 'Contact us', 'email' => 'office@example.org', 'phone' => '+91 12345 67890', 'address' => 'Gudha Gorji, Rajasthan'],
        ];

        $this->actingAs($owner)->post(route('tagore.website.pages.store'), [
            'site_id' => $site->id, 'title' => 'Visual builder acceptance', 'slug' => 'visual-builder-acceptance',
            'locale' => 'en', 'blocks_json' => json_encode($blocks),
        ])->assertRedirect(route('tagore.website.index'));

        $page = DB::table('tagore_cms_pages')->where('institution_id', $institution->id)->where('slug', 'visual-builder-acceptance')->firstOrFail();
        $previewUrl = URL::temporarySignedRoute('tagore.website.preview', now()->addMinutes(5), ['pageId' => $page->id]);
        $this->get($previewUrl)->assertOk()
            ->assertSee('https://cdn.example.org/campus.jpg')
            ->assertSee('Our campus')
            ->assertSee('Campus gallery')
            ->assertSee('A supportive learning community.')
            ->assertSee('office@example.org');
    }

    public function test_visual_builder_rejects_non_https_images_and_invalid_gallery_urls(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        DB::table('tagore_website_sites')->updateOrInsert(
            ['institution_id' => $institution->id],
            ['site_key' => 'visual-builder-security-' . $institution->id, 'site_name' => $institution->display_name,
             'status' => 'draft', 'locale' => 'en', 'created_at' => now(), 'updated_at' => now()]
        );
        $siteId = DB::table('tagore_website_sites')->where('institution_id', $institution->id)->value('id');

        $this->actingAs($owner)->post(route('tagore.website.pages.store'), [
            'site_id' => $siteId, 'title' => 'Unsafe image', 'slug' => 'unsafe-image', 'locale' => 'en',
            'blocks_json' => json_encode([['type' => 'image', 'image_url' => 'http://example.org/campus.jpg']]),
        ])->assertStatus(422);

        $this->actingAs($owner)->post(route('tagore.website.pages.store'), [
            'site_id' => $siteId, 'title' => 'Unsafe gallery', 'slug' => 'unsafe-gallery', 'locale' => 'en',
            'blocks_json' => json_encode([['type' => 'gallery', 'images_json' => json_encode(['javascript:alert(1)'])]]),
        ])->assertStatus(422);

        $this->assertDatabaseMissing('tagore_cms_pages', ['institution_id' => $institution->id, 'slug' => 'unsafe-image']);
        $this->assertDatabaseMissing('tagore_cms_pages', ['institution_id' => $institution->id, 'slug' => 'unsafe-gallery']);
    }
}