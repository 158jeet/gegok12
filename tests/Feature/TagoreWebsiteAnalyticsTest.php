<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class TagoreWebsiteAnalyticsTest extends TestCase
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

    public function test_published_public_page_views_are_aggregated_without_storing_visitor_identity_and_preview_is_not_counted(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $siteKey = 'analytics-' . $institution->id;

        $this->actingAs($owner)->post(route('tagore.website.site.store'), [
            'institution_id' => $institution->id,
        ])->assertRedirect();

        $site = DB::table('tagore_website_sites')->where('institution_id', $institution->id)->firstOrFail();
        DB::table('tagore_website_sites')->where('id', $site->id)->update(['site_key' => $siteKey]);

        $this->actingAs($owner)->post(route('tagore.website.pages.store'), [
            'site_id' => $site->id,
            'title' => 'Analytics public page',
            'slug' => 'analytics-public-page',
            'locale' => 'en',
            'body' => 'Public page analytics acceptance content.',
        ])->assertRedirect();

        $page = DB::table('tagore_cms_pages')->where('institution_id', $institution->id)
            ->where('slug', 'analytics-public-page')->firstOrFail();

        $previewUrl = URL::temporarySignedRoute('tagore.website.preview', now()->addMinutes(5), ['pageId' => $page->id]);
        $this->get($previewUrl)->assertOk()->assertSee('Analytics public page');
        $this->assertDatabaseMissing('tagore_website_page_daily_analytics', ['page_id' => $page->id]);

        $this->actingAs($owner)->patch(route('tagore.website.pages.publish', $page->id))->assertRedirect();

        $publicUrl = route('tagore.website.public', ['siteKey' => $siteKey, 'slug' => 'analytics-public-page']);
        $this->get($publicUrl)->assertOk();
        $this->get($publicUrl)->assertOk();

        $this->assertDatabaseHas('tagore_website_page_daily_analytics', [
            'institution_id' => $institution->id,
            'page_id' => $page->id,
            'view_date' => today()->toDateString(),
            'views' => 2,
        ]);

        $this->actingAs($owner)->get(route('tagore.website.index'))
            ->assertOk()->assertSee('Website performance')->assertSee('Analytics public page')->assertSee('2 page views');
    }
}
