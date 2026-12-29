<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class LiveFeedController extends Controller
{
    public function socialPost(Request $request, int $postId): View
    {
        $user = $request->user();
        $roles = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $user->id)->where('ur.status', 'active')->where('r.status', 'active')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->pluck('r.code')->unique()->values();
        if ((int) $user->usergroup_id === 7 && !$roles->contains('PARENT')) $roles->push('PARENT');
        if ((int) $user->usergroup_id === 6 && !$roles->contains('STUDENT')) $roles->push('STUDENT');
        $globalOwner = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $user->id)->whereNull('ur.institution_id')->where('ur.status', 'active')
            ->where('r.status', 'active')->where('r.code', 'OWNER')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))->exists();
        if ($globalOwner || $roles->contains('ACCOUNTS')) {
            $institutionIds = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->pluck('id');
        } else {
            $institutionIds = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
                ->join('tagore_institutions as i', 'i.id', '=', 'ur.institution_id')
                ->where('ur.user_id', $user->id)->where('ur.status', 'active')->where('r.status', 'active')
                ->where('i.status', 'active')->whereNull('i.deleted_at')->whereNotNull('ur.institution_id')
                ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
                ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
                ->pluck('ur.institution_id');
        }
        if ($roles->contains('PARENT')) {
            $schoolIds = DB::table('tagore_parent_students as ps')->join('users as child', 'child.id', '=', 'ps.student_id')
                ->where('ps.parent_user_id', $user->id)->where('ps.status', 'active')
                ->where('child.status', 'active')->whereNull('child.deleted_at')->pluck('child.school_id');
            $institutionIds = $institutionIds->merge(DB::table('tagore_institutions')->whereIn('school_id', $schoolIds)
                ->where('status', 'active')->whereNull('deleted_at')->pluck('id'));
        }
        if ($roles->contains('STUDENT')) {
            $institutionIds = $institutionIds->merge(DB::table('tagore_institutions')->where('school_id', $user->school_id)
                ->where('status', 'active')->whereNull('deleted_at')->pluck('id'));
        }
        $institutionIds = $institutionIds->unique()->values();
        abort_unless($institutionIds->isNotEmpty(), 404);
        $post = DB::table('tagore_social_posts as p')->join('tagore_institutions as i', 'i.id', '=', 'p.institution_id')
            ->where('p.id', $postId)->whereIn('p.institution_id', $institutionIds)->where('p.status', 'published')
            ->where('i.status', 'active')->whereNull('i.deleted_at')
            ->first(['p.id','p.title','p.body','p.group_name','p.attachment_path','p.created_at','i.display_name as institution_name']);
        abort_unless($post, 404);
        $mediaUrl = null;
        if (trim((string) $post->attachment_path) !== '') {
            $path = trim((string) $post->attachment_path);
            $mediaUrl = preg_match('/^https?:\\/\\//i', $path) ? $path : Storage::url(ltrim($path, '/'));
        }
        return view('tagore.feed.social-post', compact('post', 'mediaUrl'));
    }
    public function notice(Request $request, int $noticeId): View
    {
        $user = $request->user();
        $roles = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $user->id)->where('ur.status', 'active')->where('r.status', 'active')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->pluck('r.code')->unique()->values();
        $isParent = (int) $user->usergroup_id === 7 || $roles->contains('PARENT');
        $isStudent = (int) $user->usergroup_id === 6 || $roles->contains('STUDENT');
        $globalOwner = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $user->id)->whereNull('ur.institution_id')->where('ur.status', 'active')
            ->where('r.status', 'active')->where('r.code', 'OWNER')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))->exists();
        if ($globalOwner || $roles->contains('ACCOUNTS')) {
            $institutionQuery = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at');
        } else {
            $institutionQuery = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
                ->join('tagore_institutions as i', 'i.id', '=', 'ur.institution_id')
                ->where('ur.user_id', $user->id)->where('ur.status', 'active')->where('r.status', 'active')
                ->where('i.status', 'active')->whereNull('i.deleted_at')->whereNotNull('ur.institution_id')
                ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
                ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
                ->select('i.*');
        }
        $schoolIds = $institutionQuery->pluck('school_id')->filter()->unique()->values();
        $studentIds = collect();
        if ($isParent) {
            $studentIds = DB::table('tagore_parent_students')->where('parent_user_id', $user->id)
                ->where('status', 'active')->pluck('student_id');
            $childSchools = DB::table('users')->whereIn('id', $studentIds)->where('status', 'active')
                ->whereNull('deleted_at')->pluck('school_id');
            $schoolIds = $schoolIds->merge($childSchools);
        }
        if ($isStudent) $schoolIds->push($user->school_id);
        $schoolIds = $schoolIds->filter()->unique()->values();
        abort_unless($schoolIds->isNotEmpty(), 404);

        $academicUserIds = $isParent ? $studentIds : collect([$user->id]);
        $academicRows = DB::table('student_academics')->whereIn('user_id', $academicUserIds)
            ->whereNull('deleted_at')->get(['standardLink_id', 'academic_year_id']);
        $standardIds = $academicRows->pluck('standardLink_id')->filter()->unique()->values();
        $academicYearIds = $academicRows->pluck('academic_year_id')->filter()->unique()->values();
        if ($roles->contains('TEACHER') && !$isParent && !$isStudent) {
            $standardIds = DB::table('class_teacher_links')->where('teacher_id', $user->id)
                ->where('status', 1)->whereNull('deleted_at')->pluck('standardLink_id')->unique()->values();
        }

        $query = DB::table('notice_board as n')->where('n.id', $noticeId)
            ->whereIn('n.school_id', $schoolIds)->where('n.status', 1)->whereNull('n.deleted_at')
            ->where(fn ($q) => $q->whereNull('n.publish_date')->orWhereDate('n.publish_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('n.expire_date')->orWhereDate('n.expire_date', '>=', today()));
        if ($isParent || $isStudent) {
            $query->where(function ($audience) use ($standardIds, $academicYearIds) {
                $audience->where('n.type', 'school');
                if ($standardIds->isNotEmpty() && $academicYearIds->isNotEmpty()) {
                    $audience->orWhere(function ($classNotice) use ($standardIds, $academicYearIds) {
                        $classNotice->where('n.type', 'class')->whereIn('n.standardLink_id', $standardIds)
                            ->whereIn('n.academic_year_id', $academicYearIds);
                    });
                }
            });
        } elseif ($roles->contains('TEACHER')) {
            $query->where(function ($audience) use ($standardIds) {
                $audience->whereIn('n.type', ['school', 'teacher']);
                if ($standardIds->isNotEmpty()) $audience->orWhere(fn ($classNotice) => $classNotice->where('n.type', 'class')->whereIn('n.standardLink_id', $standardIds));
            });
        } else {
            $query->whereIn('n.type', ['school', 'class', 'teacher']);
        }
        $notice = $query->first(['n.id','n.title','n.description','n.attachment_file','n.type','n.publish_date','n.expire_date','n.school_id']);
        abort_unless($notice, 404);
        $attachmentPath = trim((string) $notice->attachment_file);
        $attachmentUrl = $attachmentPath === '' ? null : (filter_var($attachmentPath, FILTER_VALIDATE_URL)
            && in_array(strtolower((string) parse_url($attachmentPath, PHP_URL_SCHEME)), ['http', 'https'], true)
            ? $attachmentPath : Storage::url(ltrim($attachmentPath, '/')));
        return view('tagore.feed.notice', compact('notice', 'attachmentUrl'));
    }

    public function event(Request $request, int $eventId): View
    {
        $user = $request->user();
        $roles = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $user->id)->where('ur.status', 'active')->where('r.status', 'active')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->pluck('r.code')->unique()->values();
        $isParent = (int) $user->usergroup_id === 7 || $roles->contains('PARENT');
        $isStudent = (int) $user->usergroup_id === 6 || $roles->contains('STUDENT');
        $globalOwner = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $user->id)->whereNull('ur.institution_id')->where('ur.status', 'active')
            ->where('r.status', 'active')->where('r.code', 'OWNER')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))->exists();
        if ($globalOwner || $roles->contains('ACCOUNTS')) {
            $institutionQuery = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at');
        } else {
            $institutionQuery = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
                ->join('tagore_institutions as i', 'i.id', '=', 'ur.institution_id')
                ->where('ur.user_id', $user->id)->where('ur.status', 'active')->where('r.status', 'active')
                ->where('i.status', 'active')->whereNull('i.deleted_at')->whereNotNull('ur.institution_id')
                ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
                ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
                ->select('i.*');
        }
        $schoolIds = $institutionQuery->pluck('school_id')->filter()->unique()->values();
        $studentIds = collect();
        if ($isParent) {
            $studentIds = DB::table('tagore_parent_students')->where('parent_user_id', $user->id)
                ->where('status', 'active')->pluck('student_id');
            $schoolIds = $schoolIds->merge(DB::table('users')->whereIn('id', $studentIds)
                ->where('status', 'active')->whereNull('deleted_at')->pluck('school_id'));
        }
        if ($isStudent) $schoolIds->push($user->school_id);
        $schoolIds = $schoolIds->filter()->unique()->values();
        abort_unless($schoolIds->isNotEmpty(), 404);
        $academicUserIds = $isParent ? $studentIds : collect([$user->id]);
        $academicRows = DB::table('student_academics')->whereIn('user_id', $academicUserIds)
            ->whereNull('deleted_at')->get(['standardLink_id', 'academic_year_id']);
        $standardIds = $academicRows->pluck('standardLink_id')->filter()->unique()->values();
        $academicYearIds = $academicRows->pluck('academic_year_id')->filter()->unique()->values();
        if ($roles->contains('TEACHER') && !$isParent && !$isStudent) {
            $standardIds = DB::table('class_teacher_links')->where('teacher_id', $user->id)
                ->where('status', 1)->whereNull('deleted_at')->pluck('standardLink_id')->unique()->values();
        }
        $query = DB::table('events as e')->where('e.id', $eventId)->whereIn('e.school_id', $schoolIds)
            ->where('e.status', 'active')->whereNull('e.deleted_at');
        if ($isParent || $isStudent) {
            $query->where(function ($audience) use ($standardIds, $academicYearIds) {
                $audience->whereNull('e.select_type')->orWhere('e.select_type', 'school');
                if ($standardIds->isNotEmpty() && $academicYearIds->isNotEmpty()) {
                    $audience->orWhere(function ($classEvent) use ($standardIds, $academicYearIds) {
                        $classEvent->where('e.select_type', 'class')->whereIn('e.standard_id', $standardIds)
                            ->whereIn('e.academic_year_id', $academicYearIds);
                    });
                }
            });
        } elseif ($roles->contains('TEACHER')) {
            $query->where(function ($audience) use ($standardIds) {
                $audience->whereNull('e.select_type')->orWhere('e.select_type', 'school');
                if ($standardIds->isNotEmpty()) $audience->orWhere(fn ($classEvent) => $classEvent->where('e.select_type', 'class')->whereIn('e.standard_id', $standardIds));
            });
        } else {
            $query->where(function ($audience) {
                $audience->whereNull('e.select_type')->orWhereIn('e.select_type', ['school', 'class']);
            });
        }
        $event = $query->first(['e.id','e.title','e.description','e.category','e.start_date','e.end_date','e.location','e.url','e.image','e.school_id']);
        abort_unless($event, 404);
        $galleryPath = DB::table('event_galleries')->where('event_id', $event->id)->orderByDesc('id')->value('path');
        $mediaPath = $galleryPath ?: $event->image;
        $mediaPath = trim((string) $mediaPath);
        $mediaUrl = $mediaPath === '' ? null : (filter_var($mediaPath, FILTER_VALIDATE_URL)
            && in_array(strtolower((string) parse_url($mediaPath, PHP_URL_SCHEME)), ['http', 'https'], true)
            ? $mediaPath : Storage::url(ltrim($mediaPath, '/')));
        $externalUrl = filter_var((string) $event->url, FILTER_VALIDATE_URL)
            && in_array(strtolower((string) parse_url((string) $event->url, PHP_URL_SCHEME)), ['http', 'https'], true)
            ? $event->url : null;
        return view('tagore.feed.event', compact('event', 'mediaUrl', 'externalUrl'));
    }

}
