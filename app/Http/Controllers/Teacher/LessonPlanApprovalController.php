<?php

namespace App\Http\Controllers\Teacher;

use App\Http\Controllers\Controller;
use App\Models\LessonPlanApproval;
use App\Traits\Common;
use App\Traits\LogActivity;
use App\Traits\ScopesLessonPlans;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class LessonPlanApprovalController extends Controller
{
    use LogActivity;
    use Common;
    use ScopesLessonPlans;

    public function approve(Request $request, $id)
    {
        abort_unless((Auth::user()->hasRole('principal') && $this->hasActiveTagoreRoleAssignment((int) Auth::id(), 'PRINCIPAL', (int) Auth::user()->school_id)) || $this->hasGlobalLessonPlanOwnerAccess((int) Auth::id()), 403);
        $data = $request->validate(['comments' => ['nullable', 'string', 'max:2000']]);
        $lessonPlan = $this->scopedLessonPlan($id);
        abort_unless($lessonPlan->status === 'pending', 422, 'Only pending lesson plans can be approved.');

        return DB::transaction(function () use ($lessonPlan, $data) {
            $lessonPlan->status = 'approved';
            $lessonPlan->save();

            $approval = new LessonPlanApproval();
            $approval->lesson_plan_id = $lessonPlan->id;
            $approval->comments = $data['comments'] ?? null;
            $approval->approved_by = Auth::id();
            $approval->approved_at = today()->toDateString();
            $approval->save();

            $message = trans('messages.approve_success_msg', ['module' => 'Lesson Plan']);
            $this->doActivityLog(
                $approval,
                Auth::user(),
                ['ip' => $this->getRequestIP(), 'details' => request()->userAgent()],
                LOGNAME_APPROVE_LESSON_PLAN,
                $message
            );

            return ['success' => $message];
        });
    }

    public function reject(Request $request, $id)
    {
        abort_unless((Auth::user()->hasRole('principal') && $this->hasActiveTagoreRoleAssignment((int) Auth::id(), 'PRINCIPAL', (int) Auth::user()->school_id)) || $this->hasGlobalLessonPlanOwnerAccess((int) Auth::id()), 403);
        $data = $request->validate(['comments' => ['nullable', 'string', 'max:2000']]);
        $lessonPlan = $this->scopedLessonPlan($id);
        abort_unless($lessonPlan->status === 'pending', 422, 'Only pending lesson plans can be rejected.');

        return DB::transaction(function () use ($lessonPlan, $data) {
            $lessonPlan->status = 'rejected';
            $lessonPlan->save();

            $approval = new LessonPlanApproval();
            $approval->lesson_plan_id = $lessonPlan->id;
            $approval->comments = $data['comments'] ?? null;
            $approval->approved_by = Auth::id();
            $approval->approved_at = today()->toDateString();
            $approval->save();

            $message = trans('messages.reject_success_msg', ['module' => 'Lesson Plan']);
            $this->doActivityLog(
                $approval,
                Auth::user(),
                ['ip' => $this->getRequestIP(), 'details' => request()->userAgent()],
                LOGNAME_REJECT_LESSON_PLAN,
                $message
            );

            return ['success' => $message];
        });
    }
}
