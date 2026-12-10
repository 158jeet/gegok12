<?php

namespace App\Http\Controllers\Api;

use App\Helpers\SiteHelper;
use App\Http\Controllers\Controller;
use App\Http\Resources\API\LessonPlan as LessonPlanResource;
use App\Models\LessonPlan;
use App\Models\Teacherlink;
use App\Models\User;
use App\Traits\Common;
use App\Traits\ScopesLessonPlans;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use PDF;

class LessonPlanController extends Controller
{
    use Common;
    use ScopesLessonPlans;

    public function print($id)
    {
        $lessonplan = $this->visibleLessonPlan($id);
        $hour = date('H', strtotime($lessonplan->duration));
        $minutes = date('i', strtotime($lessonplan->duration));
        if ($hour === '00') {
            $duration = $minutes.' minutes';
        } elseif ($minutes === '00') {
            $duration = $hour.' hours';
        } else {
            $duration = $hour.' hours '.$minutes.' minutes';
        }

        $array = [
            'class' => $lessonplan->teacherlink->standardLink->StandardSection,
            'subject' => $lessonplan->teacherlink->subject->name,
            'unit_no' => $lessonplan->unit_no,
            'unit_name' => $lessonplan->unit_name,
            'description' => $lessonplan->description,
            'title' => $lessonplan->title,
            'duration' => $duration,
            'objective' => $lessonplan->objective,
            'materials_required' => $lessonplan->materials_required,
            'introduction' => $lessonplan->introduction,
            'procedure' => $lessonplan->procedure,
            'conclusion' => $lessonplan->conclusion,
            'notes' => $lessonplan->notes,
            'assessment' => $lessonplan->assessment,
            'modification' => $lessonplan->modification,
        ];

        $pdf = PDF::loadView('/teacher/lessonplan/print', $array);
        $schoolSlug = DB::table('schools')->where('id', $lessonplan->teacherlink->school_id)->value('slug') ?: 'tagore';
        $folder = $schoolSlug.'/lessonplan';
        $safeTitle = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $array['title']);
        $safeClass = preg_replace('/[^A-Za-z0-9_-]+/', '_', (string) $array['class']);
        $filename = $safeTitle.'_'.$safeClass.'.pdf';

        $this->putContents($folder.'/'.$filename, $pdf->output());
        $path = $this->getFilePath($folder.'/'.$filename);

        return response()->json([
            'success' => true,
            'message' => 'View Lesson Plan',
            'data' => $path,
        ], 200);
    }

    public function index($student_id)
    {
        $student = $this->authorizedStudent((int) $student_id);
        $lessonplans = $this->publishedLessonPlansForStudent($student);

        return response()->json([
            'success' => true,
            'message' => 'Lesson Plan List',
            'data' => LessonPlanResource::collection($lessonplans),
        ], 200);
    }

    public function subjectIndex($student_id, $subject_id)
    {
        $student = $this->authorizedStudent((int) $student_id);
        $lessonplans = $this->publishedLessonPlansForStudent($student, (int) $subject_id);

        return response()->json([
            'success' => true,
            'message' => 'Lesson Plan List',
            'data' => LessonPlanResource::collection($lessonplans),
        ], 200);
    }

    public function show($id)
    {
        $lessonplan = $this->visibleLessonPlan($id);

        return response()->json([
            'success' => true,
            'message' => 'Show Lesson Plan',
            'data' => new LessonPlanResource($lessonplan),
        ], 200);
    }

    private function authorizedStudent(int $studentId): User
    {
        $student = User::query()->where('id', $studentId)->where('usergroup_id', 6)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $user = Auth::user();

        if ((int) $user->usergroup_id === 6 || $user->hasRole('student')) {
            abort_unless((int) $user->id === $studentId, 403);
            return $student;
        }

        if ((int) $user->usergroup_id === 7 || $user->hasRole('parent')) {
            abort_unless(DB::table('tagore_parent_students')->where('parent_user_id', $user->id)
                ->where('student_id', $studentId)->where('status', 'active')->exists(), 403);
            return $student;
        }

        if ($this->hasGlobalLessonPlanOwnerAccess((int) $user->id)) {
            return $student;
        }

        $isPrincipal = $user->hasRole('principal')
            && $this->hasActiveTagoreRoleAssignment((int) $user->id, 'PRINCIPAL', (int) $user->school_id);
        $isTeacher = $user->hasRole('teacher')
            && $this->hasActiveTagoreRoleAssignment((int) $user->id, 'TEACHER', (int) $user->school_id);
        if ($isPrincipal || $isTeacher) {
            abort_unless((int) $user->school_id === (int) $student->school_id, 403);
            return $student;
        }

        abort(403);
    }

    private function publishedLessonPlansForStudent(User $student, ?int $subjectId = null)
    {
        $academicYear = SiteHelper::getAcademicYear((int) $student->school_id);
        abort_unless($academicYear, 404, 'No active academic year is configured for this student.');
        $standardLinkId = $student->studentAcademicLatest?->standardLink_id;
        abort_unless($standardLinkId, 404, 'The student has no active class assignment.');

        $teacherLinks = Teacherlink::query()->where('school_id', $student->school_id)
            ->where('academic_year_id', $academicYear->id)
            ->where('standardLink_id', $standardLinkId);
        $user = Auth::user();
        $isPrincipal = $user->hasRole('principal')
            && $this->hasActiveTagoreRoleAssignment((int) $user->id, 'PRINCIPAL', (int) $user->school_id);
        $isTeacher = $user->hasRole('teacher')
            && $this->hasActiveTagoreRoleAssignment((int) $user->id, 'TEACHER', (int) $user->school_id);
        if ($isTeacher && !$isPrincipal) {
            $teacherLinks->where('teacher_id', $user->id);
        }
        if ($subjectId !== null) {
            $teacherLinks->where('subject_id', $subjectId);
        }

        return LessonPlan::query()->with('teacherlink')
            ->whereIn('teacher_link_id', $teacherLinks->select('id'))
            ->where('status', 'approved')->where('is_published', 1)
            ->orderByDesc('id')->get();
    }

    private function visibleLessonPlan($id): LessonPlan
    {
        $user = Auth::user();
        if ($user->hasRole('teacher') || $user->hasRole('principal') || $this->hasGlobalLessonPlanOwnerAccess((int) $user->id)) {
            return $this->scopedLessonPlan($id);
        }

        $studentIds = [];
        if ((int) $user->usergroup_id === 6 || $user->hasRole('student')) {
            $studentIds[] = (int) $user->id;
        } elseif ((int) $user->usergroup_id === 7 || $user->hasRole('parent')) {
            $studentIds = DB::table('tagore_parent_students as ps')
                ->join('users as child', 'child.id', '=', 'ps.student_id')
                ->where('ps.parent_user_id', $user->id)->where('ps.status', 'active')
                ->where('child.usergroup_id', 6)->where('child.status', 'active')->whereNull('child.deleted_at')
                ->pluck('child.id')->map(fn ($id) => (int) $id)->all();
        } else {
            abort(403);
        }

        abort_unless($studentIds !== [], 403);
        $allowedTeacherLinkIds = [];
        foreach (User::query()->whereIn('id', $studentIds)->where('status', 'active')->whereNull('deleted_at')->get() as $student) {
            $academicYear = SiteHelper::getAcademicYear((int) $student->school_id);
            $standardLinkId = $student->studentAcademicLatest?->standardLink_id;
            if (!$academicYear || !$standardLinkId) continue;
            $allowedTeacherLinkIds = array_merge($allowedTeacherLinkIds, Teacherlink::query()
                ->where('school_id', $student->school_id)->where('academic_year_id', $academicYear->id)
                ->where('standardLink_id', $standardLinkId)->pluck('id')->map(fn ($id) => (int) $id)->all());
        }

        return LessonPlan::query()->with('teacherlink')
            ->whereKey($id)->whereIn('teacher_link_id', array_values(array_unique($allowedTeacherLinkIds)))
            ->where('status', 'approved')->where('is_published', 1)->firstOrFail();
    }
}
