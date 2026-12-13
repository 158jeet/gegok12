<?php

namespace App\Console\Commands\Tagore;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class PublishScheduledWebsitePages extends Command
{
    protected $signature = 'tagore:website:publish-scheduled {--limit=100}';
    protected $description = 'Publish institution website pages whose approved schedule is due.';

    public function handle(): int
    {
        $limit = max(1, min(500, (int) $this->option('limit')));
        $ids = DB::table('tagore_cms_pages')
            ->whereNotNull('scheduled_publish_at')
            ->where('scheduled_publish_at', '<=', now())
            ->orderBy('scheduled_publish_at')
            ->orderBy('id')
            ->limit($limit)
            ->pluck('id');

        $published = 0;
        foreach ($ids as $pageId) {
            $didPublish = DB::transaction(function () use ($pageId) {
                $page = DB::table('tagore_cms_pages')->where('id', $pageId)->lockForUpdate()->first();
                if (!$page || !$page->scheduled_publish_at || now()->lt($page->scheduled_publish_at)) return false;

                $live = collect($page)->only([
                    'slug', 'title', 'body', 'meta_title', 'meta_description',
                    'canonical_url', 'og_image_url', 'content_json', 'locale',
                ])->all();
                $snapshot = $page->draft_snapshot_json
                    ? (json_decode($page->draft_snapshot_json, true) ?: $live)
                    : $live;
                if (empty($snapshot['slug']) || empty($snapshot['title'])) {
                    DB::table('tagore_cms_pages')->where('id', $pageId)->update([
                        'scheduled_publish_at' => null, 'updated_at' => now(),
                    ]);
                    return false;
                }

                $version = (int) DB::table('tagore_cms_page_revisions')->where('page_id', $pageId)->max('version') + 1;
                if ($page->status === 'published' && $page->draft_snapshot_json) {
                    DB::table('tagore_cms_page_revisions')->insert([
                        'page_id' => $pageId, 'institution_id' => $page->institution_id,
                        'version' => $version++, 'event' => 'superseded',
                        'snapshot_json' => json_encode($live, JSON_UNESCAPED_UNICODE),
                        'actor_id' => $page->updated_by ?: $page->created_by, 'created_at' => now(),
                    ]);
                }
                DB::table('tagore_cms_page_revisions')->insert([
                    'page_id' => $pageId, 'institution_id' => $page->institution_id,
                    'version' => $version, 'event' => 'scheduled_publish',
                    'snapshot_json' => json_encode($snapshot, JSON_UNESCAPED_UNICODE),
                    'actor_id' => $page->updated_by ?: $page->created_by, 'created_at' => now(),
                ]);
                DB::table('tagore_cms_pages')->where('id', $pageId)->update($snapshot + [
                    'status' => 'published', 'published_at' => now(),
                    'scheduled_publish_at' => null, 'draft_snapshot_json' => null,
                    'updated_at' => now(),
                ]);
                DB::table('tagore_website_sites')->where('institution_id', $page->institution_id)
                    ->update(['status' => 'published', 'updated_at' => now()]);
                return true;
            }, 3);
            if ($didPublish) $published++;
        }

        $this->info("Published {$published} scheduled website page(s).");
        return self::SUCCESS;
    }
}
