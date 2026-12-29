<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

class WorkspaceSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));
        abort_if(mb_strlen($term) > 100, 422, 'Search query is too long.');
        $user = $request->user();
        $roles = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $user->id)->where('ur.status', 'active')->where('r.status', 'active')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->pluck('r.code')->unique()->values();
        if ((int) $user->usergroup_id === 7 && !$roles->contains('PARENT')) $roles->push('PARENT');
        if ((int) $user->usergroup_id === 6 && !$roles->contains('STUDENT')) $roles->push('STUDENT');

        $isGlobalOwner = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $user->id)->whereNull('ur.institution_id')->where('ur.status', 'active')
            ->where('r.status', 'active')->where('r.code', 'OWNER')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))->exists();

        if ($isGlobalOwner || $roles->contains('ACCOUNTS')) {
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
        $institutionIds = $institutionIds->map(fn ($id) => (int) $id)->unique()->values();
        $groups = [];
        $addGroup = function (string $label, array $items) use (&$groups): void {
            if ($items) $groups[] = ['label' => $label, 'items' => $items];
        };

        $destinations = [];
        if (mb_strlen($term) >= 2) {
            $destinations = [
                ['Student directory', 'Search authorised student records and profiles', 'tagore.students.index', ['OWNER','PRINCIPAL','BRANCH_ADMIN','COORDINATOR','TEACHER','ACCOUNTS','CASHIER']],
                ['Admissions pipeline', 'Enquiries, follow-ups and enrolment', 'tagore.admissions.index', ['OWNER','PRINCIPAL','BRANCH_ADMIN','COORDINATOR','CRM_MANAGER','ADMISSIONS','TELECALLER','MARKETING']],
                ['Examinations & results', 'Exam schedules, marks and published results', 'tagore.examinations.index', ['OWNER','PRINCIPAL','COORDINATOR','TEACHER']],
                ['Work management', 'Tasks, assignments and approvals', 'tagore.tasks.index', ['OWNER','PRINCIPAL','BRANCH_ADMIN','COORDINATOR']],
                ['Fee management', 'Fee structures, demands and assignments', 'tagore.fees.manage', ['OWNER','PRINCIPAL','COORDINATOR','ACCOUNTS','CASHIER']],
                ['Accounts & collection', 'Collections, receipts and reconciliation', 'tagore.fees.accounts', ['OWNER','PRINCIPAL','COORDINATOR','ACCOUNTS','CASHIER']],
                ['Payroll management', 'Payroll runs, approvals and payslips', 'tagore.payroll.index', ['OWNER','ACCOUNTS','HR']],
                ['My staff workspace', 'Personal staff actions and leave', 'tagore.staff.self', ['OWNER','PRINCIPAL','COORDINATOR','TEACHER','ACCOUNTS','HR']],
                ['Hostel & boarding', 'Residents, roll call, mess and laundry', 'tagore.hostel.index', ['OWNER','PRINCIPAL','HOSTEL_SUPERINTENDENT','WARDEN','MESS_INCHARGE']],
                ['Transport & fleet', 'Vehicles, routes and trip register', 'tagore.transport.index', ['OWNER','PRINCIPAL','TRANSPORT','TRANSPORT_INCHARGE']],
                ['Inventory & assets', 'Stock, purchasing and asset records', 'tagore.inventory.index', ['OWNER','PRINCIPAL','ACCOUNTS','STORE_INCHARGE']],
                ['Events & gallery', 'Published campus events and media', 'tagore.gallery.index', ['OWNER','PRINCIPAL','COORDINATOR','TEACHER']],
                ['Communications', 'Announcements and parent communication', 'tagore.communication.index', ['OWNER','PRINCIPAL','COORDINATOR','TEACHER','MARKETING']],
                ['Reports & analytics', 'Operational reports and decision support', 'tagore.reports.index', ['OWNER','PRINCIPAL','ACCOUNTS','HR']],
                ['All operations', 'Browse the role-authorised module directory', 'tagore.operations.index', ['OWNER','PRINCIPAL','COORDINATOR','ACCOUNTS','HR','TEACHER','HOSTEL_SUPERINTENDENT','WARDEN','MESS_INCHARGE','LIBRARIAN']],
            ];
            if ($roles->contains('PARENT')) {
                $destinations = array_merge($destinations, [
                    ['Family dashboard', 'Your linked children, school updates and actions', 'tagore.parent.dashboard', ['PARENT']],
                    ['Family timetable', 'Weekly class periods and teacher substitutions', 'tagore.parent.timetable', ['PARENT']],
                    ['Family documents', 'School records shared with your parent account', 'tagore.parent.documents', ['PARENT']],
                    ['Online exam progress', 'Attempts and published scores for linked children', 'tagore.parent.online-exams', ['PARENT']],
                    ['Study center', 'Learning resources and course enrolments', 'tagore.parent.study-center', ['PARENT']],
                    ['Campus visits', 'Request and track school visits', 'tagore.parent.visits', ['PARENT']],
                    ['Events & gallery', 'Published campus events and media for your family', 'tagore.parent.gallery', ['PARENT']],
                ]);
            }
            if ($roles->contains('STUDENT')) {
                $destinations[] = ['Student portal', 'Your learning, school updates and personal dashboard', 'tagore.dashboard', ['STUDENT']];
            }
            $matches = [];
            foreach ($destinations as [$title, $subtitle, $routeName, $allowedRoles]) {
                if ($roles->intersect($allowedRoles)->isEmpty() || !Route::has($routeName)) continue;
                if (mb_stripos($title.' '.$subtitle, $term) === false) continue;
                $matches[] = ['title' => $title, 'subtitle' => $subtitle, 'url' => route($routeName)];
            }
            $addGroup('Workspace', array_slice($matches, 0, 8));

            if ($roles->intersect(['OWNER','PRINCIPAL','BRANCH_ADMIN','COORDINATOR','TEACHER','ACCOUNTS','CASHIER','PARENT'])->isNotEmpty() && $institutionIds->isNotEmpty()) {
                $parentOnly = $roles->contains('PARENT')
                    && $roles->intersect(['OWNER','PRINCIPAL','BRANCH_ADMIN','COORDINATOR','TEACHER','ACCOUNTS','CASHIER'])->isEmpty();
                if ($parentOnly) {
                    $linked = DB::table('tagore_parent_students')->where('parent_user_id', $user->id)
                        ->where('status', 'active')->pluck('student_id');
                    $students = DB::table('users as u')
                        ->join('tagore_institutions as i', 'i.school_id', '=', 'u.school_id')
                        ->whereIn('u.id', $linked)->whereIn('i.id', $institutionIds)
                        ->where('u.usergroup_id', 6)->where('u.status', 'active')->whereNull('u.deleted_at');
                } else {
                    $students = DB::table('users as u')
                        ->join('student_academics as sa', 'sa.user_id', '=', 'u.id')
                        ->join('tagore_institutions as i', 'i.school_id', '=', 'sa.school_id')
                        ->whereIn('i.id', $institutionIds)->where('u.usergroup_id', 6)
                        ->where('u.status', 'active')->whereNull('u.deleted_at')->whereNull('sa.deleted_at');
                    if ($roles->contains('TEACHER') && $roles->intersect(['OWNER','PRINCIPAL','BRANCH_ADMIN','COORDINATOR'])->isEmpty()) {
                        $assigned = DB::table('class_teacher_links')->where('teacher_id', $user->id)
                            ->where('status', 1)->whereNull('deleted_at')->pluck('standardLink_id');
                        $students->whereIn('sa.standardLink_id', $assigned);
                    }
                }
                $students->where(function ($query) use ($term) {
                    $like = '%'.$term.'%';
                    $query->where('u.name', 'like', $like)->orWhere('u.email', 'like', $like)->orWhere('u.mobile_no', 'like', $like);
                });
                $studentResults = $students->select('u.id','u.name','u.email','u.mobile_no')->distinct()->orderBy('u.name')->limit(8)->get()
                    ->map(fn ($student) => ['title' => $student->name,
                        'subtitle' => trim(($student->email ?: '').' '.($student->mobile_no ?: '')) ?: 'Student profile',
                        'url' => route('tagore.child', ['studentId' => $student->id])])->all();
                $addGroup('Students', $studentResults);
            }
        }

        if (!$groups) {
            $browseUrl = $roles->contains('PARENT') ? route('tagore.parent.dashboard')
                : ($roles->contains('STUDENT') ? route('tagore.dashboard')
                : ($roles->intersect(['OWNER','PRINCIPAL','COORDINATOR','ACCOUNTS','HR','TEACHER','HOSTEL_SUPERINTENDENT','WARDEN','MESS_INCHARGE','LIBRARIAN'])->isNotEmpty() && Route::has('tagore.operations.index') ? route('tagore.operations.index') : route('tagore.dashboard')));
            $browseItems = [[
                'title' => 'Browse your workspace',
                'subtitle' => 'Open the sections and tools available to your role',
                'url' => $browseUrl,
            ]];
            foreach ($destinations as [$title, $subtitle, $routeName, $allowedRoles]) {
                if ($roles->intersect($allowedRoles)->isEmpty() || !Route::has($routeName)) continue;
                $browseItems[] = ['title' => $title, 'subtitle' => $subtitle, 'url' => route($routeName)];
            }
            $groups[] = ['label' => 'Browse sections', 'items' => array_slice($browseItems, 0, 30)];
        }
        return response()->json(['groups' => $groups]);
    }
}
