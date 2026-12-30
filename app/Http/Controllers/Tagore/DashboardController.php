<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use App\Services\Tagore\LiveFeedService;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request): View
    {
        $userId = (int) $request->user()->id;
        $analyticsDays = (int) $request->input('period', 7);
        if (!in_array($analyticsDays, [7, 30, 90], true)) {
            $analyticsDays = 7;
        }
        $analyticsStart = now()->subDays($analyticsDays - 1)->startOfDay();
        $roles = $this->roles($userId);
        $usergroupId = (int) $request->user()->usergroup_id;
        if ($usergroupId === 7 && !$roles->contains('PARENT')) $roles->push('PARENT');
        if ($usergroupId === 6 && !$roles->contains('STUDENT')) $roles->push('STUDENT');
        $isParent = $usergroupId === 7 || $roles->contains('PARENT');
        $isStudent = $usergroupId === 6 || $roles->contains('STUDENT');
        $globalOwner = $this->hasGlobalRoleAssignment($userId, 'OWNER');
        $driverRecord = DB::table('tagore_transport_drivers as d')->join('tagore_institutions as i', 'i.id', '=', 'd.institution_id')->where('d.user_id', $userId)->where('d.status', 'active')->where('i.status', 'active')->whereNull('i.deleted_at')->exists();
        $children = $isParent ? $this->childrenForUser($userId, true) : collect();
        $authorizedInstitutionIds = $this->institutionIdsForUser($request, $roles, $globalOwner);
        $institutions = DB::table('tagore_institutions as i')->join('schools as s', 's.id', '=', 'i.school_id')
            ->where('i.status', 'active')->whereNull('i.deleted_at');
        if (!$globalOwner && !$roles->contains('ACCOUNTS')) {
            $institutions->whereIn('i.id', $authorizedInstitutionIds);
        }
        $institutions = $institutions->orderBy('i.display_name')->get(['i.id', 'i.code', 'i.display_name', 's.name as school_name']);
        $institutionIds = $institutions->pluck('id');
        $studentIds = $children->pluck('student_id');
        $stats = [
            'institutions' => $institutionIds->count(),
            'children' => $children->count(),
            'pending_fees' => $isParent
                ? DB::table('tagore_fee_obligations')->whereIn('student_id', $studentIds)->whereIn('status', ['pending', 'partial', 'overdue'])->count()
                : ($isStudent
                    ? DB::table('tagore_fee_obligations')->where('student_id', $userId)->whereIn('status', ['pending', 'partial', 'overdue'])->count()
                    : DB::table('tagore_fee_obligations')->whereIn('institution_id', $institutionIds)->whereIn('status', ['pending', 'partial', 'overdue'])->count()),
            'open_feedback' => ($isParent || $isStudent)
                ? DB::table('tagore_feedback')->where('submitted_by', $userId)->whereIn('status', ['open', 'in_review'])->count()
                : DB::table('tagore_feedback')->whereIn('institution_id', $institutionIds)->whereIn('status', ['open', 'in_review'])->count(),
        ];
        $erp = [
            'students' => 0, 'staff' => 0, 'fee_outstanding' => 0, 'fee_collected' => 0,
            'admission_leads' => 0, 'pending_leads' => 0, 'active_tasks' => 0, 'overdue_tasks' => 0,
            'pending_leave' => 0, 'departments' => 0,
            'attendance_total_today' => 0, 'attendance_present_today' => 0, 'attendance_rate_today' => null,
            'attendance_trend' => collect(), 'fee_trend' => collect(),
            'admissions_trend' => collect(), 'academic_trend' => collect(),
            'syllabus_coverage' => ['units' => 0, 'planned' => 0, 'completed' => 0, 'approved' => 0, 'submitted' => 0, 'percent' => 0],
            'syllabus_by_subject' => collect(),
            'can_view_finance' => $roles->intersect(['OWNER','PRINCIPAL','BRANCH_ADMIN','ACCOUNTS','CASHIER'])->isNotEmpty(),
            'can_view_admissions' => $roles->intersect(['OWNER','PRINCIPAL','BRANCH_ADMIN','BRANCH_ADMIN','COORDINATOR','CRM_MANAGER','ADMISSIONS','TELECALLER','MARKETING'])->isNotEmpty(),
            'can_view_academics' => $roles->intersect(['OWNER','PRINCIPAL','BRANCH_ADMIN','BRANCH_ADMIN','COORDINATOR','TEACHER'])->isNotEmpty(),
        ];
        if (!$isParent && !$isStudent && !empty($institutionIds)) {
            $schoolIds = DB::table('tagore_institutions')->whereIn('id',$institutionIds)->pluck('school_id');
            $erp['students'] = DB::table('users')->whereIn('school_id',$schoolIds)->where('usergroup_id',6)->whereNull('deleted_at')->count();
            $erp['staff'] = DB::table('tagore_user_roles')->whereIn('institution_id',$institutionIds)->where('status','active')->distinct('user_id')->count('user_id');
            $erp['fee_outstanding'] = round((float) DB::table('tagore_fee_obligations')->whereIn('institution_id',$institutionIds)->whereIn('status',['pending','partial','overdue'])->sum('outstanding_amount'),2);
            $erp['fee_collected'] = round((float) DB::table('tagore_fee_obligations')->whereIn('institution_id',$institutionIds)->sum('paid_amount'),2);
            $erp['admission_leads'] = DB::table('tagore_admission_leads')->whereIn('institution_id',$institutionIds)->count();
            $erp['pending_leads'] = DB::table('tagore_admission_leads')->whereIn('institution_id',$institutionIds)->whereIn('status',['new','follow_up','qualified'])->count();
            $erp['active_tasks'] = DB::table('tagore_tasks')->whereIn('institution_id',$institutionIds)->whereIn('status',['open','in_progress','blocked'])->count();
            $erp['overdue_tasks'] = DB::table('tagore_tasks')->whereIn('institution_id',$institutionIds)->whereIn('status',['open','in_progress','blocked'])->whereNotNull('due_at')->where('due_at','<',now())->count();
            $erp['pending_leave'] = DB::table('teacher_leave_applications')->whereIn('school_id',$schoolIds)->where('status','pending')->whereNull('deleted_at')->count();
            $erp['departments'] = DB::table('tagore_departments')->whereIn('institution_id',$institutionIds)->where('status','active')->count();

            // Attendance is shown only to roles with school-wide or assigned-class visibility.
            if ($roles->intersect(['OWNER','PRINCIPAL','BRANCH_ADMIN','BRANCH_ADMIN','COORDINATOR','TEACHER'])->isNotEmpty()) {
                $attendanceBase = DB::table('attendances')
                    ->whereIn('school_id', $schoolIds)
                    ->whereNull('deleted_at');

                if ($roles->contains('TEACHER') && $roles->intersect(['OWNER','PRINCIPAL','BRANCH_ADMIN','BRANCH_ADMIN','COORDINATOR'])->isEmpty()) {
                    $assignedStandards = DB::table('class_teacher_links')
                        ->whereIn('school_id', $schoolIds)
                        ->where('teacher_id', $userId)
                        ->where('status', 1)
                        ->whereNull('deleted_at')
                        ->pluck('standardLink_id');
                    $attendanceBase->whereIn('standardLink_id', $assignedStandards);
                }

                $todayAttendance = (clone $attendanceBase)->whereDate('date', today())
                    ->selectRaw('COUNT(*) as total')
                    ->selectRaw('SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) as present')
                    ->first();
                $erp['attendance_total_today'] = (int) ($todayAttendance->total ?? 0);
                $erp['attendance_present_today'] = (int) ($todayAttendance->present ?? 0);
                $erp['attendance_rate_today'] = $erp['attendance_total_today'] > 0
                    ? round(($erp['attendance_present_today'] / $erp['attendance_total_today']) * 100, 1)
                    : null;

                $trendRows = (clone $attendanceBase)
                    ->whereBetween('date', [$analyticsStart, now()->endOfDay()])
                    ->selectRaw('DATE(date) as day')
                    ->selectRaw('COUNT(*) as total')
                    ->selectRaw('SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) as present')
                    ->groupBy('day')->get()->keyBy('day');

                $erp['attendance_trend'] = collect(range(0, $analyticsDays - 1))->map(function ($offset) use ($analyticsStart, $trendRows) {
                    $day = $analyticsStart->copy()->addDays($offset)->format('Y-m-d');
                    $row = $trendRows->get($day);
                    $total = (int) ($row->total ?? 0);
                    $present = (int) ($row->present ?? 0);
                    return (object) [
                        'day' => $day,
                        'total' => $total,
                        'present' => $present,
                        'rate' => $total > 0 ? round(($present / $total) * 100, 1) : null,
                    ];
                });
            }

            if ($erp['can_view_finance']) {
                $feeRows = DB::table('tagore_payments')->whereIn('institution_id', $institutionIds)
                    ->where('status', 'success')->whereNotNull('paid_at')
                    ->whereBetween('paid_at', [$analyticsStart, now()->endOfDay()])
                    ->selectRaw('DATE(paid_at) as day')->selectRaw('SUM(amount) as amount')
                    ->groupBy('day')->get()->keyBy('day');
                $erp['fee_trend'] = collect(range(0, $analyticsDays - 1))->map(function ($offset) use ($analyticsStart, $feeRows) {
                    $day = $analyticsStart->copy()->addDays($offset)->format('Y-m-d');
                    return (object) ['day' => $day, 'amount' => round((float) ($feeRows->get($day)->amount ?? 0), 2)];
                });
            }

            if ($erp['can_view_admissions']) {
                $leadRows = DB::table('tagore_admission_leads')->whereIn('institution_id', $institutionIds)
                    ->whereNull('deleted_at')->whereBetween('created_at', [$analyticsStart, now()->endOfDay()])
                    ->selectRaw('DATE(created_at) as day')->selectRaw('COUNT(*) as total')
                    ->groupBy('day')->get()->keyBy('day');
                $erp['admissions_trend'] = collect(range(0, $analyticsDays - 1))->map(function ($offset) use ($analyticsStart, $leadRows) {
                    $day = $analyticsStart->copy()->addDays($offset)->format('Y-m-d');
                    return (object) ['day' => $day, 'total' => (int) ($leadRows->get($day)->total ?? 0)];
                });
            }

            if ($erp['can_view_academics']) {
                $resultRows = DB::table('tagore_results')->whereIn('institution_id', $institutionIds)
                    ->where('status', 'published')->whereNotNull('published_at')
                    ->whereBetween('published_at', [$analyticsStart, now()->endOfDay()])
                    ->selectRaw('DATE(published_at) as day')->selectRaw('COUNT(*) as total')
                    ->groupBy('day')->get()->keyBy('day');
                $erp['academic_trend'] = collect(range(0, $analyticsDays - 1))->map(function ($offset) use ($analyticsStart, $resultRows) {
                    $day = $analyticsStart->copy()->addDays($offset)->format('Y-m-d');
                    return (object) ['day' => $day, 'total' => (int) ($resultRows->get($day)->total ?? 0)];
                });
                $syllabusQuery = DB::table('tagore_syllabus_units as u')
                    ->leftJoin('tagore_syllabus_coverage as c', 'c.unit_id', '=', 'u.id')
                    ->whereIn('u.institution_id', $institutionIds)->where('u.status', 'active');
                if ($roles->contains('TEACHER') && $roles->intersect(['OWNER', 'PRINCIPAL', 'BRANCH_ADMIN', 'COORDINATOR'])->isEmpty()) {
                    $assignedStandards = DB::table('class_teacher_links')->where('teacher_id', $userId)
                        ->where('status', 1)->whereNull('deleted_at')->pluck('standardLink_id');
                    $syllabusQuery->whereIn('u.standard_link_id', $assignedStandards);
                }
                $syllabusTotals = (clone $syllabusQuery)
                    ->selectRaw('COUNT(u.id) as units')
                    ->selectRaw('COALESCE(SUM(u.planned_sessions), 0) as planned')
                    ->selectRaw('COALESCE(SUM(c.completed_sessions), 0) as completed')
                    ->selectRaw("SUM(CASE WHEN c.status = 'approved' THEN 1 ELSE 0 END) as approved")
                    ->selectRaw("SUM(CASE WHEN c.status = 'submitted' THEN 1 ELSE 0 END) as submitted")
                    ->first();
                $plannedSessions = (int) ($syllabusTotals->planned ?? 0);
                $completedSessions = (int) ($syllabusTotals->completed ?? 0);
                $erp['syllabus_coverage'] = [
                    'units' => (int) ($syllabusTotals->units ?? 0),
                    'planned' => $plannedSessions,
                    'completed' => $completedSessions,
                    'approved' => (int) ($syllabusTotals->approved ?? 0),
                    'submitted' => (int) ($syllabusTotals->submitted ?? 0),
                    'percent' => $plannedSessions > 0 ? round(min(100, ($completedSessions / $plannedSessions) * 100), 1) : 0,
                ];
                $erp['syllabus_by_subject'] = (clone $syllabusQuery)
                    ->join('subjects as sub', 'sub.id', '=', 'u.subject_id')
                    ->groupBy('sub.id', 'sub.name')->select('sub.id', 'sub.name as subject_name')
                    ->selectRaw('SUM(u.planned_sessions) as planned')
                    ->selectRaw('SUM(COALESCE(c.completed_sessions, 0)) as completed')
                    ->orderByDesc('completed')->limit(8)->get();
            }
        }
        // The Owner receives a true group-wide platform view. Institution staff
        // continue to see only the institutions assigned to their active role.
        $ownerConsole = null;
        if ($globalOwner) {
            $ownerInstitutionIds = $institutionIds->map(fn ($id) => (int) $id)->all();
            $studentCounts = DB::table('users as u')
                ->join('tagore_institutions as i', 'i.school_id', '=', 'u.school_id')
                ->whereIn('i.id', $ownerInstitutionIds)
                ->where('u.usergroup_id', 6)
                ->whereNull('u.deleted_at')
                ->groupBy('i.id')
                ->select('i.id')
                ->selectRaw('COUNT(DISTINCT u.id) as total')
                ->pluck('total', 'i.id');
            $staffCounts = DB::table('tagore_user_roles')
                ->whereIn('institution_id', $ownerInstitutionIds)
                ->where('status', 'active')
                ->groupBy('institution_id')
                ->select('institution_id')
                ->selectRaw('COUNT(DISTINCT user_id) as total')
                ->pluck('total', 'institution_id');
            $feeTotals = DB::table('tagore_fee_obligations')
                ->whereIn('institution_id', $ownerInstitutionIds)
                ->groupBy('institution_id')
                ->select('institution_id')
                ->selectRaw('SUM(paid_amount) as collected')
                ->selectRaw("SUM(CASE WHEN status IN ('pending','partial','overdue') THEN outstanding_amount ELSE 0 END) as outstanding")
                ->get()
                ->keyBy('institution_id');
            $leadCounts = DB::table('tagore_admission_leads')
                ->whereIn('institution_id', $ownerInstitutionIds)
                ->whereIn('status', ['new','follow_up','qualified'])
                ->groupBy('institution_id')
                ->select('institution_id')
                ->selectRaw('COUNT(*) as total')
                ->pluck('total', 'institution_id');
            $taskCounts = DB::table('tagore_tasks')
                ->whereIn('institution_id', $ownerInstitutionIds)
                ->whereIn('status', ['open','in_progress','blocked'])
                ->groupBy('institution_id')
                ->select('institution_id')
                ->selectRaw('COUNT(*) as total')
                ->pluck('total', 'institution_id');

            $auditToday = DB::table('tagore_operational_audit_instances')
                ->whereIn('institution_id', $ownerInstitutionIds)
                ->whereDate('scheduled_for', now()->toDateString());
            $auditSummary = [
                'scheduled' => (clone $auditToday)->count(),
                'verified' => (clone $auditToday)->where('status', 'verified')->count(),
                'failed' => (clone $auditToday)->where('status', 'failed')->count(),
                'awaiting' => (clone $auditToday)->whereIn('status', ['pending','overdue','submitted','submitted_late'])->count(),
                'overdue' => (clone $auditToday)->whereIn('status', ['pending','overdue'])->where('due_at', '<', now())->count(),
            ];
            $auditByInstitution = DB::table('tagore_operational_audit_instances')
                ->whereIn('institution_id', $ownerInstitutionIds)
                ->whereDate('scheduled_for', now()->toDateString())
                ->groupBy('institution_id')
                ->select('institution_id')
                ->selectRaw('COUNT(*) as scheduled')
                ->selectRaw("SUM(CASE WHEN status = 'verified' THEN 1 ELSE 0 END) as verified")
                ->get()
                ->keyBy('institution_id');

            $openAlertQuery = DB::table('tagore_operational_alerts')
                ->whereIn('institution_id', $ownerInstitutionIds)
                ->whereNotIn('status', ['resolved','closed']);
            $openAlerts = (clone $openAlertQuery)->count();
            $criticalAlerts = (clone $openAlertQuery)->where('severity', 'critical')->count();
            $alertsByInstitution = (clone $openAlertQuery)
                ->groupBy('institution_id')
                ->select('institution_id')
                ->selectRaw('COUNT(*) as total')
                ->get()
                ->keyBy('institution_id');
            $priorityAlerts = DB::table('tagore_operational_alerts as a')
                ->leftJoin('tagore_institutions as i', 'i.id', '=', 'a.institution_id')
                ->leftJoin('users as u', 'u.id', '=', 'a.assigned_to')
                ->whereIn('a.institution_id', $ownerInstitutionIds)
                ->whereIn('a.severity', ['critical','high'])
                ->whereNotIn('a.status', ['resolved','closed'])
                ->orderByDesc('a.triggered_at')
                ->limit(6)
                ->get(['a.id','a.severity','a.title','a.status','a.triggered_at','i.display_name as institution','u.name as assignee']);
            $recentActivity = DB::table('tagore_operational_audit_events as e')
                ->join('tagore_operational_audit_instances as ai', 'ai.id', '=', 'e.instance_id')
                ->join('tagore_institutions as i', 'i.id', '=', 'ai.institution_id')
                ->leftJoin('users as u', 'u.id', '=', 'e.actor_user_id')
                ->whereIn('ai.institution_id', $ownerInstitutionIds)
                ->orderByDesc('e.occurred_at')
                ->limit(8)
                ->get(['e.event_type','e.occurred_at','ai.template_code','i.display_name as institution','u.name as actor']);
            $recentSignIns = DB::table('tagore_login_events as e')
                ->join('users as u', 'u.id', '=', 'e.user_id')
                ->leftJoin('tagore_institutions as i', 'i.id', '=', 'e.institution_id')
                ->where(function ($query) use ($ownerInstitutionIds) {
                    $query->whereIn('e.institution_id', $ownerInstitutionIds)->orWhereNull('e.institution_id');
                })
                ->orderByDesc('e.login_at')
                ->limit(10)
                ->get(['e.login_at', 'u.name', 'i.display_name as institution']);

            $portfolio = $institutions->map(function ($institution) use ($studentCounts, $staffCounts, $feeTotals, $leadCounts, $taskCounts, $auditByInstitution, $alertsByInstitution) {
                $fees = $feeTotals->get($institution->id);
                return (object) [
                    'id' => (int) $institution->id,
                    'display_name' => $institution->display_name,
                    'school_name' => $institution->school_name,
                    'students' => (int) ($studentCounts[$institution->id] ?? 0),
                    'staff' => (int) ($staffCounts[$institution->id] ?? 0),
                    'collected' => round((float) ($fees->collected ?? 0), 2),
                    'outstanding' => round((float) ($fees->outstanding ?? 0), 2),
                    'pending_leads' => (int) ($leadCounts[$institution->id] ?? 0),
                    'active_tasks' => (int) ($taskCounts[$institution->id] ?? 0),
                    'audits_today' => (int) ($auditByInstitution->get($institution->id)->scheduled ?? 0),
                    'audits_verified' => (int) ($auditByInstitution->get($institution->id)->verified ?? 0),
                    'open_alerts' => (int) ($alertsByInstitution->get($institution->id)->total ?? 0),
                ];
            });

            $groupBilled = $erp['fee_collected'] + $erp['fee_outstanding'];
            $freshness = [
                'institutions' => DB::table('tagore_institutions')->whereIn('id', $ownerInstitutionIds)->max('updated_at'),
                'students' => DB::table('users as u')
                    ->join('tagore_institutions as i', 'i.school_id', '=', 'u.school_id')
                    ->whereIn('i.id', $ownerInstitutionIds)
                    ->where('u.usergroup_id', 6)
                    ->whereNull('u.deleted_at')
                    ->max('u.updated_at'),
                'staff' => DB::table('tagore_user_roles')->whereIn('institution_id', $ownerInstitutionIds)->where('status', 'active')->max('updated_at'),
                'fees' => DB::table('tagore_fee_obligations')->whereIn('institution_id', $ownerInstitutionIds)->max('updated_at'),
                'admissions' => DB::table('tagore_admission_leads')->whereIn('institution_id', $ownerInstitutionIds)->max('updated_at'),
                'tasks' => DB::table('tagore_tasks')->whereIn('institution_id', $ownerInstitutionIds)->max('updated_at'),
                'audits' => DB::table('tagore_operational_audit_instances')->whereIn('institution_id', $ownerInstitutionIds)->max('updated_at'),
                'alerts' => DB::table('tagore_operational_alerts')->whereIn('institution_id', $ownerInstitutionIds)->max('updated_at'),
                'communications' => DB::table('tagore_message_deliveries as d')->join('tagore_message_campaigns as c', 'c.id', '=', 'd.campaign_id')->whereIn('c.institution_id', $ownerInstitutionIds)->max('d.updated_at'),
                'login_events' => DB::table('tagore_login_events')->where(function ($query) use ($ownerInstitutionIds) { $query->whereIn('institution_id', $ownerInstitutionIds)->orWhereNull('institution_id'); })->max('login_at'),
            ];
            $platformHealth = app(\App\Services\Tagore\PlatformHealthService::class)->snapshot();
            $monthlyCommunicationSpend = DB::table('tagore_communication_cost_ledger')
                ->where('status', 'charged')
                ->whereBetween('delivered_at', [now()->startOfMonth(), now()->endOfMonth()])
                ->groupBy('institution_id')
                ->select('institution_id')
                ->selectRaw('SUM(amount) as spent');
            $messagingBudgetAlerts = DB::table('tagore_communication_wallets as w')
                ->join('tagore_institutions as i', 'i.id', '=', 'w.institution_id')
                ->leftJoinSub($monthlyCommunicationSpend, 'month_spend', function ($join) {
                    $join->on('month_spend.institution_id', '=', 'w.institution_id');
                })
                ->whereIn('w.institution_id', $ownerInstitutionIds)
                ->where('w.status', 'active')
                ->where('w.monthly_budget', '>', 0)
                ->whereRaw('(w.monthly_budget - COALESCE(month_spend.spent, 0)) <= w.low_balance_threshold')
                ->orderByRaw('(w.monthly_budget - COALESCE(month_spend.spent, 0)) ASC')
                ->get(['i.display_name', 'w.monthly_budget', 'w.low_balance_threshold', DB::raw('COALESCE(month_spend.spent, 0) as month_spend')]);
            // Transparent run-rate and risk indicators: every value is derived from persisted ERP events.
            $approvedRefundTotals = DB::table('tagore_payment_refund_requests')->where('status', 'approved')
                ->groupBy('payment_id')->selectRaw('payment_id, SUM(amount) as refunded_amount');
            $netPayments = DB::table('tagore_payments as p')
                ->leftJoinSub($approvedRefundTotals, 'refund_totals', fn ($join) => $join->on('refund_totals.payment_id', '=', 'p.id'))
                ->whereIn('p.institution_id', $ownerInstitutionIds)
                ->whereIn('p.status', ['success', 'partially_refunded'])
                ->whereNotNull('p.paid_at');
            $trailing30Collection = round((float) (clone $netPayments)
                ->whereBetween('p.paid_at', [now()->subDays(29)->startOfDay(), now()->endOfDay()])
                ->sum(DB::raw('p.amount - COALESCE(refund_totals.refunded_amount, 0)')), 2);
            $monthToDateCollection = round((float) (clone $netPayments)
                ->whereBetween('p.paid_at', [now()->startOfMonth(), now()->endOfDay()])
                ->sum(DB::raw('p.amount - COALESCE(refund_totals.refunded_amount, 0)')), 2);
            $dailyCollectionRunRate = round($trailing30Collection / 30, 2);
            $daysRemainingInMonth = max(0, (int) now()->daysInMonth - (int) now()->day);
            $collectionProjection = round($monthToDateCollection + ($dailyCollectionRunRate * $daysRemainingInMonth), 2);
            $feeArrearsRisk = DB::table('tagore_fee_obligations')->whereIn('institution_id', $ownerInstitutionIds)
                ->where('outstanding_amount', '>', 0)->whereNotNull('due_date')
                ->whereDate('due_date', '<=', today()->subDays(30)->toDateString())
                ->selectRaw('COUNT(*) as obligations, COALESCE(SUM(outstanding_amount),0) as amount')->first();
            $overdueAdmissionFollowups = DB::table('tagore_admission_activities as a')
                ->join('tagore_admission_leads as l', 'l.id', '=', 'a.lead_id')
                ->whereIn('l.institution_id', $ownerInstitutionIds)
                ->whereNotNull('a.scheduled_at')->where('a.scheduled_at', '<', now())
                ->whereNull('a.completed_at')->count();
            $messStockRisk = DB::table('tagore_hostel_mess_stock_items')->whereIn('institution_id', $ownerInstitutionIds)
                ->where('status', 'active')->where('reorder_level', '>', 0)->whereColumn('quantity', '<=', 'reorder_level')
                ->selectRaw('COUNT(*) as items, COALESCE(SUM(CASE WHEN reorder_level > quantity THEN (reorder_level - quantity) * unit_cost ELSE 0 END),0) as reorder_gap_value')
                ->first();
            $riskSignals = [
                'trailing_30d_collection' => $trailing30Collection,
                'month_to_date_collection' => $monthToDateCollection,
                'daily_collection_run_rate' => $dailyCollectionRunRate,
                'collection_projection' => $collectionProjection,
                'days_remaining' => $daysRemainingInMonth,
                'fee_arrears_obligations' => (int) ($feeArrearsRisk->obligations ?? 0),
                'fee_arrears_amount' => round((float) ($feeArrearsRisk->amount ?? 0), 2),
                'overdue_admission_followups' => (int) $overdueAdmissionFollowups,
                'mess_low_stock_items' => (int) ($messStockRisk->items ?? 0),
                'mess_reorder_gap_value' => round((float) ($messStockRisk->reorder_gap_value ?? 0), 2),
            ];

            $ownerConsole = [
                'institutions' => $portfolio,
                'risk_signals' => $riskSignals,
                'freshness' => $freshness,
                'messaging_budget_alerts' => $messagingBudgetAlerts,
                'audit_summary' => $auditSummary,
                'open_alerts' => $openAlerts,
                'critical_alerts' => $criticalAlerts,
                'priority_alerts' => $priorityAlerts,
                'recent_activity' => $recentActivity,
                'recent_sign_ins' => $recentSignIns,
                'collection_rate' => $groupBilled > 0 ? round(($erp['fee_collected'] / $groupBilled) * 100, 1) : 0,
                'database' => $platformHealth['database'],
                'platform_health' => $platformHealth,
                'environment' => app()->environment(),
                'queue_driver' => (string) config('queue.default'),
                'cache_store' => (string) config('cache.default'),
            ];
        }

        $managerCommand = [
            'is_manager' => false,
            'action_items' => collect(),
            'departments' => collect(),
            'completion_rate' => 0,
            'active_staff' => 0,
            'employee_performance' => collect(),
            'workload_trend' => collect(),
            'manager_followups' => collect(),
            'workload_summary' => ['staff_with_active_work' => 0, 'average_active' => 0, 'max_active' => 0],
            'followups' => collect(),
        ];
        if (!$isParent && $roles->intersect(['OWNER','PRINCIPAL','BRANCH_ADMIN','BRANCH_ADMIN','COORDINATOR'])->isNotEmpty() && !empty($institutionIds)) {
            $managerCommand['is_manager'] = true;
            $taskBase = DB::table('tagore_tasks')->whereIn('institution_id', $institutionIds)->whereNotIn('status', ['completed','cancelled']);
            $stats['open_tasks'] = (clone $taskBase)->count();
            $stats['overdue_tasks'] = (clone $taskBase)->whereNotNull('due_at')->where('due_at','<',now())->count();

            $totalTasks = DB::table('tagore_tasks')->whereIn('institution_id', $institutionIds)->count();
            $completedTasks = DB::table('tagore_tasks')->whereIn('institution_id', $institutionIds)->where('status', 'completed')->count();
            $periodCreated = DB::table('tagore_tasks')->whereIn('institution_id', $institutionIds)->where('created_at', '>=', $analyticsStart)->count();
            $periodCompleted = DB::table('tagore_tasks')->whereIn('institution_id', $institutionIds)->where('status', 'completed')->whereNotNull('completed_at')->where('completed_at', '>=', $analyticsStart)->count();
            $managerCommand['analytics'] = [
                'days' => $analyticsDays,
                'start' => $analyticsStart,
                'created' => $periodCreated,
                'completed' => $periodCompleted,
                'net' => $periodCreated - $periodCompleted,
                'completion_rate' => $periodCreated > 0 ? round(($periodCompleted / $periodCreated) * 100, 1) : 0,
            ];

            $managerCommand['completion_rate'] = $totalTasks > 0 ? round(($completedTasks / $totalTasks) * 100, 1) : 0;

            $managerCommand['employee_performance'] = DB::table('users as u')
                ->joinSub(
                    DB::table('tagore_user_roles')
                        ->select('user_id')
                        ->whereIn('institution_id', $institutionIds)
                        ->where('status', 'active')
                        ->groupBy('user_id'),
                    'visible_staff',
                    'visible_staff.user_id',
                    '=',
                    'u.id'
                )
                ->leftJoin('tagore_tasks as t', function ($join) use ($institutionIds) {
                    $join->on('t.assigned_to', '=', 'u.id')->whereIn('t.institution_id', $institutionIds);
                })
                ->whereNotIn('u.usergroup_id', [6, 7])
                ->whereNull('u.deleted_at')
                ->select('u.id', 'u.name')
                ->selectRaw("SUM(CASE WHEN t.created_at >= ? THEN 1 ELSE 0 END) as assigned", [$analyticsStart])
                ->selectRaw("SUM(CASE WHEN t.status = 'completed' AND t.completed_at IS NOT NULL AND t.completed_at >= ? THEN 1 ELSE 0 END) as completed", [$analyticsStart])
                ->selectRaw("SUM(CASE WHEN t.status NOT IN ('completed','cancelled') AND t.due_at IS NOT NULL AND t.due_at < ? THEN 1 ELSE 0 END) as overdue", [now()])
                ->selectRaw("SUM(CASE WHEN t.status = 'blocked' THEN 1 ELSE 0 END) as blocked")
                ->selectRaw("SUM(CASE WHEN t.status IN ('open','in_progress','blocked') THEN 1 ELSE 0 END) as active")
                ->groupBy('u.id', 'u.name')
                ->orderByDesc('active')
                ->orderBy('u.name')
                ->limit(50)->get()
                ->map(function ($employee) {
                    $employee->completion_rate = (int) $employee->assigned > 0
                        ? round(((int) $employee->completed / (int) $employee->assigned) * 100, 1)
                        : 0;
                    return $employee;
                });

            $trendStart = $analyticsStart;
            $trendEnd = now()->endOfDay();
            $createdTrend = DB::table('tagore_tasks')
                ->whereIn('institution_id', $institutionIds)
                ->whereBetween('created_at', [$trendStart, $trendEnd])
                ->selectRaw('DATE(created_at) as day')
                ->selectRaw('COUNT(*) as total')
                ->groupBy('day')
                ->pluck('total', 'day');
            $completedTrend = DB::table('tagore_tasks')
                ->whereIn('institution_id', $institutionIds)
                ->whereBetween('completed_at', [$trendStart, $trendEnd])
                ->selectRaw('DATE(completed_at) as day')
                ->selectRaw('COUNT(*) as total')
                ->groupBy('day')
                ->pluck('total', 'day');
            $managerCommand['workload_trend'] = collect(range(0, $analyticsDays - 1))->map(function ($offset) use ($trendStart, $createdTrend, $completedTrend) {
                $day = $trendStart->copy()->addDays($offset)->format('Y-m-d');
                return (object) [
                    'day' => $day,
                    'created' => (int) ($createdTrend[$day] ?? 0),
                    'completed' => (int) ($completedTrend[$day] ?? 0),
                ];
            });
            $managerCommand['manager_followups'] = $managerCommand['employee_performance']
                ->filter(fn ($employee) => (int) $employee->blocked > 0 || (int) $employee->overdue > 0 || (int) $employee->active >= 8)
                ->map(function ($employee) {
                    $signals = [];
                    if ((int) $employee->blocked > 0) $signals[] = 'Blocked work';
                    if ((int) $employee->overdue > 0) $signals[] = 'Overdue work';
                    if ((int) $employee->active >= 8) $signals[] = '8+ active tasks';
                    $employee->follow_up = implode(' | ', $signals);
                    return $employee;
                })->values();

            $activeWorkloads = $managerCommand['employee_performance']->pluck('active')->map(fn ($value) => (int) $value);
            $managerCommand['workload_summary'] = [
                'staff_with_active_work' => $activeWorkloads->filter(fn ($value) => $value > 0)->count(),
                'average_active' => $activeWorkloads->isNotEmpty() ? round($activeWorkloads->avg(), 1) : 0,
                'max_active' => $activeWorkloads->max() ?? 0,
            ];

            $managerCommand['followups'] = DB::table('tagore_employee_reviews as r')
                ->join('users as e', 'e.id', '=', 'r.employee_id')
                ->join('users as m', 'm.id', '=', 'r.manager_id')
                ->leftJoin('tagore_tasks as t', 't.id', '=', 'r.task_id')
                ->whereIn('r.institution_id', $institutionIds)
                ->where('r.action_required', true)
                ->whereNull('r.completed_at')
                ->orderByRaw("CASE WHEN r.follow_up_at IS NULL THEN 2 WHEN r.follow_up_at < ? THEN 0 ELSE 1 END", [now()])
                ->orderBy('r.follow_up_at')
                ->limit(30)
                ->get(['r.id','r.employee_id','r.outcome','r.notes','r.follow_up_at','r.created_at','e.name as employee_name','m.name as manager_name','t.title as task_title'])
                ->map(function ($followup) {
                    $followup->state = $followup->follow_up_at && $followup->follow_up_at < now() ? 'overdue' : ($followup->follow_up_at ? 'due' : 'unscheduled');
                    return $followup;
                });

            $managerCommand['active_staff'] = DB::table('tagore_user_roles as ur')
                ->join('users as u', 'u.id', '=', 'ur.user_id')
                ->whereIn('ur.institution_id', $institutionIds)
                ->where('ur.status', 'active')
                ->whereNotIn('u.usergroup_id', [6, 7])
                ->whereNull('u.deleted_at')
                ->distinct('u.id')->count('u.id');

            $managerCommand['departments'] = DB::table('tagore_departments as d')
                ->leftJoin('tagore_tasks as t', function ($join) {
                    $join->on('t.department_id', '=', 'd.id')->whereNotIn('t.status', ['completed', 'cancelled']);
                })
                ->whereIn('d.institution_id', $institutionIds)
                ->where('d.status', 'active')
                ->groupBy('d.id', 'd.name')
                ->select('d.id', 'd.name')
                ->selectRaw('COUNT(t.id) as active')
                ->selectRaw("SUM(CASE WHEN t.due_at IS NOT NULL AND t.due_at < ? THEN 1 ELSE 0 END) as overdue", [now()])
                ->selectRaw("SUM(CASE WHEN t.status = 'blocked' THEN 1 ELSE 0 END) as blocked")
                ->orderByDesc('active')
                ->limit(12)->get();

            $managerCommand['action_items'] = DB::table('tagore_tasks as t')
                ->leftJoin('users as u', 'u.id', '=', 't.assigned_to')
                ->leftJoin('tagore_departments as d', 'd.id', '=', 't.department_id')
                ->whereIn('t.institution_id', $institutionIds)
                ->whereNotIn('t.status', ['completed', 'cancelled'])
                ->where(function ($q) {
                    $q->where('t.status', 'blocked')
                      ->orWhere(function ($q) {
                          $q->whereNotNull('t.due_at')->where('t.due_at', '<', now());
                      })
                      ->orWhere(function ($q) {
                          $q->whereNotNull('t.due_at')->whereBetween('t.due_at', [now(), now()->addDay()]);
                      })
                      ->orWhere('t.assigned_to', null);
                })
                ->select('t.id', 't.title', 't.status', 't.priority', 't.progress', 't.due_at',
                    'u.name as assignee', 'd.name as department')
                ->orderByRaw("case when t.status='blocked' then 0 when t.due_at < ? then 1 when t.assigned_to is null then 2 else 3 end", [now()])
                ->orderBy('t.due_at')
                ->limit(15)->get();
        } elseif (!$isParent && $roles->intersect(['TEACHER','ACCOUNTS'])->isNotEmpty() && !empty($institutionIds)) {
            $taskBase = DB::table('tagore_tasks')->whereIn('institution_id', $institutionIds)->whereNotIn('status', ['completed','cancelled'])
                ->where(fn($q)=>$q->where('assigned_to',$userId)->orWhere('created_by',$userId));
            $stats['open_tasks'] = (clone $taskBase)->count();
            $stats['overdue_tasks'] = (clone $taskBase)->whereNotNull('due_at')->where('due_at','<',now())->count();
        } else {
            $stats['open_tasks'] = 0;
            $stats['overdue_tasks'] = 0;
        }
        // Compact school command-centre panels. All queries are institution-scoped;
        // teacher views are narrowed to their assigned classes and timetable.
        $dashboardPanels = [
            'class_attendance' => collect(),
            'due_students' => collect(),
            'today_timetable' => collect(),
            'upcoming_events' => collect(),
            'active_trips' => collect(),
            'recent_activity' => collect(),
        ];
        if (!$isParent && !$isStudent && $roles->intersect(['OWNER', 'PRINCIPAL', 'BRANCH_ADMIN', 'COORDINATOR', 'TEACHER'])->isNotEmpty() && $institutionIds->isNotEmpty()) {
            // Build the activity feed only from data the current role may already view.
            $activityItems = collect();
            if ($erp['can_view_finance']) {
                $activityItems = $activityItems->concat(
                    DB::table('tagore_payments as p')
                        ->join('users as student', 'student.id', '=', 'p.student_id')
                        ->join('tagore_institutions as i', 'i.id', '=', 'p.institution_id')
                        ->whereIn('p.institution_id', $institutionIds)->where('p.status', 'success')
                        ->whereNotNull('p.paid_at')->orderByDesc('p.paid_at')->limit(6)
                        ->get(['p.amount', 'p.paid_at', 'student.name as student_name', 'i.display_name as institution'])
                        ->map(fn ($row) => (object) [
                            'event_type' => 'Fee collection', 'occurred_at' => $row->paid_at,
                            'institution' => $row->institution, 'actor' => $row->student_name,
                            'summary' => '₹' . number_format((float) $row->amount, 2) . ' received',
                        ])
                );
            }
            if ($erp['can_view_admissions']) {
                $activityItems = $activityItems->concat(
                    DB::table('tagore_admission_leads as l')
                        ->join('tagore_institutions as i', 'i.id', '=', 'l.institution_id')
                        ->whereIn('l.institution_id', $institutionIds)->whereNull('l.deleted_at')
                        ->orderByDesc('l.created_at')->limit(6)
                        ->get(['l.id', 'l.status', 'l.created_at', 'i.display_name as institution'])
                        ->map(fn ($row) => (object) [
                            'event_type' => 'Admission enquiry', 'occurred_at' => $row->created_at,
                            'institution' => $row->institution, 'actor' => 'Admissions',
                            'summary' => 'Lead #' . $row->id . ' · ' . ucfirst(str_replace('_', ' ', $row->status)),
                        ])
                );
            }
            if ($roles->intersect(['OWNER', 'PRINCIPAL', 'BRANCH_ADMIN', 'COORDINATOR'])->isNotEmpty()) {
                $activityItems = $activityItems->concat(
                    DB::table('tagore_operational_audit_events as e')
                        ->join('tagore_operational_audit_instances as ai', 'ai.id', '=', 'e.instance_id')
                        ->join('tagore_institutions as i', 'i.id', '=', 'ai.institution_id')
                        ->leftJoin('users as u', 'u.id', '=', 'e.actor_user_id')
                        ->whereIn('ai.institution_id', $institutionIds)->orderByDesc('e.occurred_at')->limit(6)
                        ->get(['e.event_type', 'e.occurred_at', 'ai.template_code', 'i.display_name as institution', 'u.name as actor'])
                        ->map(fn ($row) => (object) [
                            'event_type' => ucwords(str_replace('_', ' ', $row->event_type)),
                            'occurred_at' => $row->occurred_at, 'institution' => $row->institution,
                            'actor' => $row->actor ?: 'System', 'summary' => $row->template_code ?: 'Operational control check',
                        ])
                );
            }
            $dashboardPanels['recent_activity'] = $activityItems->sortByDesc('occurred_at')->take(6)->values();

            $classAttendanceQuery = DB::table('attendances as a')
                ->leftJoin('standards_link as sl', 'sl.id', '=', 'a.standardLink_id')
                ->leftJoin('standards as st', 'st.id', '=', 'sl.standard_id')
                ->leftJoin('sections as sec', 'sec.id', '=', 'sl.section_id')
                ->whereIn('a.school_id', $schoolIds)->whereDate('a.date', today())->whereNull('a.deleted_at');
            if ($roles->contains('TEACHER') && $roles->intersect(['OWNER', 'PRINCIPAL', 'BRANCH_ADMIN', 'COORDINATOR'])->isEmpty()) {
                $assignedStandards = DB::table('class_teacher_links')->whereIn('school_id', $schoolIds)
                    ->where('teacher_id', $userId)->where('status', 1)->whereNull('deleted_at')->pluck('standardLink_id');
                $classAttendanceQuery->whereIn('a.standardLink_id', $assignedStandards);
            }
            $dashboardPanels['class_attendance'] = $classAttendanceQuery
                ->groupBy('sl.id', 'st.name', 'sec.name')
                ->select('sl.id as standard_link_id', 'st.name as class_name', 'sec.name as section_name')
                ->selectRaw('COUNT(*) as total')
                ->selectRaw('SUM(CASE WHEN a.status = 1 THEN 1 ELSE 0 END) as present')
                ->selectRaw('SUM(CASE WHEN a.status = 0 THEN 1 ELSE 0 END) as absent')
                ->orderBy('st.name')->orderBy('sec.name')->limit(12)->get();

            if ($erp['can_view_finance']) {
                $latestAcademic = DB::table('student_academics as sa')
                    ->selectRaw('MAX(sa.id) as id, sa.user_id, sa.school_id')
                    ->whereNull('sa.deleted_at')->groupBy('sa.user_id', 'sa.school_id');
                $dashboardPanels['due_students'] = DB::table('tagore_fee_obligations as o')
                    ->join('users as u', 'u.id', '=', 'o.student_id')
                    ->leftJoinSub($latestAcademic, 'latest_sa', function ($join) {
                        $join->on('latest_sa.user_id', '=', 'u.id')->on('latest_sa.school_id', '=', 'u.school_id');
                    })
                    ->leftJoin('student_academics as sa', 'sa.id', '=', 'latest_sa.id')
                    ->leftJoin('standards_link as sl', 'sl.id', '=', 'sa.standardLink_id')
                    ->leftJoin('standards as st', 'st.id', '=', 'sl.standard_id')
                    ->leftJoin('sections as sec', 'sec.id', '=', 'sl.section_id')
                    ->whereIn('o.institution_id', $institutionIds)->where('o.outstanding_amount', '>', 0)
                    ->whereIn('o.status', ['pending', 'partial', 'overdue'])->whereNull('u.deleted_at')
                    ->groupBy('u.id', 'u.name', 'u.registration_number', 'st.name', 'sec.name')
                    ->select('u.id as student_id', 'u.name as student_name', 'u.registration_number', 'st.name as class_name', 'sec.name as section_name')
                    ->selectRaw('SUM(o.outstanding_amount) as outstanding')
                    ->orderByDesc('outstanding')->limit(8)->get();
            }

            $dashboardPanels['today_timetable'] = DB::table('tagore_timetable_slots as slot')
                ->join('standards_link as sl', 'sl.id', '=', 'slot.standard_link_id')
                ->join('standards as st', 'st.id', '=', 'sl.standard_id')
                ->leftJoin('sections as sec', 'sec.id', '=', 'sl.section_id')
                ->leftJoin('subjects as sub', 'sub.id', '=', 'slot.subject_id')
                ->leftJoin('users as teacher', 'teacher.id', '=', 'slot.teacher_id')
                ->whereIn('slot.institution_id', $institutionIds)->where('slot.status', 'active')
                ->where('slot.day_of_week', now()->dayOfWeekIso)
                ->when($roles->contains('TEACHER') && $roles->intersect(['OWNER', 'PRINCIPAL', 'BRANCH_ADMIN', 'COORDINATOR'])->isEmpty(), fn ($q) => $q->where('slot.teacher_id', $userId))
                ->orderBy('slot.starts_at')->limit(10)
                ->get(['slot.id', 'slot.starts_at', 'slot.ends_at', 'slot.room', 'st.name as class_name', 'sec.name as section_name', 'sub.name as subject_name', 'teacher.name as teacher_name']);

            $dashboardPanels['upcoming_events'] = DB::table('events')
                ->whereIn('school_id', $schoolIds)->where('status', 'active')->whereNull('deleted_at')
                ->whereNotNull('start_date')->where('start_date', '>=', now()->startOfDay())
                ->orderBy('start_date')->limit(6)->get(['id', 'title', 'category', 'start_date', 'end_date', 'location']);

            if ($roles->intersect(['OWNER', 'PRINCIPAL', 'TRANSPORT', 'TRANSPORT_INCHARGE'])->isNotEmpty()) {
                $dashboardPanels['active_trips'] = DB::table('tagore_transport_trips as t')
                    ->join('tagore_transport_routes as r', 'r.id', '=', 't.route_id')
                    ->join('tagore_transport_vehicles as v', 'v.id', '=', 't.vehicle_id')
                    ->whereIn('t.institution_id', $institutionIds)->where('t.status', 'active')
                    ->orderByDesc('t.started_at')->limit(6)
                    ->get(['t.id', 't.started_at', 'r.name as route_name', 'v.registration_no', 'v.vehicle_type']);
            }
        }


        // School updates are separate from audit/security logs: never mix login events into this feed.
        $feedSchoolIds = $isParent
            ? DB::table('users')->whereIn('id', $studentIds)->whereNull('deleted_at')->pluck('school_id')
            : ($isStudent
                ? DB::table('users')->where('id', $userId)->whereNull('deleted_at')->pluck('school_id')
                : DB::table('tagore_institutions')->whereIn('id', $institutionIds)->where('status', 'active')->whereNull('deleted_at')->pluck('school_id'));
        $feedAcademicYearIds = DB::table('academic_years')->whereIn('school_id', $feedSchoolIds)
            ->where('status', 1)->whereNull('deleted_at')->pluck('id');
        $feedStandardIds = collect();
        $restrictFeedAudience = $isParent || $isStudent;
        if ($isParent || $isStudent) {
            $feedStudentIds = $isParent ? $studentIds : collect([$userId]);
            $feedStandardIds = DB::table('student_academics')->whereIn('user_id', $feedStudentIds)
                ->whereIn('school_id', $feedSchoolIds)->whereIn('academic_year_id', $feedAcademicYearIds)
                ->whereNull('deleted_at')->pluck('standardLink_id')->filter()->unique()->values();
        } elseif ($roles->contains('TEACHER') && $roles->intersect(['OWNER', 'PRINCIPAL', 'BRANCH_ADMIN', 'COORDINATOR'])->isEmpty()) {
            $restrictFeedAudience = true;
            $feedStandardIds = DB::table('class_teacher_links')->whereIn('school_id', $feedSchoolIds)
                ->where('teacher_id', $userId)->where('status', 1)->whereNull('deleted_at')
                ->pluck('standardLink_id')->filter()->unique()->values();
        }
        $dashboardPanels['live_feed'] = LiveFeedService::forSchools($feedSchoolIds, $feedStandardIds, $restrictFeedAudience, 10, $isParent ? route('tagore.parent.dashboard') : route('tagore.dashboard'), $feedAcademicYearIds, $roles->contains('TEACHER') && !$isParent && !$isStudent, $institutionIds);

        return view('tagore.dashboard', compact('roles', 'children', 'stats', 'erp', 'institutions', 'managerCommand', 'analyticsDays', 'ownerConsole', 'driverRecord', 'globalOwner', 'dashboardPanels'));
    }


    public function departmentProfile(Request $request, int $departmentId): View
    {
        $userId = (int) $request->user()->id;
        $roles = $this->roles($userId);
        abort_unless($roles->intersect(['OWNER', 'PRINCIPAL', 'BRANCH_ADMIN', 'COORDINATOR', 'ACCOUNTS'])->isNotEmpty(), 403);

        $analyticsDays = (int) $request->input('period', 7);
        if (!in_array($analyticsDays, [7, 30, 90], true)) $analyticsDays = 7;
        $analyticsStart = now()->subDays($analyticsDays - 1)->startOfDay();

        $institutionIds = $this->institutionIdsForUser(
            $request, $roles, $this->hasGlobalRoleAssignment($userId, 'OWNER')
        );

        $department = DB::table('tagore_departments as d')
            ->join('tagore_institutions as i', 'i.id', '=', 'd.institution_id')
            ->where('d.id', $departmentId)->where('d.status', 'active')->whereIn('d.institution_id', $institutionIds)
            ->where('i.status', 'active')->whereNull('i.deleted_at')
            ->first(['d.id','d.name','d.code','d.institution_id','i.display_name as institution']);
        abort_unless($department, 404);

        $taskQuery = DB::table('tagore_tasks')->where('department_id', $departmentId)->where('institution_id', $department->institution_id);
        $total = (clone $taskQuery)->count();
        $completed = (clone $taskQuery)->where('status', 'completed')->count();
        $stats = [
            'assigned'=>$total, 'active'=>(clone $taskQuery)->whereIn('status',['open','in_progress','blocked'])->count(),
            'completed'=>$completed, 'overdue'=>(clone $taskQuery)->whereNotIn('status',['completed','cancelled'])->whereNotNull('due_at')->where('due_at','<',now())->count(),
            'blocked'=>(clone $taskQuery)->where('status','blocked')->count(),
            'completion_rate'=>$total ? round(($completed/$total)*100,1) : 0,
        ];

        $periodStats = [
            'created'=>(clone $taskQuery)->where('created_at','>=',$analyticsStart)->count(),
            'completed'=>(clone $taskQuery)->where('completed_at','>=',$analyticsStart)->whereNotNull('completed_at')->count(),
        ];
        $periodStats['net']=$periodStats['created']-$periodStats['completed'];
        $periodStats['completion_rate']=$periodStats['created'] ? round(($periodStats['completed']/$periodStats['created'])*100,1) : 0;

        $employees = DB::table('tagore_user_departments as ud')
            ->join('users as u','u.id','=','ud.user_id')
            ->leftJoin('tagore_tasks as t',function($join) use($departmentId,$department){
                $join->on('t.assigned_to','=','u.id')->where('t.department_id','=',$departmentId)->where('t.institution_id','=',$department->institution_id);
            })
            ->where('ud.department_id',$departmentId)->where('ud.status','active')->whereNull('u.deleted_at')
            ->groupBy('u.id','u.name','ud.designation')->select('u.id','u.name','ud.designation')
            ->selectRaw('SUM(CASE WHEN t.created_at >= ? THEN 1 ELSE 0 END) as period_created',[$analyticsStart])
            ->selectRaw("SUM(CASE WHEN t.completed_at IS NOT NULL AND t.completed_at >= ? AND t.status='completed' THEN 1 ELSE 0 END) as period_completed",[$analyticsStart])
            ->selectRaw("SUM(CASE WHEN t.status IN ('open','in_progress','blocked') THEN 1 ELSE 0 END) as active")
            ->selectRaw("SUM(CASE WHEN t.status NOT IN ('completed','cancelled') AND t.due_at IS NOT NULL AND t.due_at < ? THEN 1 ELSE 0 END) as overdue",[now()])
            ->selectRaw("SUM(CASE WHEN t.status='blocked' THEN 1 ELSE 0 END) as blocked")
            ->orderByDesc('active')->orderBy('u.name')->get()->map(function($e){
                $e->period_completion_rate=(int)$e->period_created>0?round(((int)$e->period_completed/(int)$e->period_created)*100,1):0; return $e;
            });

        $employeeIds=$employees->pluck('id')->all() ?: [0];
        $followups=DB::table('tagore_employee_reviews as r')->join('users as e','e.id','=','r.employee_id')->leftJoin('tagore_tasks as t','t.id','=','r.task_id')
            ->where('r.institution_id',$department->institution_id)->whereNull('r.completed_at')->where('r.action_required',true)
            ->whereIn('r.employee_id',$employeeIds)->orderBy('r.follow_up_at')->limit(30)
            ->get(['r.id','r.outcome','r.notes','r.follow_up_at','e.name as employee_name','t.title as task_title']);

        $trendStart=$analyticsStart;
        $createdTrend=(clone $taskQuery)->whereBetween('created_at',[$trendStart,now()->endOfDay()])->selectRaw('DATE(created_at) day')->selectRaw('COUNT(*) total')->groupBy('day')->pluck('total','day');
        $completedTrend=(clone $taskQuery)->whereBetween('completed_at',[$trendStart,now()->endOfDay()])->selectRaw('DATE(completed_at) day')->selectRaw('COUNT(*) total')->groupBy('day')->pluck('total','day');
        $trend=collect(range(0,$analyticsDays-1))->map(function($offset) use($trendStart,$createdTrend,$completedTrend){
            $day=$trendStart->copy()->addDays($offset)->format('Y-m-d');
            return (object)['day'=>$day,'created'=>(int)($createdTrend[$day]??0),'completed'=>(int)($completedTrend[$day]??0)];
        });

        return view('tagore.departments.profile',compact('department','stats','periodStats','employees','followups','trend','analyticsDays'));
    }

    /**
     * Staff-facing student directory, scoped to the institutions and classes
     * the signed-in role is authorised to inspect.
     */
    public function students(Request $request): View
    {
        $userId = (int) $request->user()->id;
        $roles = $this->roles($userId);
        if ((int) $request->user()->usergroup_id === 7 && !$roles->contains('PARENT')) $roles->push('PARENT');
        if ((int) $request->user()->usergroup_id === 6 && !$roles->contains('STUDENT')) $roles->push('STUDENT');

        $directoryRoles = ['OWNER', 'PRINCIPAL', 'BRANCH_ADMIN', 'COORDINATOR', 'TEACHER', 'ACCOUNTS', 'CASHIER'];
        abort_unless($roles->intersect($directoryRoles)->isNotEmpty(), 403);

        $globalOwner = $this->hasGlobalRoleAssignment($userId, 'OWNER');
        $institutionIds = $this->institutionIdsForUser($request, $roles, $globalOwner);
        abort_unless($institutionIds->isNotEmpty(), 403, 'No active institution is assigned to this account.');

        $institutions = DB::table('tagore_institutions as i')
            ->join('schools as s', 's.id', '=', 'i.school_id')
            ->whereIn('i.id', $institutionIds)->where('i.status', 'active')->whereNull('i.deleted_at')
            ->orderBy('i.display_name')->get(['i.id', 'i.school_id', 'i.display_name']);
        $schoolIds = $institutions->pluck('school_id')->unique()->values();

        $assignedStandardIds = collect();
        if ($roles->contains('TEACHER') && $roles->intersect(['OWNER', 'PRINCIPAL', 'BRANCH_ADMIN', 'COORDINATOR'])->isEmpty()) {
            $assignedStandardIds = DB::table('class_teacher_links')
                ->whereIn('school_id', $schoolIds)->where('teacher_id', $userId)
                ->where('status', 1)->whereNull('deleted_at')->pluck('standardLink_id')->unique()->values();
        }

        $institutionBySchool = DB::table('tagore_institutions')
            ->whereIn('id', $institutionIds)->where('status', 'active')->whereNull('deleted_at')
            ->selectRaw('school_id, MIN(id) as institution_id')->groupBy('school_id');

        $latestAcademic = DB::table('student_academics')->whereNull('deleted_at')
            ->selectRaw('user_id, MAX(id) as academic_id')->groupBy('user_id');

        $feeTotals = DB::table('tagore_fee_obligations')->whereIn('institution_id', $institutionIds)
            ->groupBy('student_id')->selectRaw('student_id, SUM(net_amount) as assigned, SUM(paid_amount) as paid, SUM(outstanding_amount) as outstanding');

        $parentTotals = DB::table('tagore_parent_students')->where('status', 'active')
            ->groupBy('student_id')->selectRaw('student_id, COUNT(DISTINCT parent_user_id) as parent_count');

        $baseQuery = DB::table('users as u')
            ->joinSub($institutionBySchool, 'scope', fn ($join) => $join->on('scope.school_id', '=', 'u.school_id'))
            ->join('tagore_institutions as i', 'i.id', '=', 'scope.institution_id')
            ->leftJoinSub($latestAcademic, 'latest_sa', fn ($join) => $join->on('latest_sa.user_id', '=', 'u.id'))
            ->leftJoin('student_academics as sa', 'sa.id', '=', 'latest_sa.academic_id')
            ->leftJoin('standards_link as sl', function ($join) {
                $join->on('sl.id', '=', 'sa.standardLink_id')->whereNull('sl.deleted_at');
            })
            ->leftJoin('standards as st', 'st.id', '=', 'sl.standard_id')
            ->leftJoin('sections as sec', 'sec.id', '=', 'sl.section_id')
            ->leftJoinSub($feeTotals, 'fee_totals', fn ($join) => $join->on('fee_totals.student_id', '=', 'u.id'))
            ->leftJoinSub($parentTotals, 'parent_totals', fn ($join) => $join->on('parent_totals.student_id', '=', 'u.id'))
            ->where('u.usergroup_id', 6)->where('u.status', 'active')->whereNull('u.deleted_at')
            ->where('i.status', 'active')->whereNull('i.deleted_at');

        if ($roles->contains('TEACHER') && $roles->intersect(['OWNER', 'PRINCIPAL', 'BRANCH_ADMIN', 'COORDINATOR'])->isEmpty()) {
            $baseQuery->whereIn('sa.standardLink_id', $assignedStandardIds);
        }

        $classesQuery = DB::table('standards_link as sl')
            ->join('standards as st', 'st.id', '=', 'sl.standard_id')
            ->leftJoin('sections as sec', 'sec.id', '=', 'sl.section_id')
            ->whereIn('sl.school_id', $schoolIds)->where('sl.status', 1)->whereNull('sl.deleted_at')
            ->orderBy('st.order')->orderBy('sec.name');
        if ($roles->contains('TEACHER') && $roles->intersect(['OWNER', 'PRINCIPAL', 'BRANCH_ADMIN', 'COORDINATOR'])->isEmpty()) {
            $classesQuery->whereIn('sl.id', $assignedStandardIds);
        }
        $classes = $classesQuery->get(['sl.id', 'st.name as class_name', 'sec.name as section_name']);

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'institution_id' => $request->query('institution_id', ''),
            'class_id' => $request->query('class_id', ''),
        ];
        if ($filters['institution_id'] !== '') {
            abort_unless($institutions->contains(fn ($institution) => (int) $institution->id === (int) $filters['institution_id']), 403);
            $baseQuery->where('i.id', (int) $filters['institution_id']);
        }
        if ($filters['class_id'] !== '') {
            abort_unless($classes->contains(fn ($class) => (int) $class->id === (int) $filters['class_id']), 403);
            $baseQuery->where('sa.standardLink_id', (int) $filters['class_id']);
        }
        if ($filters['q'] !== '') {
            $term = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']) . '%';
            $baseQuery->where(function ($query) use ($term) {
                $query->where('u.name', 'like', $term)
                    ->orWhere('u.registration_number', 'like', $term)
                    ->orWhere('u.mobile_no', 'like', $term)
                    ->orWhere('u.email', 'like', $term);
            });
        }

        $summary = [
            'students' => (clone $baseQuery)->count(),
            'with_dues' => (clone $baseQuery)->where('fee_totals.outstanding', '>', 0)->count(),
            'assigned' => round((float) (clone $baseQuery)->sum('fee_totals.assigned'), 2),
            'paid' => round((float) (clone $baseQuery)->sum('fee_totals.paid'), 2),
            'outstanding' => round((float) (clone $baseQuery)->sum('fee_totals.outstanding'), 2),
        ];

        $students = (clone $baseQuery)
            ->orderBy('u.name')
            ->select([
                'u.id', 'u.name', 'u.registration_number', 'u.mobile_no', 'u.email',
                'i.display_name as institution', 'st.name as class_name', 'sec.name as section_name',
                'sa.roll_number', 'sa.siblings_count',
                'fee_totals.assigned', 'fee_totals.paid', 'fee_totals.outstanding', 'parent_totals.parent_count',
            ])
            ->selectSub(DB::table('tagore_parent_students as ps')
                ->join('users as p', 'p.id', '=', 'ps.parent_user_id')
                ->whereColumn('ps.student_id', 'u.id')->where('ps.status', 'active')->whereNull('p.deleted_at')
                ->orderByDesc('ps.is_primary')->orderBy('p.name')->limit(1)->select('p.name'), 'parent_name')
            ->selectSub(DB::table('tagore_parent_students as ps')
                ->join('users as p', 'p.id', '=', 'ps.parent_user_id')
                ->whereColumn('ps.student_id', 'u.id')->where('ps.status', 'active')->whereNull('p.deleted_at')
                ->orderByDesc('ps.is_primary')->orderBy('p.name')->limit(1)->select('p.mobile_no'), 'parent_phone')
            ->paginate(25)->withQueryString();

        return view('tagore.students.index', compact('roles', 'institutions', 'classes', 'students', 'summary', 'filters'));
    }

    public function child(Request $request, int $studentId): View
    {
        [$roles, $student, $isParent] = $this->studentProfileContext($request, $studentId);
        $parents = DB::table('tagore_parent_students as ps')
            ->join('users as p', 'p.id', '=', 'ps.parent_user_id')
            ->where('ps.student_id', $studentId)->where('ps.status', 'active')->whereNull('p.deleted_at')
            ->orderBy('p.name')->get(['p.id', 'p.name', 'p.mobile_no', 'p.email']);
        $fees = DB::table('tagore_fee_obligations')->where('student_id', $studentId)->orderByDesc('due_date')->get();
        $attendance = DB::table('attendances')->where('user_id', $studentId)
            ->selectRaw("count(*) as total, sum(case when status = 1 then 1 else 0 end) as present")->first();
        $attendancePercent = ($attendance && (int) $attendance->total > 0)
            ? round(((int) $attendance->present / (int) $attendance->total) * 100, 1) : null;
        $results = DB::table('tagore_results')->where('student_id', $studentId)->where('status', 'published')
            ->orderBy('exam_name')->orderBy('subject')->get();
        $feedback = DB::table('tagore_feedback as f')->leftJoin('tagore_feedback_categories as c', 'c.id', '=', 'f.category_id')
            ->where('f.student_id', $studentId)->orderByDesc('f.created_at')->get(['f.*', 'c.name as category_name']);

        $homework = DB::table('homeworks as h')
            ->join('student_academics as sa', function ($join) use ($studentId) {
                $join->on('sa.school_id', '=', 'h.school_id')->on('sa.academic_year_id', '=', 'h.academic_year_id')
                    ->on('sa.standardLink_id', '=', 'h.standardLink_id')->where('sa.user_id', $studentId)->whereNull('sa.deleted_at');
            })
            ->join('academic_years as ay', 'ay.id', '=', 'h.academic_year_id')
            ->leftJoin('student_homework as sh', function ($join) use ($studentId) {
                $join->on('sh.homework_id', '=', 'h.id')->where('sh.user_id', $studentId)->whereNull('sh.deleted_at');
            })
            ->leftJoin('subjects as subject', 'subject.id', '=', 'h.subject_id')
            ->where('h.school_id', $student->school_id)->where('h.status', 'publish')->whereNull('h.deleted_at')
            ->where('ay.status', 1)->whereNull('ay.deleted_at')->orderByDesc('h.date')->limit(20)
            ->get(['h.id', 'h.description', 'h.date', 'h.submission_date', 'h.max_marks',
                'subject.name as subject_name', 'sh.id as submission_id', 'sh.submitted_on',
                'sh.status as submission_status', 'sh.marks_obtained', 'sh.feedback as teacher_feedback',
                'sh.comments as student_comment', 'sh.attempt_number']);

        $documents = DB::table('tagore_document_records')->where('institution_id', $student->institution_id)
            ->where('owner_id', $studentId)->where('status', 'active')->orderByDesc('updated_at')->limit(100)
            ->get(['id', 'owner_type', 'title', 'document_type', 'version', 'access_json', 'updated_at'])
            ->filter(function ($document) use ($roles) {
                $access = json_decode((string) $document->access_json, true) ?: [];
                return empty($access['roles']) || $roles->intersect((array) $access['roles'])->isNotEmpty();
            })->values();

        $lifecycleActions = DB::table('tagore_student_lifecycle_actions as a')
            ->leftJoin('users as actor', 'actor.id', '=', 'a.performed_by')
            ->where('a.student_id', $studentId)->where('a.institution_id', $student->institution_id)
            ->orderByDesc('a.created_at')->limit(30)
            ->get(['a.id', 'a.action_type', 'a.effective_on', 'a.reason', 'a.metadata_json', 'a.created_at', 'actor.name as actor_name']);
        $lifecycleEvents = DB::table('tagore_student_lifecycle_events')->where('student_id', $studentId)
            ->where('institution_id', $student->institution_id)->orderByDesc('created_at')->limit(30)->get();

        $hostelAllocation = DB::table('tagore_hostel_allocations as a')
            ->join('tagore_hostel_rooms as r', 'r.id', '=', 'a.room_id')
            ->where('a.student_id', $studentId)->where('a.status', 'active')->orderByDesc('a.check_in')
            ->first(['a.bed_no', 'a.check_in', 'r.hostel_name', 'r.room_no', 'r.institution_id']);
        $hostelRollCalls = DB::table('tagore_hostel_roll_calls')->where('student_id', $studentId)
            ->orderByDesc('attendance_date')->orderByDesc('session')->limit(10)->get();
        $hostelOutpasses = DB::table('tagore_hostel_outpasses')->where('student_id', $studentId)
            ->orderByDesc('created_at')->limit(10)->get();
        $emergencyContacts = DB::table('tagore_student_emergency_contacts')->where('institution_id', $student->institution_id)
            ->where('student_id', $studentId)->where('status', 'active')->orderBy('priority')->orderBy('contact_name')->get();

        // Health information is private: expose it only to the student, linked parent,
        // and designated institution leadership/boarding-health roles.
        $healthViewerRoles = ['OWNER', 'PRINCIPAL', 'BRANCH_ADMIN', 'COORDINATOR', 'HOSTEL_SUPERINTENDENT', 'WARDEN', 'HEALTH_OFFICER', 'NURSE', 'PARENT', 'STUDENT'];
        $isStudentViewer = (int) $request->user()->usergroup_id === 6 || $roles->contains('STUDENT');
        $canViewHealth = $isParent || $isStudentViewer || $roles->intersect(array_diff($healthViewerRoles, ['PARENT', 'STUDENT']))->isNotEmpty();
        $canManageHealth = $roles->intersect(['OWNER', 'PRINCIPAL', 'BRANCH_ADMIN', 'COORDINATOR', 'HOSTEL_SUPERINTENDENT', 'WARDEN', 'HEALTH_OFFICER', 'NURSE'])->isNotEmpty();
        $healthRecords = $canViewHealth
            ? DB::table('tagore_student_health_records')->where('institution_id', $student->institution_id)
                ->where('student_id', $studentId)->orderByDesc('measured_on')->orderByDesc('id')->limit(50)->get()
            : collect();

        return view('tagore.child', compact(
            'student', 'parents', 'fees', 'attendance', 'attendancePercent', 'results', 'feedback', 'roles',
            'homework', 'documents', 'lifecycleActions', 'lifecycleEvents', 'hostelAllocation',
            'hostelRollCalls', 'hostelOutpasses', 'emergencyContacts', 'healthRecords', 'canViewHealth', 'canManageHealth'
        ));
    }

    public function submitFeedback(Request $request, int $studentId)
    {
        $userId = (int) $request->user()->id;
        abort_unless(DB::table('tagore_parent_students')->where('parent_user_id', $userId)->where('student_id', $studentId)->where('status', 'active')->exists(), 403);
        $data = $request->validate(['subject' => ['required', 'string', 'max:150'], 'message' => ['required', 'string', 'max:5000'], 'category_id' => ['nullable', 'integer', 'exists:tagore_feedback_categories,id']]);
        $institutionId = DB::table('tagore_institutions as i')->join('users as u', 'u.school_id', '=', 'i.school_id')->where('u.id', $studentId)->value('i.id');
        abort_unless($institutionId, 422);
        DB::table('tagore_feedback')->insert(['institution_id' => $institutionId, 'submitted_by' => $userId, 'student_id' => $studentId, 'category_id' => $data['category_id'] ?? null, 'subject' => $data['subject'], 'message' => $data['message'], 'priority' => 'normal', 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        return back()->with('success', 'Feedback submitted successfully.');
    }

    public function storeEmergencyContact(Request $request, int $studentId)
    {
        [$roles, $student, $isParent, $isStaff] = $this->studentProfileContext($request, $studentId);
        abort_unless($isParent || $isStaff || $roles->contains('STUDENT'), 403);
        $data = $request->validate([
            'contact_name' => ['required', 'string', 'max:150'],
            'relationship' => ['required', 'string', 'max:50'],
            'phone' => ['required', 'string', 'max:30', 'regex:/^[+0-9() .-]{7,30}$/'],
            'alternate_phone' => ['nullable', 'string', 'max:30', 'regex:/^[+0-9() .-]{7,30}$/'],
            'email' => ['nullable', 'email', 'max:190'],
            'priority' => ['required', 'integer', 'between:1,5'],
            'can_pickup' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);
        abort_unless($student->institution_id, 422, 'Student is not mapped to an active institution.');
        abort_if(DB::table('tagore_student_emergency_contacts')->where('institution_id', $student->institution_id)
            ->where('student_id', $studentId)->where('phone', trim($data['phone']))->where('status', 'active')->exists(),
            422, 'This emergency contact is already registered for the student.');
        DB::table('tagore_student_emergency_contacts')->insert([
            'institution_id' => $student->institution_id, 'student_id' => $studentId,
            'contact_name' => trim($data['contact_name']), 'relationship' => trim($data['relationship']),
            'phone' => trim($data['phone']), 'alternate_phone' => isset($data['alternate_phone']) ? trim($data['alternate_phone']) : null,
            'email' => $data['email'] ?? null, 'priority' => $data['priority'],
            'can_pickup' => (bool) ($data['can_pickup'] ?? false), 'notes' => $data['notes'] ?? null,
            'status' => 'active', 'created_by' => $request->user()->id, 'updated_by' => $request->user()->id,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        return back()->with('success', 'Emergency contact saved to the student record.');
    }

    public function deleteEmergencyContact(Request $request, int $studentId, int $contactId)
    {
        [$roles, $student, $isParent, $isStaff] = $this->studentProfileContext($request, $studentId);
        abort_unless($isParent || $isStaff || $roles->contains('STUDENT'), 403);
        $contact = DB::table('tagore_student_emergency_contacts')->where('id', $contactId)
            ->where('institution_id', $student->institution_id)->where('student_id', $studentId)
            ->where('status', 'active')->first();
        abort_unless($contact, 404);
        DB::table('tagore_student_emergency_contacts')->where('id', $contactId)->update([
            'status' => 'inactive', 'updated_by' => $request->user()->id, 'updated_at' => now(),
        ]);
        return back()->with('success', 'Emergency contact deactivated. The record remains in the audit history.');
    }

    public function storeHealthRecord(Request $request, int $studentId)
    {
        [$roles, $student] = $this->studentProfileContext($request, $studentId);
        $healthManagers = ['OWNER', 'PRINCIPAL', 'BRANCH_ADMIN', 'COORDINATOR', 'HOSTEL_SUPERINTENDENT', 'WARDEN', 'HEALTH_OFFICER', 'NURSE'];
        abort_unless($roles->intersect($healthManagers)->isNotEmpty(), 403);

        $data = $request->validate([
            'measured_on' => ['required', 'date', 'before_or_equal:today'],
            'height_cm' => ['nullable', 'numeric', 'between:30,250'],
            'weight_kg' => ['nullable', 'numeric', 'between:1,300'],
            'vision_left' => ['nullable', 'string', 'max:40'],
            'vision_right' => ['nullable', 'string', 'max:40'],
            'dental_status' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:3000'],
            'examiner_name' => ['nullable', 'string', 'max:150'],
        ]);

        abort_unless(
            ($data['height_cm'] ?? null) !== null || ($data['weight_kg'] ?? null) !== null ||
            filled($data['vision_left'] ?? null) || filled($data['vision_right'] ?? null) ||
            filled($data['dental_status'] ?? null) || filled($data['notes'] ?? null),
            422,
            'Enter at least one measurement or observation.'
        );

        $height = isset($data['height_cm']) ? (float) $data['height_cm'] : null;
        $weight = isset($data['weight_kg']) ? (float) $data['weight_kg'] : null;
        $bmi = $height && $weight ? round($weight / (($height / 100) ** 2), 2) : null;

        DB::table('tagore_student_health_records')->insert([
            'institution_id' => $student->institution_id,
            'student_id' => $studentId,
            'measured_on' => $data['measured_on'],
            'height_cm' => $height,
            'weight_kg' => $weight,
            'bmi' => $bmi,
            'vision_left' => $data['vision_left'] ?? null,
            'vision_right' => $data['vision_right'] ?? null,
            'dental_status' => $data['dental_status'] ?? null,
            'notes' => $data['notes'] ?? null,
            'examiner_name' => $data['examiner_name'] ?? null,
            'recorded_by' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('success', 'Student health observation saved to the private health timeline.');
    }

    public function downloadStudentDocument(Request $request, int $studentId, int $documentId)
    {
        [$roles, $student] = $this->studentProfileContext($request, $studentId);
        $document = DB::table('tagore_document_records')->where('id', $documentId)
            ->where('institution_id', $student->institution_id)->where('owner_id', $studentId)
            ->where(function ($query) {
                $query->whereNull('owner_type')->orWhereIn('owner_type', ['student', 'student_profile', 'student_record']);
            })->where('status', 'active')->first();
        abort_unless($document, 404);
        $access = json_decode((string) $document->access_json, true) ?: [];
        if (!empty($access['roles'])) abort_unless($roles->intersect((array) $access['roles'])->isNotEmpty(), 403);
        abort_unless(Storage::disk('private')->exists($document->path), 404);
        $versionName = DB::table('tagore_document_versions')->where('document_id', $documentId)
            ->orderByDesc('version')->value('original_name');
        return Storage::disk('private')->download($document->path, $versionName ?: $document->title);
    }

    public function api(Request $request): JsonResponse
    {
        $userId = (int) $request->user()->id;
        $roles = $this->roles($userId);
        $usergroupId = (int) $request->user()->usergroup_id;
        if ($usergroupId === 7 && !$roles->contains('PARENT')) $roles->push('PARENT');
        if ($usergroupId === 6 && !$roles->contains('STUDENT')) $roles->push('STUDENT');
        $isParent = $usergroupId === 7 || $roles->contains('PARENT');
        $isStudent = $usergroupId === 6 || $roles->contains('STUDENT');
        $globalOwner = $this->hasGlobalRoleAssignment($userId, 'OWNER');
        $institutionIds = $this->institutionIdsForUser($request, $roles, $globalOwner);
        $children = $isParent ? $this->childrenForUser($userId, true) : collect();
        $isStaff = $roles->intersect(['OWNER', 'PRINCIPAL', 'BRANCH_ADMIN', 'COORDINATOR', 'TEACHER', 'ACCOUNTS', 'CASHIER', 'HR'])->isNotEmpty();
        $data = [
            'user_id' => $userId,
            'roles' => $roles->values(),
            'children' => $children,
            'institutions' => DB::table('tagore_institutions')->whereIn('id', $institutionIds)
                ->where('status', 'active')->whereNull('deleted_at')->get(['id', 'code', 'display_name', 'school_id']),
            'tasks' => DB::table('tagore_tasks')->whereIn('institution_id', $institutionIds)
                ->where(fn ($q) => $q->where('assigned_to', $userId)->orWhere('created_by', $userId))
                ->whereNotIn('status', ['completed', 'cancelled'])->orderBy('due_at')->limit(25)
                ->get(['id', 'institution_id', 'title', 'status', 'priority', 'progress', 'due_at']),
            'leave' => $isStaff
                ? DB::table('teacher_leave_applications')->where('user_id', $userId)
                    ->whereIn('school_id', DB::table('tagore_institutions')->whereIn('id', $institutionIds)->pluck('school_id'))
                    ->whereNull('deleted_at')->orderByDesc('from_date')->limit(20)
                    ->get(['id', 'from_date', 'to_date', 'status', 'session', 'remarks'])
                : collect(),
        ];
        if ($isParent) {
            $studentIds = $children->pluck('student_id');
            $data['fees'] = DB::table('tagore_fee_obligations')->whereIn('student_id', $studentIds)
                ->whereIn('status', ['pending', 'partial', 'overdue'])->orderBy('due_date')->limit(50)
                ->get(['id', 'student_id', 'due_date', 'net_amount', 'paid_amount', 'outstanding_amount as balance_amount', 'status']);
        } elseif (!$isStudent && $isStaff && $institutionIds->isNotEmpty()) {
            $data['manager'] = [
                'active_tasks' => DB::table('tagore_tasks')->whereIn('institution_id', $institutionIds)->whereIn('status', ['open', 'in_progress', 'blocked'])->count(),
                'overdue_tasks' => DB::table('tagore_tasks')->whereIn('institution_id', $institutionIds)->whereIn('status', ['open', 'in_progress', 'blocked'])->whereNotNull('due_at')->where('due_at', '<', now())->count(),
                'fee_outstanding' => (float) DB::table('tagore_fee_obligations')->whereIn('institution_id', $institutionIds)->whereIn('status', ['pending', 'partial', 'overdue'])->sum('net_amount'),
            ];
        }
        return response()->json(['success' => true, 'data' => $data]);
    }

    private function studentProfileContext(Request $request, int $studentId): array
    {
        $userId = (int) $request->user()->id;
        $roles = $this->roles($userId);
        if ((int) $request->user()->usergroup_id === 7 && !$roles->contains('PARENT')) $roles->push('PARENT');
        if ((int) $request->user()->usergroup_id === 6 && !$roles->contains('STUDENT')) $roles->push('STUDENT');
        $isParent = (int) $request->user()->usergroup_id === 7 || $roles->contains('PARENT');
        $isOwner = $this->hasGlobalRoleAssignment($userId, 'OWNER');
        $isAccounts = $roles->contains('ACCOUNTS');
        $staffRoles = ['OWNER', 'PRINCIPAL', 'BRANCH_ADMIN', 'COORDINATOR', 'TEACHER', 'ACCOUNTS', 'CASHIER', 'HOSTEL_SUPERINTENDENT', 'WARDEN', 'HEALTH_OFFICER', 'NURSE'];
        $isStaff = $roles->intersect($staffRoles)->isNotEmpty();
        if ($isParent) {
            abort_unless(DB::table('tagore_parent_students as ps')->join('users as child', 'child.id', '=', 'ps.student_id')
                ->where('ps.parent_user_id', $userId)->where('ps.student_id', $studentId)->where('ps.status', 'active')
                ->where('child.status', 'active')->whereNull('child.deleted_at')->exists(), 403);
        } elseif (!$isStaff && $studentId !== $userId) {
            abort(403);
        }

        $latestAcademic = DB::table('student_academics')->whereNull('deleted_at')
            ->selectRaw('user_id, MAX(id) as academic_id')->groupBy('user_id');
        $student = DB::table('users as u')
            ->join('tagore_institutions as i', 'i.school_id', '=', 'u.school_id')
            ->leftJoin('userprofiles as up', function ($join) {
                $join->on('up.user_id', '=', 'u.id')->whereNull('up.deleted_at');
            })
            ->leftJoinSub($latestAcademic, 'latest_sa', fn ($join) => $join->on('latest_sa.user_id', '=', 'u.id'))
            ->leftJoin('student_academics as sa', 'sa.id', '=', 'latest_sa.academic_id')
            ->leftJoin('standards_link as sl', function ($join) {
                $join->on('sl.id', '=', 'sa.standardLink_id')->whereNull('sl.deleted_at');
            })
            ->leftJoin('standards as st', 'st.id', '=', 'sl.standard_id')
            ->leftJoin('sections as sec', 'sec.id', '=', 'sl.section_id')
            ->where('u.id', $studentId)->where('u.usergroup_id', 6)->where('u.status', 'active')->whereNull('u.deleted_at')
            ->where('i.status', 'active')->whereNull('i.deleted_at')
            ->orderBy('i.id')->first([
                'u.id', 'u.name', 'u.school_id', 'u.mobile_no', 'u.email',
                DB::raw('COALESCE(u.registration_number, up.registration_number) as registration_number'),
                'up.date_of_birth', 'up.gender', 'up.blood_group', 'up.address', 'up.pincode',
                'up.mother_tongue', 'up.birth_place', 'up.native_place', 'up.avatar',
                'sa.standardLink_id as standard_link_id', 'sa.roll_number', 'sa.id_card_number', 'sa.board_registration_number',
                'st.name as class_name', 'sec.name as section_name',
                'i.id as institution_id', 'i.display_name as institution',
            ]);
        abort_unless($student, 404);
        if ($isStaff && !$isOwner && !$isAccounts) {
            $visibleInstitutionIds = $this->institutionIdsForUser($request, $roles, false);
            abort_unless($visibleInstitutionIds->contains((int) $student->institution_id), 403);
        }
        if ($roles->contains('TEACHER') && $roles->intersect(['OWNER', 'PRINCIPAL', 'BRANCH_ADMIN', 'COORDINATOR'])->isEmpty()) {
            $assignedStandardIds = DB::table('class_teacher_links')
                ->where('school_id', $student->school_id)->where('teacher_id', $userId)
                ->where('status', 1)->whereNull('deleted_at')
                ->pluck('standardLink_id')->map(fn ($id) => (int) $id);
            abort_unless($student->standard_link_id && $assignedStandardIds->contains((int) $student->standard_link_id), 403);
        }

        return [$roles, $student, $isParent, $isStaff, $isOwner];
    }

    private function hasGlobalRoleAssignment(int $userId, string $roleCode): bool
    {
        return DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)->whereNull('ur.institution_id')
            ->where('ur.status', 'active')->where('r.status', 'active')->where('r.code', $roleCode)
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->exists();
    }

    private function institutionIdsForUser(Request $request, $roles, bool $globalOwner = false)
    {
        $userId = (int) $request->user()->id;
        if ($globalOwner || $roles->contains('ACCOUNTS')) {
            return DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')
                ->pluck('id')->map(fn ($id) => (int) $id)->unique()->values();
        }

        $roleInstitutionIds = DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->join('tagore_institutions as i', 'i.id', '=', 'ur.institution_id')
            ->where('ur.user_id', $userId)->where('ur.status', 'active')->where('r.status', 'active')
            ->where('i.status', 'active')->whereNull('i.deleted_at')
            ->whereNotNull('ur.institution_id')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->pluck('ur.institution_id')->map(fn ($id) => (int) $id)->all();
        $ids = $roleInstitutionIds;
        $usergroupId = (int) $request->user()->usergroup_id;

        if ($usergroupId === 7 || $roles->contains('PARENT')) {
            $schoolIds = DB::table('tagore_parent_students as ps')
                ->join('users as child', 'child.id', '=', 'ps.student_id')
                ->where('ps.parent_user_id', $userId)->where('ps.status', 'active')
                ->where('child.status', 'active')->whereNull('child.deleted_at')
                ->pluck('child.school_id')->unique();
            $ids = array_merge($ids, DB::table('tagore_institutions')->whereIn('school_id', $schoolIds)
                ->where('status', 'active')->whereNull('deleted_at')->pluck('id')->map(fn ($id) => (int) $id)->all());
        }

        if ($usergroupId === 6 || $roles->contains('STUDENT')) {
            $ids = array_merge($ids, DB::table('tagore_institutions')->where('school_id', $request->user()->school_id)
                ->where('status', 'active')->whereNull('deleted_at')->pluck('id')->map(fn ($id) => (int) $id)->all());
        }

        return collect(array_values(array_unique(array_map('intval', $ids))));
    }

    private function roles(int $userId)
    {
        return DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)->where('ur.status', 'active')->where('r.status', 'active')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->pluck('r.code')->unique()->values();
    }

    private function childrenForUser(int $userId, bool $parentOnly = true)
    {
        $query = DB::table('tagore_parent_students as ps')->join('users as u', 'u.id', '=', 'ps.student_id')
            ->where('ps.status', 'active')->where('u.status', 'active')->whereNull('u.deleted_at')->orderBy('u.name');
        if ($parentOnly) $query->where('ps.parent_user_id', $userId);
        return $query->get(['ps.student_id', 'ps.relationship', 'u.name', 'u.school_id']);
    }
}
