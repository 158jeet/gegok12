<?php
/**
 * SPDX-License-Identifier: MIT
 * (c) 2025 GegoSoft Technologies and GegoK12 Contributors
 */
namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Http\Requests\AddGroupMembersRequest;
use App\Http\Requests\GroupStoreRequest;
use App\Http\Resources\GroupResource;
use App\Models\Group;
use App\Models\GroupMember;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class GroupController extends Controller
{
    public function store(GroupStoreRequest $request)
    {
        $standardLink = $this->schoolStandardLinks()
            ->where('id', (int) $request->standards_link_id)
            ->first();
        abort_unless($standardLink, 404);

        $group = Group::create([
            'group_name' => $request->group_name,
            'standardLink_id' => $standardLink->id,
        ]);

        return response()->json([
            'status' => true,
            'message' => 'Group created successfully',
            'data' => $group,
        ]);
    }

    public function index($standardLinkId)
    {
        $standardLink = $this->schoolStandardLinks()->where('id', (int) $standardLinkId)->first();
        abort_unless($standardLink, 404);

        $groups = Group::where('standardLink_id', $standardLink->id)
            ->latest()->get();

        return response()->json([
            'success' => true,
            'message' => 'Group List',
            'data' => GroupResource::collection($groups),
        ], 200);
    }

    public function list()
    {
        $standardLinkIds = $this->schoolStandardLinks()->pluck('id');

        $groups = Group::whereIn('standardLink_id', $standardLinkIds)
            ->latest()->get();

        return response()->json([
            'success' => true,
            'data' => GroupResource::collection($groups),
        ]);
    }

    public function addMembers(AddGroupMembersRequest $request)
    {
        $group = Group::query()
            ->whereKey((int) $request->group_id)
            ->whereIn('standardLink_id', $this->schoolStandardLinks()->pluck('id'))
            ->first();
        abort_unless($group, 404);

        $studentIds = collect($request->selectedUsers)
            ->map(fn ($id) => (int) $id)->unique()->values();
        $validStudentIds = DB::table('users as u')
            ->join('student_academics as sa', 'sa.user_id', '=', 'u.id')
            ->whereIn('u.id', $studentIds)
            ->where('u.school_id', Auth::user()->school_id)
            ->where('u.usergroup_id', 6)
            ->where('u.status', 'active')
            ->whereNull('u.deleted_at')
            ->where('sa.standardLink_id', (int) $group->standardLink_id)
            ->where('sa.school_id', Auth::user()->school_id)
            ->whereNull('sa.deleted_at')
            ->distinct()->pluck('u.id')->map(fn ($id) => (int) $id)->values();

        abort_unless($validStudentIds->count() === $studentIds->count(), 422, 'Every selected student must be active and belong to your school.');

        DB::transaction(function () use ($group, $studentIds) {
            foreach ($studentIds as $studentId) {
                GroupMember::firstOrCreate([
                    'group_id' => $group->id,
                    'member_id' => $studentId,
                    'member_type' => 'student',
                ]);
            }
        });

        return response()->json([
            'message' => 'Students added to group successfully',
        ]);
    }

    private function schoolStandardLinks()
    {
        return DB::table('standards_link')
            ->where('school_id', Auth::user()->school_id)
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->where(function ($query) {
                $query->where('class_teacher_id', Auth::id())
                    ->orWhereExists(function ($assignment) {
                        $assignment->selectRaw('1')
                            ->from('class_teacher_links as ctl')
                            ->whereColumn('ctl.standardLink_id', 'standards_link.id')
                            ->where('ctl.teacher_id', Auth::id())
                            ->where('ctl.status', 1)
                            ->whereNull('ctl.deleted_at');
                    });
            });
    }
}
