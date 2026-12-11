<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TagoreWebsiteEnquiryToCrmTest extends TestCase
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

    public function test_published_website_enquiry_creates_attributed_crm_lead_and_prevents_duplicate_spam(): void
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->whereNull('deleted_at')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $this->actingAs($owner)->post(route('tagore.website.site.store'), ['institution_id' => $institution->id])->assertRedirect();
        $site = DB::table('tagore_website_sites')->where('institution_id', $institution->id)->firstOrFail();

        $this->actingAs($owner)->post(route('tagore.website.pages.store'), [
            'site_id' => $site->id, 'title' => 'Admission enquiry page', 'slug' => 'admission-enquiry-acceptance',
            'locale' => 'en', 'body' => 'Enquire about admissions.',
            'blocks_json' => json_encode([['type' => 'enquiry', 'heading' => 'Start an admission enquiry', 'body' => 'Our team will call you.']]),
        ])->assertRedirect();
        $page = DB::table('tagore_cms_pages')->where('institution_id', $institution->id)
            ->where('slug', 'admission-enquiry-acceptance')->firstOrFail();
        $this->actingAs($owner)->patch(route('tagore.website.pages.publish', $page->id))->assertRedirect();

        $this->get(route('tagore.website.public', ['siteKey' => $site->site_key, 'slug' => $page->slug]))
            ->assertOk()->assertSee('Start an admission enquiry')->assertSee(route('tagore.website.enquiry', ['siteKey' => $site->site_key]));

        $payload = [
            'student_name' => 'Website CRM Acceptance Student',
            'parent_name' => 'Website CRM Parent',
            'mobile' => '+91 98765 43210',
            'email' => 'website-crm-acceptance@example.test',
            'class_name' => 'Class 6',
            'message' => 'Please share admission details.',
            'contact_permission' => '1',
            'marketing_consent' => '1',
            'campaign' => 'winter-admissions-2027',
            'utm_source' => 'tagore-site',
            'utm_medium' => 'organic',
            'utm_content' => 'hero-enquiry',
            'utm_term' => 'class-6-admission',
        ];

        $this->post(route('tagore.website.enquiry', ['siteKey' => $site->site_key]), $payload)
            ->assertRedirect()->assertSessionHas('website_enquiry_success');
        $lead = DB::table('tagore_admission_leads')->where('institution_id', $institution->id)
            ->where('student_name', $payload['student_name'])->firstOrFail();
        $this->assertSame('website', $lead->source);
        $this->assertSame('winter-admissions-2027', $lead->campaign);
        $this->assertSame('tagore-site', $lead->utm_source);
        $this->assertSame('organic', $lead->utm_medium);
        $this->assertSame(1, (int) $lead->marketing_consent);
        $this->assertNotNull($lead->consented_at);
        $this->assertNotNull($lead->next_follow_up_at);
        $this->assertDatabaseHas('tagore_admission_activities', [
            'lead_id' => $lead->id, 'type' => 'created', 'outcome' => 'website_enquiry',
        ]);

        $this->post(route('tagore.website.enquiry', ['siteKey' => $site->site_key]), $payload)
            ->assertRedirect()->assertSessionHas('website_enquiry_success');
        $this->assertSame(1, DB::table('tagore_admission_leads')->where('institution_id', $institution->id)
            ->where('student_name', $payload['student_name'])->count());

        $this->post(route('tagore.website.enquiry', ['siteKey' => $site->site_key]), array_merge($payload, ['website' => 'bot payload']))->assertStatus(422);
    }
}
