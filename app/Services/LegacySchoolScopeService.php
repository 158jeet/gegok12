<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class LegacySchoolScopeService
{
    public function canAccessMember($actor, $target): bool
    {
        if (!$actor instanceof User || !$target instanceof User || (int) $actor->id === (int) $target->id) {
            return false;
        }

        if (in_array((int) $actor->usergroup_id, [User::SITEADMIN_USERGROUP_ID, User::SITESUBADMIN_USERGROUP_ID], true)
            || $this->hasTagoreGlobalRole($actor)) {
            return true;
        }

        if (!$actor->school_id || !$target->school_id || (int) $actor->school_id !== (int) $target->school_id) {
            return false;
        }

        return match ((int) $actor->usergroup_id) {
            User::SCHOOLADMIN_USERGROUP_ID, User::SCHOOLSUBADMIN_USERGROUP_ID => true,
            User::LIBRARIAN_USERGROUP_ID => (int) $target->usergroup_id === User::STUDENT_USERGROUP_ID,
            User::TEACHER_USERGROUP_ID => $this->teacherHasStudentAssignment($actor, $target),
            User::PARENT_USERGROUP_ID => $this->parentHasStudentLink($actor, $target),
            default => false,
        };
    }

    private function hasTagoreGlobalRole(User $actor): bool
    {
        if (!Schema::hasTable('tagore_user_roles') || !Schema::hasTable('tagore_roles')) {
            return false;
        }

        return DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $actor->id)
            ->whereIn('r.code', ['OWNER', 'ACCOUNTS'])
            ->where('ur.status', 'active')
            ->where(function ($query) {
                $query->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today());
            })
            ->where(function ($query) {
                $query->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today());
            })
            ->exists();
    }

    private function teacherHasStudentAssignment(User $teacher, User $student): bool
    {
        if ((int) $student->usergroup_id !== User::STUDENT_USERGROUP_ID
            || !Schema::hasTable('class_teacher_links')
            || !Schema::hasTable('student_academics')) {
            return false;
        }

        $standardLinkIds = DB::table('class_teacher_links')
            ->where('teacher_id', $teacher->id)
            ->where('school_id', $teacher->school_id)
            ->where('status', true)
            ->whereNull('deleted_at')
            ->pluck('standardLink_id');

        if ($standardLinkIds->isEmpty()) {
            return false;
        }

        return DB::table('student_academics')
            ->where('user_id', $student->id)
            ->where('school_id', $teacher->school_id)
            ->whereIn('standardLink_id', $standardLinkIds)
            ->whereNull('deleted_at')
            ->exists();
    }

    private function parentHasStudentLink(User $parent, User $student): bool
    {
        if ((int) $student->usergroup_id !== User::STUDENT_USERGROUP_ID
            || !Schema::hasTable('student_parent_links')) {
            return false;
        }

        return DB::table('student_parent_links')
            ->where('parent_id', $parent->id)
            ->where('student_id', $student->id)
            ->where(function ($query) use ($parent) {
                $query->where('school_id', $parent->school_id)->orWhereNull('school_id');
            })
            ->where('status', true)
            ->whereNull('deleted_at')
            ->exists();
    }
}
