<?php

namespace App\Traits;

use App\Helpers\SiteHelper;
use App\Models\LessonPlan;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

trait ScopesLessonPlans
{
    protected function scopedLessonPlansQuery()
    {
        $user = Auth::user();
        abort_unless($user, 401);

        $query = LessonPlan::query()->with('teacherlink');
        if ($this->hasGlobalLessonPlanOwnerAccess((int) $user->id)) {
            $activeSchoolIds = DB::table('tagore_institutions')->where('status', 'active')
                ->whereNull('deleted_at')->pluck('school_id')->unique();
            return $query->whereHas('teacherlink', fn ($teacherLink) => $teacherLink->whereIn('school_id', $activeSchoolIds));
        }

        $academicYear = SiteHelper::getAcademicYear((int) $user->school_id);
        abort_unless($academicYear, 403, 'No active academic year is configured for this school.');
        // tagore_user_roles is the canonical role authority for the ERP. Do not
        // require a parallel legacy/Laratrust role row to grant scoped access.
        $isPrincipal = $this->hasActiveTagoreRoleAssignment((int) $user->id, 'PRINCIPAL', (int) $user->school_id);
        $isTeacher = $this->hasActiveTagoreRoleAssignment((int) $user->id, 'TEACHER', (int) $user->school_id);
        abort_unless($isPrincipal || $isTeacher, 403);

        return $query->whereHas('teacherlink', function ($teacherLink) use ($user, $academicYear, $isPrincipal): void {
            $teacherLink->where('school_id', $user->school_id)
                ->where('academic_year_id', $academicYear->id);
            if (!$isPrincipal) {
                $teacherLink->where('teacher_id', $user->id);
            }
        });
    }

    protected function scopedLessonPlan($id): LessonPlan
    {
        return $this->scopedLessonPlansQuery()->whereKey($id)->firstOrFail();
    }

    protected function hasActiveTagoreRoleAssignment(int $userId, string $roleCode, int $schoolId): bool
    {
        return DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->join('tagore_institutions as i', 'i.id', '=', 'ur.institution_id')
            ->where('ur.user_id', $userId)->where('ur.status', 'active')
            ->where('r.status', 'active')->where('r.code', $roleCode)
            ->where('i.school_id', $schoolId)->where('i.status', 'active')->whereNull('i.deleted_at')
            ->where(fn ($query) => $query->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($query) => $query->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->exists();
    }

    protected function hasGlobalLessonPlanOwnerAccess(int $userId): bool
    {
        return DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)->whereNull('ur.institution_id')
            ->where('ur.status', 'active')->where('r.status', 'active')->where('r.code', 'OWNER')
            ->where(fn ($query) => $query->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($query) => $query->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->exists();
    }
}
