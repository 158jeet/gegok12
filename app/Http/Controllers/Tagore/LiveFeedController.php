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
}
