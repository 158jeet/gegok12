<?php

namespace App\Services\Tagore;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class LiveFeedService
{
    /**
     * Return published school events and admin-uploaded event media for the
     * supplied schools. This intentionally excludes authentication/login logs.
     *
     * @param iterable<int> $schoolIds
     * @param iterable<int> $standardLinkIds
     * @param iterable<int> $institutionIds
     */
    public static function forSchools(iterable $schoolIds, iterable $standardLinkIds = [], bool $restrictToAudience = false, int $limit = 10, ?string $feedUrl = null, iterable $academicYearIds = [], bool $includeTeacherNotices = false, iterable $institutionIds = []): Collection
    {
        $schools = collect($schoolIds)->filter()->unique()->values();
        if ($schools->isEmpty()) {
            return collect();
        }

        $standards = collect($standardLinkIds)->filter()->unique()->values();
        $academicYears = collect($academicYearIds)->filter()->unique()->values();
        $latestGallery = DB::table('event_galleries')
            ->selectRaw('event_id, MAX(id) as image_id')
            ->groupBy('event_id');

        $query = DB::table('events as e')
            ->leftJoinSub($latestGallery, 'latest_gallery', fn ($join) => $join->on('latest_gallery.event_id', '=', 'e.id'))
            ->leftJoin('event_galleries as eg', 'eg.id', '=', 'latest_gallery.image_id')
            ->whereIn('e.school_id', $schools)
            ->where('e.status', 'active')
            ->whereNull('e.deleted_at')
            ->where(function ($q) {
                $q->whereNull('e.start_date')->orWhere('e.start_date', '>=', now()->subDays(30)->startOfDay())->orWhere('e.updated_at', '>=', now()->subDays(90));
            });

        if ($restrictToAudience) {
            $query->where(function ($audience) use ($standards, $academicYears) {
                $audience->whereNull('e.select_type')->orWhere('e.select_type', 'school');
                if ($standards->isNotEmpty() && $academicYears->isNotEmpty()) {
                    $audience->orWhere(function ($classEvents) use ($standards, $academicYears) {
                        $classEvents->where('e.select_type', 'class')
                            ->whereIn('e.standard_id', $standards)
                            ->whereIn('e.academic_year_id', $academicYears);
                    });
                }
            });
        } else {
            $query->where(function ($audience) {
                $audience->whereNull('e.select_type')->orWhereIn('e.select_type', ['school', 'class']);
            });
        }

        $events = $query
            ->orderByRaw('COALESCE(e.start_date, e.created_at) DESC')
            ->orderByDesc('e.id')
            ->limit(max(1, min($limit, 30)))
            ->get([
                'e.id', 'e.school_id', 'e.title', 'e.description', 'e.category',
                'e.start_date', 'e.end_date', 'e.location', 'e.url', 'e.image',
                'e.created_at', 'eg.path as gallery_path',
            ])
            ->map(function ($event) use ($feedUrl) {
                $path = $event->gallery_path ?: $event->image;
                $event->feed_key = 'event-' . $event->id;
                $event->media_url = self::mediaUrl($path);
                $event->external_url = self::safeExternalUrl($event->url);
                $event->href = $event->external_url ?: rtrim($feedUrl ?: route('tagore.dashboard'), '/') . '#live-feed-item-' . $event->feed_key;
                $event->is_external = (bool) $event->external_url;
                $event->published_at = $event->start_date ?: $event->created_at;
                $event->excerpt = trim(strip_tags((string) $event->description));
                $event->excerpt = mb_strlen($event->excerpt) > 180 ? mb_substr($event->excerpt, 0, 177) . '…' : $event->excerpt;
                $event->source_label = $event->external_url
                    ? (parse_url($event->external_url, PHP_URL_HOST) ?: 'Social media')
                    : 'Tagore school update';

                return $event;
            });

        // Include posts that administrators and teachers have published to
        // the internal ERP social feed. Drafts must never appear on dashboards.
        // The school scope is inherited from the already-authorized dashboard
        // context, so this does not widen the viewer's institution access.
        $socialPosts = DB::table('tagore_social_posts as p')
            ->join('tagore_institutions as i', 'i.id', '=', 'p.institution_id')
            ->whereIn('p.institution_id', collect($institutionIds)->filter()->unique()->values())
            ->where('i.status', 'active')
            ->whereNull('i.deleted_at')
            ->where('p.status', 'published')
            ->orderByDesc('p.created_at')
            ->orderByDesc('p.id')
            ->limit(max(1, min($limit, 30)))
            ->get([
                'p.id', 'p.institution_id', 'p.group_name', 'p.title', 'p.body',
                'p.attachment_path', 'p.created_at',
            ])
            ->map(function ($post) use ($feedUrl) {
                $post->feed_key = 'social-' . $post->id;
                $post->category = $post->group_name ?: 'Social post';
                $post->source_label = 'Tagore community';
                $post->media_url = self::mediaUrl($post->attachment_path);
                $post->published_at = $post->created_at;
                $post->excerpt = trim(strip_tags((string) $post->body));
                $post->excerpt = mb_strlen($post->excerpt) > 180 ? mb_substr($post->excerpt, 0, 177) . '…' : $post->excerpt;
                $post->title = trim((string) $post->title) !== '' ? $post->title : mb_substr($post->excerpt, 0, 90);
                $post->external_url = null;
                $post->is_external = false;
                $post->href = rtrim($feedUrl ?: route('tagore.dashboard'), '/') . '#live-feed-item-' . $post->feed_key;

                return $post;
            });

        // Published notice-board announcements are another first-class
        // school update. Parents and students receive only school-wide or
        // their own class notices; staff dashboards can also see teacher notices.
        $noticesQuery = DB::table('notice_board as n')
            ->whereIn('n.school_id', $schools)
            ->where('n.status', 1)
            ->whereNull('n.deleted_at')
            ->where(function ($dates) {
                $dates->whereNull('n.publish_date')->orWhere('n.publish_date', '<=', now());
            })
            ->where(function ($dates) {
                $dates->whereNull('n.expire_date')->orWhere('n.expire_date', '>=', now());
            });

        if ($restrictToAudience) {
            $noticesQuery->where(function ($audience) use ($standards, $academicYears, $includeTeacherNotices) {
                $audience->where('n.type', 'school');
                if ($includeTeacherNotices) {
                    $audience->orWhere('n.type', 'teacher');
                }
                if ($standards->isNotEmpty() && $academicYears->isNotEmpty()) {
                    $audience->orWhere(function ($classNotices) use ($standards, $academicYears) {
                        $classNotices->where('n.type', 'class')
                            ->whereIn('n.standardLink_id', $standards)
                            ->whereIn('n.academic_year_id', $academicYears);
                    });
                }
            });
        } else {
            $noticesQuery->whereIn('n.type', ['school', 'class', 'teacher']);
        }

        $notices = $noticesQuery
            ->orderByDesc('n.publish_date')
            ->orderByDesc('n.id')
            ->limit(max(1, min($limit, 30)))
            ->get([
                'n.id', 'n.school_id', 'n.type', 'n.title', 'n.description',
                'n.attachment_file', 'n.publish_date', 'n.created_at',
            ])
            ->map(function ($notice) use ($feedUrl) {
                $notice->feed_key = 'notice-' . $notice->id;
                $notice->category = 'Announcement';
                $notice->source_label = 'Notice board';
                $notice->media_url = self::mediaUrl($notice->attachment_file);
                $notice->published_at = $notice->publish_date ?: $notice->created_at;
                $notice->excerpt = trim(strip_tags((string) $notice->description));
                $notice->excerpt = mb_strlen($notice->excerpt) > 180 ? mb_substr($notice->excerpt, 0, 177) . '…' : $notice->excerpt;
                $notice->external_url = null;
                $notice->is_external = false;
                $notice->href = rtrim($feedUrl ?: route('tagore.dashboard'), '/') . '#live-feed-item-' . $notice->feed_key;

                return $notice;
            });

        return $events->concat($socialPosts)->concat($notices)
            ->sortByDesc(fn ($item) => $item->published_at)
            ->take(max(1, min($limit, 30)))
            ->values();
    }

    private static function safeExternalUrl(?string $url): ?string
    {
        $url = trim((string) $url);
        if ($url === '' || !filter_var($url, FILTER_VALIDATE_URL)) {
            return null;
        }

        return in_array(strtolower((string) parse_url($url, PHP_URL_SCHEME)), ['http', 'https'], true) ? $url : null;
    }

    private static function mediaUrl(?string $path): ?string
    {
        $path = trim((string) $path);
        if ($path === '') {
            return null;
        }
        if (self::safeExternalUrl($path)) {
            return $path;
        }

        return Storage::url(ltrim($path, '/'));
    }
}
