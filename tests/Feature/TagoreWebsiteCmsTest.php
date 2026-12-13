<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class TagoreWebsiteCmsTest extends TestCase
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

    public function test_published_pages_render_but_draft_pages_require_a_signed_preview(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->first();
        $this->assertNotNull($institution);

        $this->actingAs($owner)->post(route('tagore.website.site.store'), ['institution_id' => $institution->id])
            ->assertRedirect(route('tagore.website.index'));
        $site = DB::table('tagore_website_sites')->where('institution_id', $institution->id)->first();
        $this->assertNotNull($site);

        $this->actingAs($owner)->post(route('tagore.website.pages.store'), [
            'site_id' => $site->id, 'title' => 'CMS acceptance page', 'slug' => 'cms-acceptance',
            'locale' => 'en', 'body' => 'A published test page.',
            'blocks_json' => json_encode([['type' => 'hero', 'heading' => 'Welcome', 'body' => 'Safe text content']]),
        ])->assertRedirect(route('tagore.website.index'));

        $page = DB::table('tagore_cms_pages')->where('institution_id', $institution->id)->where('slug', 'cms-acceptance')->first();
        $this->assertNotNull($page);
        $this->get(route('tagore.website.public', ['siteKey' => $site->site_key, 'slug' => 'cms-acceptance']))->assertNotFound();

        $previewUrl = URL::temporarySignedRoute('tagore.website.preview', now()->addMinutes(5), ['pageId' => $page->id]);
        $this->get($previewUrl)->assertOk()->assertSee('PRIVATE DRAFT PREVIEW')->assertSee('Safe text content');

        $this->actingAs($owner)->patch(route('tagore.website.pages.publish', $page->id))
            ->assertRedirect(route('tagore.website.index'));
        $this->assertDatabaseHas('tagore_cms_page_revisions', ['page_id' => $page->id, 'version' => 1, 'event' => 'publish']);
        $this->get(route('tagore.website.public', ['siteKey' => $site->site_key, 'slug' => 'cms-acceptance']))
            ->assertOk()->assertSee('Safe text content');

        // Opening the workspace again must not silently unpublish the live site.
        $this->actingAs($owner)->post(route('tagore.website.site.store'), ['institution_id' => $institution->id])
            ->assertRedirect(route('tagore.website.index'));
        $this->assertDatabaseHas('tagore_website_sites', ['id' => $site->id, 'site_key' => $site->site_key, 'status' => 'published']);

        $this->actingAs($owner)->patch(route('tagore.website.site.settings', $site->id), [
            'navigation_json' => json_encode([['label' => 'About', 'slug' => 'cms-acceptance']]),
            'footer_json' => json_encode(['address' => 'Gudha Gorji', 'email' => 'office@tagore.example', 'phone' => '+911234567890', 'links' => []]),
            'theme_json' => json_encode(['primary' => '#123456', 'accent' => '#d3a94f', 'background' => '#f5f7fb', 'surface' => '#ffffff', 'text' => '#17243b']),
            'sitemap_enabled' => 1,
        ])->assertRedirect();

        $publicPage = $this->get(route('tagore.website.public', ['siteKey' => $site->site_key, 'slug' => 'cms-acceptance']));
        $publicPage->assertOk()->assertSee('About')->assertSee('Gudha Gorji')->assertSee('#123456');
        $sitemap = $this->get(route('tagore.website.sitemap', ['siteKey' => $site->site_key]));
        $sitemap->assertOk();
        $this->assertStringContainsString('/website/'.$site->site_key.'/cms-acceptance', $sitemap->getContent());

        $this->actingAs($owner)->patch(route('tagore.website.site.settings', $site->id), [
            'navigation_json' => json_encode([['label' => 'About', 'slug' => 'cms-acceptance']]),
            'footer_json' => '{}',
            'theme_json' => '{}',
            'sitemap_enabled' => 0,
        ])->assertRedirect();
        $this->get(route('tagore.website.sitemap', ['siteKey' => $site->site_key]))->assertNotFound();

    }

    public function test_owner_can_restore_a_past_page_revision_as_a_draft_without_changing_the_live_page(): void
    {
        $owner=User::query()->where('email','owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution=DB::table('tagore_institutions')->where('status','active')->whereNull('deleted_at')->firstOrFail();
        $this->actingAs($owner)->post(route('tagore.website.site.store'),['institution_id'=>$institution->id])->assertRedirect();
        $site=DB::table('tagore_website_sites')->where('institution_id',$institution->id)->firstOrFail();

        $this->actingAs($owner)->post(route('tagore.website.pages.store'),[
            'site_id'=>$site->id,'title'=>'Revision v1','slug'=>'revision-restore','locale'=>'en',
            'body'=>'Original approved content','blocks_json'=>json_encode([['type'=>'hero','heading'=>'Version One','body'=>'Original block']]),
        ])->assertRedirect();
        $page=DB::table('tagore_cms_pages')->where('institution_id',$institution->id)->where('slug','revision-restore')->firstOrFail();
        $this->actingAs($owner)->patch(route('tagore.website.pages.publish',$page->id))->assertRedirect();
        $revisionOne=DB::table('tagore_cms_page_revisions')->where('page_id',$page->id)->where('event','publish')->orderBy('version')->firstOrFail();

        $this->actingAs($owner)->post(route('tagore.website.pages.store'),[
            'site_id'=>$site->id,'page_id'=>$page->id,'title'=>'Revision v2','slug'=>'revision-restore','locale'=>'en',
            'body'=>'Newer published content','blocks_json'=>json_encode([['type'=>'hero','heading'=>'Version Two','body'=>'Newer block']]),
        ])->assertRedirect();
        $this->actingAs($owner)->patch(route('tagore.website.pages.publish',$page->id))->assertRedirect();
        $this->get(route('tagore.website.public',['siteKey'=>$site->site_key,'slug'=>'revision-restore']))->assertOk()->assertSee('Newer block');

        $this->actingAs($owner)->patch(route('tagore.website.pages.revisions.restore',[$page->id,$revisionOne->id]))->assertRedirect();
        $stored=DB::table('tagore_cms_pages')->where('id',$page->id)->firstOrFail();
        $draft=json_decode($stored->draft_snapshot_json,true);
        $this->assertSame('Revision v2',$stored->title);
        $this->assertSame('Revision v1',$draft['title']);
        $this->assertDatabaseHas('tagore_cms_page_revisions',['page_id'=>$page->id,'event'=>'restore_draft']);
        $this->get(route('tagore.website.public',['siteKey'=>$site->site_key,'slug'=>'revision-restore']))->assertOk()->assertSee('Newer block');
        $preview=URL::temporarySignedRoute('tagore.website.preview',now()->addMinutes(5),['pageId'=>$page->id]);
        $this->get($preview)->assertOk()->assertSee('Original block');

        $this->actingAs($owner)->patch(route('tagore.website.pages.publish',$page->id))->assertRedirect();
        $this->get(route('tagore.website.public',['siteKey'=>$site->site_key,'slug'=>'revision-restore']))->assertOk()->assertSee('Original block');
    }

    public function test_canonical_and_open_graph_metadata_are_saved_rendered_and_rejected_when_unsafe(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $this->actingAs($owner)->post(route('tagore.website.site.store'), ['institution_id' => $institution->id])->assertRedirect();
        $site = DB::table('tagore_website_sites')->where('institution_id', $institution->id)->firstOrFail();

        $canonical = 'https://www.tagore.example/admissions';
        $image = 'https://cdn.tagore.example/admissions-cover.webp';
        $this->actingAs($owner)->post(route('tagore.website.pages.store'), [
            'site_id' => $site->id, 'title' => 'SEO acceptance page', 'slug' => 'seo-acceptance',
            'locale' => 'en', 'meta_title' => 'Tagore Admissions', 'meta_description' => 'Explore admissions at Tagore.',
            'canonical_url' => $canonical, 'og_image_url' => $image,
        ])->assertRedirect();

        $page = DB::table('tagore_cms_pages')->where('institution_id', $institution->id)->where('slug', 'seo-acceptance')->firstOrFail();
        $this->assertSame($canonical, $page->canonical_url);
        $this->assertSame($image, $page->og_image_url);
        $this->actingAs($owner)->patch(route('tagore.website.pages.publish', $page->id))->assertRedirect();

        $this->get(route('tagore.website.public', ['siteKey' => $site->site_key, 'slug' => 'seo-acceptance']))
            ->assertOk()->assertSee('<link rel="canonical" href="'.$canonical.'">', false)
            ->assertSee('<meta property="og:image" content="'.$image.'">', false)
            ->assertSee('<meta property="og:title" content="Tagore Admissions">', false);

        $this->actingAs($owner)->post(route('tagore.website.pages.store'), [
            'site_id' => $site->id, 'title' => 'Unsafe SEO page', 'slug' => 'unsafe-seo',
            'locale' => 'en', 'canonical_url' => 'javascript:alert(1)',
        ])->assertSessionHasErrors('canonical_url');
        $this->assertDatabaseMissing('tagore_cms_pages', ['institution_id' => $institution->id, 'slug' => 'unsafe-seo']);
    }

    public function test_website_navigation_rejects_external_url_injection(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->firstOrFail();

        $this->actingAs($owner)->post(route('tagore.website.site.store'), ['institution_id' => $institution->id])
            ->assertRedirect(route('tagore.website.index'));
        $site = DB::table('tagore_website_sites')->where('institution_id', $institution->id)->firstOrFail();

        $this->actingAs($owner)->patch(route('tagore.website.site.settings', $site->id), [
            'navigation_json' => json_encode([['label' => 'Unsafe', 'slug' => 'https://attacker.example']]),
            'footer_json' => '{}',
            'theme_json' => '{}',
            'sitemap_enabled' => 1,
        ])->assertStatus(422);
    }

    public function test_unknown_section_types_are_rejected_instead_of_rendered_as_html(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        DB::table('tagore_website_sites')->updateOrInsert(
            ['institution_id' => $institution->id],
            ['site_key' => 'cms-security-' . $institution->id, 'site_name' => $institution->display_name,
             'status' => 'draft', 'locale' => 'en', 'created_at' => now(), 'updated_at' => now()]
        );
        $siteId = DB::table('tagore_website_sites')->where('institution_id', $institution->id)->value('id');

        $this->actingAs($owner)->from(route('tagore.website.index'))->post(route('tagore.website.pages.store'), [
            'site_id' => $siteId, 'title' => 'Unsafe block', 'slug' => 'unsafe-block', 'locale' => 'en',
            'blocks_json' => json_encode([['type' => 'raw_html', 'body' => '<script>alert(1)</script>']]),
        ])->assertStatus(422);

        $this->assertDatabaseMissing('tagore_cms_pages', ['institution_id' => $institution->id, 'slug' => 'unsafe-block']);
    }
    public function test_scheduled_page_publication_runs_idempotently_and_archives_a_revision(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $this->actingAs($owner)->post(route('tagore.website.site.store'), ['institution_id' => $institution->id])->assertRedirect();
        $site = DB::table('tagore_website_sites')->where('institution_id', $institution->id)->firstOrFail();
        $scheduledAt = now()->addMinutes(10)->format('Y-m-d\\TH:i');

        $this->actingAs($owner)->post(route('tagore.website.pages.store'), [
            'site_id' => $site->id, 'title' => 'Scheduled acceptance page', 'slug' => 'scheduled-acceptance',
            'locale' => 'en', 'body' => 'Scheduled public content', 'scheduled_publish_at' => $scheduledAt,
        ])->assertRedirect();

        $page = DB::table('tagore_cms_pages')->where('institution_id', $institution->id)
            ->where('slug', 'scheduled-acceptance')->firstOrFail();
        $this->assertNotNull($page->scheduled_publish_at);
        $this->get(route('tagore.website.public', ['siteKey' => $site->site_key, 'slug' => $page->slug]))->assertNotFound();

        $this->travel(11)->minutes();
        $this->artisan('tagore:website:publish-scheduled')->assertExitCode(0);
        $this->assertDatabaseHas('tagore_cms_pages', [
            'id' => $page->id, 'status' => 'published', 'scheduled_publish_at' => null,
        ]);
        $this->assertDatabaseHas('tagore_cms_page_revisions', [
            'page_id' => $page->id, 'event' => 'scheduled_publish',
        ]);
        $this->get(route('tagore.website.public', ['siteKey' => $site->site_key, 'slug' => $page->slug]))
            ->assertOk()->assertSee('Scheduled public content');

        $this->artisan('tagore:website:publish-scheduled')->assertExitCode(0);
        $this->assertSame(1, DB::table('tagore_cms_page_revisions')->where('page_id', $page->id)->where('event', 'scheduled_publish')->count());
        $this->travelBack();
    }
}
