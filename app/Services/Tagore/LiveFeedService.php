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
     */
    public static function forSchools(iterable $schoolIds, iterable $standardLinkIds = [], bool $restrictToAudience = false, int $limit = 10, ?string $feedUrl = null, iterable $academicYearIds = []): Collection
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

        return $query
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
                $event->media_url = self::mediaUrl($path);
                $event->external_url = self::safeExternalUrl($event->url);
                $event->href = $event->external_url ?: rtrim($feedUrl ?: route('tagore.dashboard'), '/') . '#live-feed-item-' . $event->id;
                $event->is_external = (bool) $event->external_url;
                $event->published_at = $event->start_date ?: $event->created_at;
                $event->excerpt = trim(strip_tags((string) $event->description));
                $event->excerpt = mb_strlen($event->excerpt) > 180 ? mb_substr($event->excerpt, 0, 177) . '…' : $event->excerpt;
                $event->source_label = $event->external_url
                    ? (parse_url($event->external_url, PHP_URL_HOST) ?: 'Social media')
                    : 'Tagore school update';

                return $event;
            });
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
