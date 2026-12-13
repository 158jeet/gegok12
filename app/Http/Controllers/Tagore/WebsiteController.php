<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\View\View;

class WebsiteController extends Controller
{
    private const EDIT_ROLES = ['OWNER', 'PRINCIPAL'];
    private const PUBLISH_ROLES = ['OWNER', 'PRINCIPAL'];

    public function index(Request $request): View
    {
        [$roles, $ids] = $this->context($request, self::EDIT_ROLES);
        $institutions = DB::table('tagore_institutions')->whereIn('id', $ids)
            ->where('status', 'active')->whereNull('deleted_at')->orderBy('display_name')
            ->get(['id', 'code', 'display_name']);
        $sites = DB::table('tagore_website_sites as s')
            ->join('tagore_institutions as i', 'i.id', '=', 's.institution_id')
            ->whereIn('s.institution_id', $ids)->orderBy('i.display_name')
            ->get(['s.*', 'i.display_name']);
        $editingPage = null;
        if ($request->filled('edit')) {
            $editingPage = DB::table('tagore_cms_pages')->where('id', (int) $request->query('edit'))->whereIn('institution_id', $ids)->first();
            abort_unless($editingPage, 404);
        }
        $pages = DB::table('tagore_cms_pages as p')
            ->join('tagore_institutions as i', 'i.id', '=', 'p.institution_id')
            ->whereIn('p.institution_id', $ids)->orderByDesc('p.updated_at')->limit(200)
            ->get(['p.*', 'i.display_name']);
        $media = DB::table('tagore_website_media as m')
            ->join('tagore_institutions as i', 'i.id', '=', 'm.institution_id')
            ->whereIn('m.institution_id', $ids)->orderByDesc('m.created_at')->limit(200)
            ->get(['m.*', 'i.display_name']);
        $revisions = DB::table('tagore_cms_page_revisions as r')->join('tagore_cms_pages as p','p.id','=','r.page_id')
            ->leftJoin('users as u','u.id','=','r.actor_id')->whereIn('r.institution_id',$ids)->orderByDesc('r.created_at')->limit(200)
            ->get(['r.*','p.title as page_title','p.slug as page_slug','u.name as actor_name']);
        $websiteAnalytics = DB::table('tagore_website_page_daily_analytics as a')
            ->join('tagore_cms_pages as p', 'p.id', '=', 'a.page_id')
            ->join('tagore_institutions as i', 'i.id', '=', 'a.institution_id')
            ->whereIn('a.institution_id', $ids)->where('a.view_date', '>=', today()->subDays(29)->toDateString())
            ->groupBy('a.institution_id', 'i.display_name', 'a.page_id', 'p.title', 'p.slug')
            ->selectRaw('a.institution_id, i.display_name, a.page_id, p.title, p.slug, SUM(a.views) as views, MAX(a.view_date) as last_view')
            ->orderByDesc('views')->limit(30)->get();
        $websiteTotalViews = (int) DB::table('tagore_website_page_daily_analytics')
            ->whereIn('institution_id', $ids)->where('view_date', '>=', today()->subDays(29)->toDateString())->sum('views');
        return view('tagore.website.index', compact('roles', 'institutions', 'sites', 'pages', 'editingPage', 'media', 'revisions', 'websiteAnalytics', 'websiteTotalViews'));
    }

    public function storeSite(Request $request)
    {
        [, $ids] = $this->context($request, self::EDIT_ROLES);
        $data = $request->validate(['institution_id' => 'required|integer']);
        $institution = DB::table('tagore_institutions')->where('id', $data['institution_id'])
            ->whereIn('id', $ids)->where('status', 'active')->whereNull('deleted_at')->first();
        abort_unless($institution, 404);
        $key = Str::slug($institution->code) . '-' . $institution->id;
        $existingSite = DB::table('tagore_website_sites')->where('institution_id', $institution->id)->first();
        if ($existingSite) {
            // Reopening a site workspace must preserve its published status and stable public key.
            DB::table('tagore_website_sites')->where('id', $existingSite->id)->update([
                'site_name' => $institution->display_name,
                'updated_at' => now(),
            ]);
        } else {
            DB::table('tagore_website_sites')->insert([
                'institution_id' => $institution->id,
                'site_key' => $key,
                'site_name' => $institution->display_name,
                'status' => 'draft',
                'locale' => 'en',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
        return redirect()->route('tagore.website.index')->with('success', 'Website workspace opened. Add and review pages before publishing.');
    }

    public function storeMedia(Request $request)
    {
        [, $ids] = $this->context($request, self::EDIT_ROLES);
        $data = $request->validate([
            'institution_id' => 'required|integer',
            'alt_text' => 'required|string|max:255',
            'media_file' => 'required|image|mimes:jpg,jpeg,png,webp,avif|max:5120|dimensions:max_width=5000,max_height=5000',
        ]);

        $institution = DB::table('tagore_institutions')
            ->where('id', (int) $data['institution_id'])
            ->whereIn('id', $ids)
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->first();
        abort_unless($institution, 404);

        $file = $request->file('media_file');
        $extension = strtolower($file->guessExtension() ?: $file->extension() ?: 'jpg');
        $filename = Str::uuid()->toString().'.'.$extension;
        $path = Storage::disk('public')->putFileAs('tagore-websites/'.$institution->id, $file, $filename);
        abort_unless(is_string($path) && $path !== '', 500, 'The media file could not be stored.');

        try {
            DB::table('tagore_website_media')->insert([
                'institution_id' => $institution->id,
                'uploaded_by' => $request->user()->id,
                'path' => $path,
                'original_name' => mb_substr((string) $file->getClientOriginalName(), 0, 255),
                'mime_type' => (string) $file->getMimeType(),
                'size_bytes' => (int) $file->getSize(),
                'alt_text' => trim($data['alt_text']),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (\Throwable $exception) {
            Storage::disk('public')->delete($path);
            throw $exception;
        }

        return redirect()->route('tagore.website.index')->with('success', 'Image added to the institution media library.');
    }

    public function saveSiteSettings(Request $request, int $siteId)
    {
        [, $ids] = $this->context($request, self::EDIT_ROLES);
        $site = DB::table('tagore_website_sites')->where('id', $siteId)->whereIn('institution_id', $ids)->first();
        abort_unless($site, 404);

        $data = $request->validate([
            'navigation_json' => 'nullable|string|max:12000',
            'footer_json' => 'nullable|string|max:12000',
            'theme_json' => 'nullable|string|max:12000',
            'sitemap_enabled' => 'nullable|boolean',
        ]);

        $navigation = json_decode($data['navigation_json'] ?? '[]', true);
        abort_unless(json_last_error() === JSON_ERROR_NONE && is_array($navigation) && count($navigation) <= 20, 422, 'Navigation must be a JSON array with at most 20 links.');
        $navigationSlugs = [];
        foreach ($navigation as $item) {
            abort_unless(is_array($item) && is_string($item['label'] ?? null) && trim($item['label']) !== '' && mb_strlen($item['label']) <= 60, 422, 'Every navigation link needs a short label.');
            abort_unless(is_string($item['slug'] ?? null) && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $item['slug']) === 1, 422, 'Navigation links must use an internal page slug.');
            abort_if(in_array($item['slug'], $navigationSlugs, true), 422, 'Navigation links cannot repeat the same page.');
            $navigationSlugs[] = $item['slug'];
        }

        $footer = json_decode($data['footer_json'] ?? '{}', true);
        abort_unless(json_last_error() === JSON_ERROR_NONE && is_array($footer), 422, 'Footer settings must be a valid JSON object.');
        abort_unless(count(array_diff(array_keys($footer), ['address', 'email', 'phone', 'links'])) === 0, 422, 'Footer settings contain unsupported fields.');
        foreach (['address' => 500, 'phone' => 40] as $field => $maxLength) {
            if (isset($footer[$field])) {
                abort_unless(is_string($footer[$field]) && mb_strlen($footer[$field]) <= $maxLength, 422, 'Invalid footer '.$field.'.');
            }
        }
        if (!empty($footer['email'])) {
            abort_unless(is_string($footer['email']) && filter_var($footer['email'], FILTER_VALIDATE_EMAIL), 422, 'Footer email must be valid.');
        }
        $footer['links'] = $footer['links'] ?? [];
        abort_unless(is_array($footer['links']) && count($footer['links']) <= 12, 422, 'Footer links must be an array with at most 12 links.');
        foreach ($footer['links'] as $link) {
            abort_unless(is_array($link) && is_string($link['label'] ?? null) && trim($link['label']) !== '' && mb_strlen($link['label']) <= 60, 422, 'Every footer link needs a short label.');
            abort_unless(is_string($link['slug'] ?? null) && preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/', $link['slug']) === 1, 422, 'Footer links must use an internal page slug.');
        }

        $theme = json_decode($data['theme_json'] ?? '{}', true);
        abort_unless(json_last_error() === JSON_ERROR_NONE && is_array($theme), 422, 'Theme settings must be valid JSON.');
        abort_unless(count(array_diff(array_keys($theme), ['primary', 'accent', 'background', 'surface', 'text'])) === 0, 422, 'Theme settings contain unsupported fields.');
        foreach ($theme as $value) {
            abort_unless(is_string($value) && preg_match('/^#[0-9a-fA-F]{6}$/', $value) === 1, 422, 'Theme colors must be six-digit hexadecimal values.');
        }

        DB::table('tagore_website_sites')->where('id', $siteId)->update([
            'navigation_json' => json_encode(array_values($navigation), JSON_UNESCAPED_UNICODE),
            'footer_json' => json_encode($footer, JSON_UNESCAPED_UNICODE),
            'theme_json' => json_encode($theme, JSON_UNESCAPED_UNICODE),
            'sitemap_enabled' => (bool) ($data['sitemap_enabled'] ?? false),
            'updated_at' => now(),
        ]);

        return back()->with('success', 'Website navigation, footer and appearance settings saved.');
    }

    public function sitemap(string $siteKey)
    {
        $site = DB::table('tagore_website_sites')->where('site_key', $siteKey)->where('status', 'published')->first();
        abort_unless($site && (bool) ($site->sitemap_enabled ?? true), 404);

        $pages = DB::table('tagore_cms_pages')
            ->where('institution_id', $site->institution_id)
            ->where('status', 'published')
            ->orderBy('slug')
            ->get(['slug', 'updated_at']);

        $urls = [];
        foreach ($pages as $page) {
            $location = route('tagore.website.public', ['siteKey' => $siteKey, 'slug' => $page->slug], true);
            $lastModified = $page->updated_at ? \Illuminate\Support\Carbon::parse($page->updated_at)->toAtomString() : now()->toAtomString();
            $urls[] = '<url><loc>'.htmlspecialchars($location, ENT_XML1 | ENT_COMPAT, 'UTF-8').'</loc><lastmod>'.htmlspecialchars($lastModified, ENT_XML1 | ENT_COMPAT, 'UTF-8').'</lastmod></url>';
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            .'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.implode('', $urls).'</urlset>';

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    public function storePage(Request $request)
    {
        [, $ids] = $this->context($request, self::EDIT_ROLES);
        $data = $request->validate([
            'site_id' => 'required|integer', 'page_id' => 'nullable|integer',
            'title' => 'required|string|max:190',
            'slug' => ['required', 'string', 'max:190', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'locale' => 'required|in:en,hi', 'body' => 'nullable|string|max:20000',
            'meta_title' => 'nullable|string|max:190', 'meta_description' => 'nullable|string|max:500',
            'scheduled_publish_at' => ['nullable', 'date', 'after:now'],
            'canonical_url' => ['nullable','url','max:2048','regex:/^https:\/\//i'],
            'og_image_url' => ['nullable','url','max:2048','regex:/^https:\/\//i'],
            'blocks_json' => 'nullable|string|max:30000',
        ]);
        if (!empty($data['scheduled_publish_at'])) {
            $data['scheduled_publish_at'] = \Illuminate\Support\Carbon::parse($data['scheduled_publish_at'])->toDateTimeString();
        }
        $site = DB::table('tagore_website_sites')->where('id', $data['site_id'])
            ->whereIn('institution_id', $ids)->first();
        abort_unless($site, 404);

        $blocks = [];
        if (!empty($data['blocks_json'])) {
            $decoded = json_decode($data['blocks_json'], true);
            abort_unless(json_last_error() === JSON_ERROR_NONE && is_array($decoded), 422, 'Sections must be valid JSON.');
            abort_if(count($decoded) > 30, 422, 'A page can contain at most 30 sections.');
            foreach ($decoded as $block) {
                abort_unless(is_array($block) && in_array($block['type'] ?? null, ['hero', 'text', 'stats', 'cta', 'faq', 'image', 'gallery', 'testimonial', 'contact', 'feature', 'enquiry'], true), 422, 'Unsupported page section type.');
                $clean = ['type' => $block['type']];
                foreach (['heading', 'body', 'label', 'value', 'button_label', 'button_url', 'question', 'answer', 'image_url', 'image_alt', 'caption', 'quote', 'author', 'role', 'email', 'phone', 'address', 'images_json'] as $field) {
                    if (!isset($block[$field])) continue;
                    abort_unless(is_string($block[$field]) && mb_strlen($block[$field]) <= 3000, 422, 'Invalid section field.');
                    if (in_array($field, ['button_url', 'image_url'], true)) {
                        $url = parse_url($block[$field]);
                        abort_unless($url && ($url['scheme'] ?? '') === 'https' && !empty($url['host']) && empty($url['user']) && empty($url['pass']), 422, 'Buttons and images must use safe HTTPS URLs.');
                    }
                    if ($field === 'email') {
                        abort_unless(filter_var($block[$field], FILTER_VALIDATE_EMAIL), 422, 'Contact email must be valid.');
                    }
                    if ($field === 'images_json') {
                        $images = json_decode($block[$field], true);
                        abort_unless(json_last_error() === JSON_ERROR_NONE && is_array($images) && count($images) <= 12, 422, 'Gallery images must be a JSON array with at most 12 images.');
                        foreach ($images as $imageUrl) {
                            $image = is_string($imageUrl) ? parse_url($imageUrl) : false;
                            abort_unless($image && ($image['scheme'] ?? '') === 'https' && !empty($image['host']) && empty($image['user']) && empty($image['pass']), 422, 'Every gallery image must use a safe HTTPS URL.');
                        }
                    }
                    $clean[$field] = $block[$field];
                }
                $blocks[] = $clean;
            }
        }

        $values = [
            'slug' => $data['slug'], 'title' => $data['title'], 'body' => $data['body'] ?? null,
            'meta_title' => $data['meta_title'] ?? null, 'meta_description' => $data['meta_description'] ?? null,
            'canonical_url' => $data['canonical_url'] ?? null, 'og_image_url' => $data['og_image_url'] ?? null,
            'content_json' => json_encode($blocks, JSON_UNESCAPED_UNICODE), 'locale' => $data['locale'],
            'status' => 'draft', 'published_at' => null, 'scheduled_publish_at' => $data['scheduled_publish_at'] ?? null, 'updated_by' => $request->user()->id, 'updated_at' => now(),
        ];
        if (!empty($data['page_id'])) {
            $page = DB::table('tagore_cms_pages')->where('id', $data['page_id'])
                ->where('institution_id', $site->institution_id)->first();
            abort_unless($page, 404);
            $duplicate = DB::table('tagore_cms_pages')->where('institution_id', $site->institution_id)->where('slug', $data['slug'])->where('id', '!=', $page->id)->exists();
            abort_if($duplicate, 422, 'This URL slug already exists for the selected institution.');
            if ($page->status === 'published') {
                $draft = collect($values)->only(['slug', 'title', 'body', 'meta_title', 'meta_description', 'canonical_url', 'og_image_url', 'content_json', 'locale'])->all();
                DB::table('tagore_cms_pages')->where('id', $page->id)->update(['draft_snapshot_json' => json_encode($draft, JSON_UNESCAPED_UNICODE), 'scheduled_publish_at' => $data['scheduled_publish_at'] ?? null, 'updated_by' => $request->user()->id, 'updated_at' => now()]);
            } else {
                DB::table('tagore_cms_pages')->where('id', $page->id)->update($values);
            }
        } else {
            $duplicate = DB::table('tagore_cms_pages')->where('institution_id', $site->institution_id)->where('slug', $data['slug'])->exists();
            abort_if($duplicate, 422, 'This URL slug already exists for the selected institution.');
            DB::table('tagore_cms_pages')->insert($values + [
                'institution_id' => $site->institution_id, 'created_by' => $request->user()->id,
                'created_at' => now(),
            ]);
        }
        return redirect()->route('tagore.website.index')->with('success', 'Draft saved. Preview it before publishing.');
    }

    public function publish(Request $request, int $pageId)
    {
        [, $ids] = $this->context($request, self::PUBLISH_ROLES);
        $page = DB::table('tagore_cms_pages')->where('id', $pageId)->whereIn('institution_id', $ids)->first();
        abort_unless($page, 404);
        DB::transaction(function () use ($page, $request) {
            $locked = DB::table('tagore_cms_pages')->where('id', $page->id)->lockForUpdate()->first();
            $version = (int) DB::table('tagore_cms_page_revisions')->where('page_id', $page->id)->max('version') + 1;
            $liveSnapshot = collect($locked)->only(['slug', 'title', 'body', 'meta_title', 'meta_description', 'canonical_url', 'og_image_url', 'content_json', 'locale'])->all();
            $nextSnapshot = $locked->draft_snapshot_json ? (json_decode($locked->draft_snapshot_json, true) ?: $liveSnapshot) : $liveSnapshot;
            if ($locked->status === 'published' && $locked->draft_snapshot_json) {
                DB::table('tagore_cms_page_revisions')->insert(['page_id' => $locked->id, 'institution_id' => $locked->institution_id, 'version' => $version++, 'event' => 'superseded', 'snapshot_json' => json_encode($liveSnapshot, JSON_UNESCAPED_UNICODE), 'actor_id' => $request->user()->id, 'created_at' => now()]);
            }
            DB::table('tagore_cms_page_revisions')->insert(['page_id' => $locked->id, 'institution_id' => $locked->institution_id, 'version' => $version, 'event' => 'publish', 'snapshot_json' => json_encode($nextSnapshot, JSON_UNESCAPED_UNICODE), 'actor_id' => $request->user()->id, 'created_at' => now()]);
            DB::table('tagore_cms_pages')->where('id', $locked->id)->update($nextSnapshot + ['status' => 'published', 'published_at' => now(), 'scheduled_publish_at' => null, 'draft_snapshot_json' => null, 'updated_by' => $request->user()->id, 'updated_at' => now()]);
            DB::table('tagore_website_sites')->where('institution_id', $locked->institution_id)
                ->update(['status' => 'published', 'updated_at' => now()]);
        });
        return redirect()->route('tagore.website.index')->with('success', 'Page published and revision archived.');
    }

    public function restoreRevision(Request $request,int $pageId,int $revisionId)
    {
        [, $ids] = $this->context($request, self::PUBLISH_ROLES);
        $page=DB::table('tagore_cms_pages')->where('id',$pageId)->whereIn('institution_id',$ids)->first();
        abort_unless($page,404);
        $revision=DB::table('tagore_cms_page_revisions')->where('id',$revisionId)
            ->where('page_id',$pageId)->where('institution_id',$page->institution_id)->first();
        abort_unless($revision,404);
        $snapshot=json_decode($revision->snapshot_json,true);
        abort_unless(is_array($snapshot) && !empty($snapshot['slug']) && !empty($snapshot['title']),422,'The selected revision snapshot is invalid.');
        $allowed=['slug','title','body','meta_title','meta_description','canonical_url','og_image_url','content_json','locale'];
        $snapshot=array_intersect_key($snapshot,array_flip($allowed));
        abort_if(DB::table('tagore_cms_pages')->where('institution_id',$page->institution_id)->where('slug',$snapshot['slug'])->where('id','!=',$page->id)->exists(),422,'The revision URL is now used by another page; rename the other page before restoring.');
        DB::transaction(function()use($page,$snapshot,$request){
            $locked=DB::table('tagore_cms_pages')->where('id',$page->id)->lockForUpdate()->first();
            $version=(int)DB::table('tagore_cms_page_revisions')->where('page_id',$page->id)->max('version')+1;
            $current=collect($locked)->only(['slug','title','body','meta_title','meta_description','content_json','locale'])->all();
            DB::table('tagore_cms_page_revisions')->insert([
                'page_id'=>$page->id,'institution_id'=>$page->institution_id,'version'=>$version++,
                'event'=>'pre_restore','snapshot_json'=>json_encode($current,JSON_UNESCAPED_UNICODE),
                'actor_id'=>$request->user()->id,'created_at'=>now(),
            ]);
            DB::table('tagore_cms_page_revisions')->insert([
                'page_id'=>$page->id,'institution_id'=>$page->institution_id,'version'=>$version,
                'event'=>'restore_draft','snapshot_json'=>json_encode($snapshot,JSON_UNESCAPED_UNICODE),
                'actor_id'=>$request->user()->id,'created_at'=>now(),
            ]);
            DB::table('tagore_cms_pages')->where('id',$page->id)->update([
                'draft_snapshot_json'=>json_encode($snapshot,JSON_UNESCAPED_UNICODE),
                'scheduled_publish_at'=>null,
                'updated_by'=>$request->user()->id,'updated_at'=>now(),
            ]);
        });
        return redirect()->route('tagore.website.index',['edit'=>$pageId])->with('success','Revision restored into a draft. Preview it and publish when approved; the current live page was preserved.');
    }

    public function preview(int $pageId): View
    {
        $page = DB::table('tagore_cms_pages')->where('id', $pageId)->first();
        abort_unless($page, 404);
        if (!empty($page->draft_snapshot_json)) {
            foreach ((json_decode($page->draft_snapshot_json, true) ?: []) as $key => $value) $page->{$key} = $value;
        }
        $site = DB::table('tagore_website_sites')->where('institution_id', $page->institution_id)->first();
        return view('tagore.website.public', ['page' => $page, 'site' => $site, 'preview' => true]);
    }

    public function publicPage(string $siteKey, ?string $slug = 'home'): View
    {
        $site = DB::table('tagore_website_sites')->where('site_key', $siteKey)->where('status', 'published')->first();
        abort_unless($site, 404);
        $page = DB::table('tagore_cms_pages')->where('institution_id', $site->institution_id)
            ->where('slug', $slug ?: 'home')->where('status', 'published')->first();
        abort_unless($page, 404);
        $viewDate = today()->toDateString();
        $analytics = DB::table('tagore_website_page_daily_analytics')
            ->where('page_id', $page->id)->where('view_date', $viewDate);
        if ($analytics->increment('views', 1, ['updated_at' => now()]) === 0) {
            $inserted = DB::table('tagore_website_page_daily_analytics')->insertOrIgnore([
                'institution_id' => $site->institution_id, 'page_id' => $page->id, 'view_date' => $viewDate,
                'views' => 1, 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($inserted === 0) {
                DB::table('tagore_website_page_daily_analytics')->where('page_id', $page->id)
                    ->where('view_date', $viewDate)->increment('views', 1, ['updated_at' => now()]);
            }
        }
        return view('tagore.website.public', ['page' => $page, 'site' => $site, 'preview' => false]);
    }

    public function submitEnquiry(Request $request, string $siteKey)
    {
        $site = DB::table('tagore_website_sites')->where('site_key', $siteKey)->where('status', 'published')->first();
        abort_unless($site, 404);
        $institution = DB::table('tagore_institutions')->where('id', $site->institution_id)
            ->where('status', 'active')->whereNull('deleted_at')->first();
        abort_unless($institution, 404);
        $data = $request->validate([
            'student_name' => ['required', 'string', 'min:2', 'max:150'],
            'parent_name' => ['nullable', 'string', 'max:150'],
            'mobile' => ['required', 'string', 'min:7', 'max:30', 'regex:/^[0-9+() .-]+$/'],
            'email' => ['nullable', 'email', 'max:190'],
            'class_name' => ['nullable', 'string', 'max:80'],
            'message' => ['nullable', 'string', 'max:2000'],
            'contact_permission' => ['required', 'accepted'],
            'marketing_consent' => ['nullable', 'boolean'],
            'campaign' => ['nullable', 'string', 'max:100'],
            'utm_source' => ['nullable', 'string', 'max:100'],
            'utm_medium' => ['nullable', 'string', 'max:100'],
            'utm_content' => ['nullable', 'string', 'max:150'],
            'utm_term' => ['nullable', 'string', 'max:150'],
            'website' => ['nullable', 'string', 'max:255'],
        ]);
        abort_if(trim((string) ($data['website'] ?? '')) !== '', 422, 'Unable to process this enquiry.');
        $normalisePhone = static function ($value): string {
            $digits = preg_replace('/\D+/', '', (string) $value);
            return strlen($digits) > 10 ? substr($digits, -10) : $digits;
        };
        $mobileKey = $normalisePhone($data['mobile']);
        $emailKey = mb_strtolower(trim((string) ($data['email'] ?? '')));
        $possibleDuplicates = DB::table('tagore_admission_leads')->where('institution_id', $institution->id)
            ->whereNotIn('status', ['lost'])->whereRaw('lower(trim(student_name)) = ?', [mb_strtolower(trim($data['student_name']))])
            ->whereNull('deleted_at')->get(['id', 'lead_no', 'mobile', 'email']);
        $duplicate = $possibleDuplicates->first(function ($lead) use ($normalisePhone, $mobileKey, $emailKey) {
            return ($mobileKey !== '' && $normalisePhone($lead->mobile) === $mobileKey)
                || ($emailKey !== '' && mb_strtolower(trim((string) $lead->email)) === $emailKey);
        });
        if ($duplicate) {
            return back()->with('website_enquiry_success', 'Thank you. Your enquiry has already been received and is being followed up by our admissions team.');
        }
        DB::transaction(function () use ($data, $institution) {
            $leadId = DB::table('tagore_admission_leads')->insertGetId([
                'institution_id' => $institution->id, 'academic_year_id' => null,
                'lead_no' => 'WEB-PENDING-' . bin2hex(random_bytes(8)),
                'student_name' => trim($data['student_name']),
                'parent_name' => isset($data['parent_name']) ? trim($data['parent_name']) : null,
                'mobile' => trim($data['mobile']),
                'email' => isset($data['email']) ? mb_strtolower(trim($data['email'])) : null,
                'class_name' => $data['class_name'] ?? null,
                'source' => 'website', 'campaign' => $data['campaign'] ?? ($data['utm_source'] ?? null),
                'status' => 'new', 'next_follow_up_at' => now()->addHours(4),
                'notes' => trim((string) ($data['message'] ?? '')) ?: null,
                'marketing_consent' => (bool) ($data['marketing_consent'] ?? false),
                'consented_at' => !empty($data['marketing_consent']) ? now() : null,
                'privacy_notice_version' => '2026-12-11',
                'utm_source' => $data['utm_source'] ?? null, 'utm_medium' => $data['utm_medium'] ?? null,
                'utm_content' => $data['utm_content'] ?? null, 'utm_term' => $data['utm_term'] ?? null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('tagore_admission_leads')->where('id', $leadId)->update([
                'lead_no' => sprintf('WEB-%s-%06d', $institution->id, $leadId),
            ]);
            DB::table('tagore_admission_activities')->insert([
                'lead_id' => $leadId, 'user_id' => null, 'type' => 'created',
                'outcome' => 'website_enquiry', 'notes' => 'Public website enquiry received.',
                'completed_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
        }, 3);
        return back()->with('website_enquiry_success', 'Thank you. Your enquiry has been sent to our admissions team. We will contact you shortly.');
    }
    private function context(Request $request, array $allowed): array
    {
        $today = today();
        $roles = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $request->user()->id)->where('ur.status', 'active')->where('r.status', 'active')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', $today))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', $today))
            ->pluck('r.code')->unique()->values();
        abort_unless($roles->contains('OWNER') || $roles->intersect($allowed)->isNotEmpty(), 403);
        $ids = $roles->contains('OWNER')
            ? DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->pluck('id')->map(fn ($id) => (int) $id)->all()
            : DB::table('tagore_user_roles')->where('user_id', $request->user()->id)->where('status', 'active')
                ->where(fn ($q) => $q->whereNull('start_date')->orWhereDate('start_date', '<=', $today))
                ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $today))
                ->whereNotNull('institution_id')->pluck('institution_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        return [$roles, $ids];
    }
}
