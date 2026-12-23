<?php

use App\Http\Controllers\Superadmin\DashboardController;

/*Route::get('/', function () {
  return redirect()->route('login');
    //return view('welcome');
});*/
Route::get('/', function () {
    return redirect()->route('login');
});


// Tagore ERP is an invitation-managed group installation; public school-admin sign-up is disabled.
Auth::routes(['register' => false]);



//Impersonate as teacher
Route::post('/teacher/{id}/impersonate', 'Auth\ImpersonateController@impersonate')->middleware('auth', 'schooladmin');
Route::post('/library/{id}/impersonate', 'Auth\ImpersonateController@librarianimpersonate')->middleware('auth', 'schooladmin');
Route::post('/student/{id}/impersonate', 'Auth\ImpersonateController@studentimpersonate')->middleware('auth', 'schooladmin');
Route::post('/teacher/impersonate/stop', 'Auth\ImpersonateController@stopImpersonate')->middleware('auth')->name('impersonate.stop');

Route::post('/schooladmin/{id}/impersonate', 'Auth\ImpersonateController@schoolAdminimpersonate')->middleware('auth', 'superadmin');

//Reset Password for member
// Route::get('/password/reset/{token}', 'Auth\ResetPasswordController@showResetForm');
// Route::post('/password/reset', 'Auth\ResetPasswordController@reset')->name('password.reset');
//Email Verification for Member
Route::get('/emailverification/{token}', 'Auth\EmailVerificationController@emailverification');
// OTP Verification
// SMS test endpoint removed: it previously sent a hard-coded SMS on every public GET.
Route::get('/verifyotp', 'OTPController@create');
Route::post('/verifyotp', 'OTPController@store');
//siteadmin
Route::group(['middleware' => ['siteadmin'], 'namespace' => 'Admin'], function () {
    Route::get('/payment/subscription', 'PaymentController@Subscription');
});


// Cache maintenance is intentionally CLI-only; never expose cache clearing as a public HTTP route.

Route::get('/{slug}/standardlist','AdmissionController@list');
Route::get( '/{slug}/admission-form', 'AdmissionController@create' );
Route::post( '/{slug}/admission-form', 'AdmissionController@store' );


Route::post( '/{slug}/admission-form/validationAvatar', 'AdmissionController@validationAvatar' );
Route::post( '/{slug}/admission-form/validationFatherAvatar', 'AdmissionController@validationFatherAvatar' );
Route::post( '/{slug}/admission-form/validationMotherAvatar', 'AdmissionController@validationMotherAvatar' );
Route::post( '/{slug}/admission-form/validationStandard', 'AdmissionController@validationStandard' );
Route::post( '/{slug}/admission-form/validationStudentDetail', 'AdmissionController@validationStudentDetail' );
Route::post( '/{slug}/admission-form/validationAcademicDetail', 'AdmissionController@validationAcademicDetail' );
Route::post( '/{slug}/admission-form/validationParentDetail', 'AdmissionController@validationParentDetail' );
Route::post( '/{slug}/admission-form/validationPersonalDetail', 'AdmissionController@validationPersonalDetail' );

require base_path('routes/tagore.php');

\Illuminate\Support\Facades\Route::get('/olympiad/register', [\App\Http\Controllers\Tagore\OlympiadRegistrationController::class, 'create'])
    ->middleware('throttle:olympiad-register-get')->name('olympiad.register');
\Illuminate\Support\Facades\Route::post('/olympiad/register', [\App\Http\Controllers\Tagore\OlympiadRegistrationController::class, 'store'])
    ->middleware('throttle:olympiad-register-post')->name('olympiad.register.store');
\Illuminate\Support\Facades\Route::get('/olympiad/registered', [\App\Http\Controllers\Tagore\OlympiadRegistrationController::class, 'registered'])
    ->middleware('throttle:olympiad-register-get')->name('olympiad.registered');
// Test-only browser acceptance endpoints. These routes are not registered in production.
if (app()->environment('testing') && filter_var(env('TAGORE_E2E_ENABLED', false), FILTER_VALIDATE_BOOLEAN)) {
    \Illuminate\Support\Facades\Route::get('/__e2e/health', function () {
        return response()->json(['ok' => true, 'environment' => app()->environment()]);
    });

    \Illuminate\Support\Facades\Route::get('/__e2e/session/{role}', function (\Illuminate\Http\Request $request, string $role) {
        $accounts = [
            'owner' => 'owner@tagore-demo.local',
            'principal' => 'principal@tagore-demo.local',
            'branch-admin' => 'branch-admin@tagore-demo.local',
            'coordinator' => 'coordinator@tagore-demo.local',
            'teacher' => 'teacher@tagore-demo.local',
            'parent' => 'parent@tagore-demo.local',
            'student' => 'student@tagore-demo.local',
            'accounts' => 'accounts@tagore-demo.local',
            'fee-editor' => 'fees@tagore-demo.local',
            'cashier' => 'cashier@tagore-demo.local',
        ];
        abort_unless(array_key_exists($role, $accounts), 404);
        $user = \App\Models\User::query()->where('email', $accounts[$role])->whereNull('deleted_at')->firstOrFail();
        \Illuminate\Support\Facades\Auth::login($user);
        $request->session()->regenerate();
        return redirect()->route('tagore.dashboard');
    })->where('role', 'owner|principal|branch-admin|coordinator|teacher|parent|student|accounts|fee-editor|cashier');

    \Illuminate\Support\Facades\Route::get('/__e2e/routes', function () {
        return response()->json(
            collect(\Illuminate\Support\Facades\Route::getRoutes())
                ->filter(function ($route) {
                    return str_starts_with($route->uri(), 'tagore/')
                        && !str_contains($route->uri(), '{')
                        && in_array('GET', $route->methods(), true);
                })
                ->map(fn ($route) => ['uri' => '/' . $route->uri()])
                ->values()
        );
    });
}

// Test-only detail-page inventory. It uses disposable seeded records and never runs in production.
if (app()->environment('testing')) {
    \Illuminate\Support\Facades\Route::get('/__e2e/routes-with-details', function (\Illuminate\Http\Request $request) {
        $user = $request->user();
        $roles = \Illuminate\Support\Facades\DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $user->id)
            ->where('ur.status', 'active')
            ->pluck('r.code')->unique()->values();

        $paths = collect(\Illuminate\Support\Facades\Route::getRoutes())
            ->filter(fn ($route) => str_starts_with($route->uri(), 'tagore/') && !str_contains($route->uri(), '{') && in_array('GET', $route->methods(), true))
            ->map(fn ($route) => ['uri' => '/' . $route->uri()])
            ->values();

        // Select a role-appropriate student fixture. Parent routes use only a linked child.
        $studentId = $roles->contains('PARENT')
            ? \Illuminate\Support\Facades\DB::table('tagore_parent_students')->where('parent_user_id', $user->id)->where('status', 'active')->orderBy('student_id')->value('student_id')
            : ($roles->contains('STUDENT')
                ? $user->id
                : \Illuminate\Support\Facades\DB::table('users')->where('email', 'student@tagore-demo.local')->whereNull('deleted_at')->value('id'));

        $details = collect();
        if ($studentId) {
            $student = \Illuminate\Support\Facades\DB::table('users')->where('id', $studentId)->whereNull('deleted_at')->first(['id', 'school_id']);
            if ($student) {
                $details->push(['uri' => '/tagore/results/student/' . $studentId]);
                $details->push(['uri' => '/tagore/child/' . $studentId . '/fees']);
                $details->push(['uri' => '/tagore/child/' . $studentId]);

                $institutionId = \Illuminate\Support\Facades\DB::table('tagore_institutions')
                    ->where('school_id', $student->school_id)->where('status', 'active')->value('id');
                // Include the approved NEP-HPC report-card detail when a real
                // student enrollment and institution-approved template exist.
                // Parent/student sessions are restricted to the linked/self student.
                if ($institutionId
                    && \Illuminate\Support\Facades\Schema::hasTable('tagore_report_card_templates')
                    && $roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR', 'PARENT', 'STUDENT'])->isNotEmpty()) {
                    $holisticYearId = \Illuminate\Support\Facades\DB::table('student_academics as sa')
                        ->join('tagore_report_card_templates as t', function ($join) use ($institutionId) {
                            $join->on('t.academic_year_id', '=', 'sa.academic_year_id')
                                ->where('t.institution_id', '=', $institutionId)
                                ->where('t.status', '=', 'active')
                                ->whereNotNull('t.approved_by');
                        })
                        ->where('sa.user_id', $studentId)
                        ->whereNull('sa.deleted_at')
                        ->orderByDesc('sa.academic_year_id')
                        ->value('sa.academic_year_id');
                    if ($holisticYearId) {
                        $details->push(['uri' => '/tagore/results/student/' . $studentId . '/holistic/' . (int) $holisticYearId]);
                    }
                }

                if ($institutionId && $roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR'])->isNotEmpty()) {
                    $departmentId = \Illuminate\Support\Facades\DB::table('tagore_departments')
                        ->where('institution_id', $institutionId)->orderBy('id')->value('id');
                    if ($departmentId) {
                        $details->push(['uri' => '/tagore/dashboard/department/' . $departmentId]);
                    }

                    // Exercise a real, institution-scoped employee detail page as well as
                    // the department detail. Exclude learner/parent accounts and deleted users.
                    $employeeId = \Illuminate\Support\Facades\DB::table('tagore_user_roles as ur')
                        ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
                        ->join('users as employee', 'employee.id', '=', 'ur.user_id')
                        ->where('ur.institution_id', $institutionId)
                        ->where('ur.status', 'active')
                        ->where('r.status', 'active')
                        ->whereNotIn('r.code', ['STUDENT', 'PARENT'])
                        ->whereNull('employee.deleted_at')
                        ->where('employee.id', '!=', $user->id)
                        ->orderBy('employee.id')
                        ->value('employee.id');
                    if ($employeeId) {
                        $details->push(['uri' => '/tagore/tasks/employee/' . $employeeId]);
                    }
                }
            }
        }

        // Expand the authenticated page inventory with representative records from
        // every major parameterised workspace. Only records belonging to the user's
        // institution are selected; absent fixtures are skipped rather than fabricated.
        if (isset($institutionId) && $institutionId) {
            $detailFamilies = [
                ['tagore_admission_leads', '/tagore/admissions/%d', 'id'],
                ['tagore_student_import_batches', '/tagore/students/import/%d', 'id'],
                ['tagore_fee_import_batches', '/tagore/accounts/fees/import/%d/reconciliation', 'id'],
                ['tagore_document_records', '/tagore/documents/%d/versions', 'id'],
                ['tagore_olympiads', '/tagore/olympiad/%d', 'id'],
                ['tagore_cbt_exams', '/tagore/cbt/exams/%d/analytics', 'id'],
                ['tagore_exams', '/tagore/examinations/%d/admit-cards', 'id'],
                ['tagore_exams', '/tagore/examinations/%d/revaluation', 'id'],
                ['tagore_transport_trips', '/tagore/transport/trip/%d/live', 'id'],
                ['tagore_message_campaigns', '/tagore/communication/campaign/%d', 'id'],
            ];

            foreach ($detailFamilies as [$table, $pattern, $key]) {
                if (!\Illuminate\Support\Facades\Schema::hasTable($table)
                    || !\Illuminate\Support\Facades\Schema::hasColumn($table, $key)) {
                    continue;
                }

                $hasInstitutionScope = \Illuminate\Support\Facades\Schema::hasColumn($table, 'institution_id');
                $hasSchoolScope = \Illuminate\Support\Facades\Schema::hasColumn($table, 'school_id');
                if (!$hasInstitutionScope && !$hasSchoolScope) continue;

                $query = \Illuminate\Support\Facades\DB::table($table);
                if ($hasInstitutionScope) {
                    $query->where('institution_id', $institutionId);
                } else {
                    $schoolId = \Illuminate\Support\Facades\DB::table('tagore_institutions')->where('id', $institutionId)->value('school_id');
                    if (!$schoolId) continue;
                    $query->where('school_id', $schoolId);
                }
                if (\Illuminate\Support\Facades\Schema::hasColumn($table, 'deleted_at')) {
                    $query->whereNull('deleted_at');
                }
                if ($table === 'tagore_document_records'
                    && \Illuminate\Support\Facades\Schema::hasColumn($table, 'status')) {
                    $query->where('status', 'active');
                }
                $recordId = $query->orderByDesc($key)->value($key);
                if ($recordId) $details->push(['uri' => sprintf($pattern, (int) $recordId)]);
                if ($recordId && $table === 'tagore_cbt_exams') {
                    $details->push(['uri' => '/tagore/cbt/exams/' . (int) $recordId . '/analytics/export']);
                }
            }

            // Include institution-owned survey analytics, knowledge articles and saved-report exports.
            // Select only published/active records visible to the current role; absent records are skipped.
            if (\Illuminate\Support\Facades\Schema::hasTable('tagore_surveys')
                && $roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR', 'TEACHER'])->isNotEmpty()) {
                $surveyTitle = 'Tagore E2E survey analytics fixture';
                $surveyId = \Illuminate\Support\Facades\DB::table('tagore_surveys')
                    ->where('institution_id', $institutionId)->where('title', $surveyTitle)->value('id');
                if (!$surveyId) {
                    $surveyId = \Illuminate\Support\Facades\DB::table('tagore_surveys')->insertGetId([
                        'institution_id' => $institutionId,
                        'title' => $surveyTitle,
                        'questions_json' => json_encode([['id' => 'q1', 'text' => 'How helpful is the learning programme?', 'type' => 'choice', 'options' => ['Very helpful', 'Helpful', 'Needs improvement']]], JSON_UNESCAPED_UNICODE),
                        'anonymous' => true,
                        'status' => 'published',
                        'published_at' => now(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                if ($surveyId) $details->push(['uri' => '/tagore/learning/surveys/' . (int) $surveyId . '/results']);
            }

            if (\Illuminate\Support\Facades\Schema::hasTable('tagore_ai_knowledge_documents')) {
                $audiences = ['public'];
                if ((int) $user->usergroup_id === 7 || $roles->contains('PARENT')) $audiences[] = 'parent';
                if ((int) $user->usergroup_id === 6 || $roles->contains('STUDENT')) $audiences[] = 'student';
                if ($roles->intersect(['TEACHER', 'COORDINATOR', 'ACCOUNTS', 'HR', 'CASHIER'])->isNotEmpty()) $audiences[] = 'staff';
                if ($roles->intersect(['OWNER', 'PRINCIPAL'])->isNotEmpty()) $audiences = array_merge($audiences, ['staff', 'leadership']);
                $knowledgeTitle = 'Tagore E2E knowledge article fixture';
                $knowledgeId = \Illuminate\Support\Facades\DB::table('tagore_ai_knowledge_documents')
                    ->where('institution_id', $institutionId)->where('title', $knowledgeTitle)->value('id');
                if (!$knowledgeId
                    && \Illuminate\Support\Facades\Schema::hasColumn('tagore_ai_knowledge_documents', 'created_by')) {
                    $knowledgeId = \Illuminate\Support\Facades\DB::table('tagore_ai_knowledge_documents')->insertGetId([
                        'institution_id' => $institutionId,
                        'title' => $knowledgeTitle,
                        'category' => 'e2e',
                        'audience' => 'public',
                        'body' => 'Synthetic test-only article for verifying institution-scoped knowledge access and safe rendering.',
                        'version' => 1,
                        'status' => 'published',
                        'created_by' => (int) $user->id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                if ($knowledgeId && in_array('public', $audiences, true)) $details->push(['uri' => '/tagore/knowledge/' . (int) $knowledgeId]);
            }

            if ($roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR', 'ACCOUNTS'])->isNotEmpty()
                && \Illuminate\Support\Facades\Schema::hasTable('tagore_report_records')) {
                $reportName = 'Tagore E2E inventory report fixture';
                $reportId = \Illuminate\Support\Facades\DB::table('tagore_report_records')
                    ->where('institution_id', $institutionId)->where('name', $reportName)->value('id');
                if (!$reportId) {
                    $reportId = \Illuminate\Support\Facades\DB::table('tagore_report_records')->insertGetId([
                        'institution_id' => $institutionId,
                        'name' => $reportName,
                        'module' => 'inventory',
                        'definition_json' => json_encode(['source' => 'inventory', 'columns' => ['id', 'name', 'sku', 'category', 'unit', 'quantity', 'reorder_level', 'unit_cost', 'status']], JSON_UNESCAPED_UNICODE),
                        'format' => 'csv',
                        'status' => 'active',
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                if ($reportId) $details->push(['uri' => '/tagore/reports/' . (int) $reportId . '/export']);
            }

            // Seed one deterministic, non-production fee-import fixture so the mapping,
            // suggestion and reconciliation screens are not silently skipped when the
            // generic demo seeder has no imported legacy workbook. The fixture is read-only
            // during the inventory pass and remains institution-scoped.
            if ($roles->intersect(['OWNER', 'PRINCIPAL', 'ACCOUNTS'])->isNotEmpty()
                && \Illuminate\Support\Facades\Schema::hasTable('tagore_fee_import_batches')
                && \Illuminate\Support\Facades\Schema::hasTable('tagore_fee_import_rows')
                && \Illuminate\Support\Facades\Schema::hasTable('academic_years')) {
                $fixtureSchoolId = \Illuminate\Support\Facades\DB::table('tagore_institutions')
                    ->where('id', $institutionId)->value('school_id');
                $fixtureAcademicYearId = $fixtureSchoolId
                    ? \Illuminate\Support\Facades\DB::table('academic_years')
                        ->where('school_id', $fixtureSchoolId)->orderByDesc('start_date')->value('id')
                    : null;
                if ($fixtureAcademicYearId) {
                    $fixtureSource = 'tagore-e2e-fee-import-mapping-fixture';
                    $fixtureBatch = \Illuminate\Support\Facades\DB::table('tagore_fee_import_batches')
                        ->where('institution_id', $institutionId)->where('source_name', $fixtureSource)->first();
                    if (!$fixtureBatch) {
                        $fixtureBatchId = \Illuminate\Support\Facades\DB::table('tagore_fee_import_batches')->insertGetId([
                            'institution_id' => $institutionId,
                            'academic_year_id' => $fixtureAcademicYearId,
                            'created_by' => (int) $user->id,
                            'source_name' => $fixtureSource,
                            'source_type' => 'csv',
                            'import_type' => 'fee_2026_27',
                            'status' => 'needs_review',
                            'row_count' => 2,
                            'success_count' => 0,
                            'error_count' => 1,
                            'mapping_json' => json_encode(['fixture' => true, 'purpose' => 'read-only mapping and reconciliation acceptance'], JSON_UNESCAPED_UNICODE),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        $fixtureStudentName = \Illuminate\Support\Facades\DB::table('users')
                            ->where('school_id', $fixtureSchoolId)->where('usergroup_id', 6)->whereNull('deleted_at')
                            ->orderBy('id')->value('name') ?: 'Tagore E2E Synthetic Student';
                        \Illuminate\Support\Facades\DB::table('tagore_fee_import_rows')->insert([
                            'batch_id' => $fixtureBatchId,
                            'row_type' => 'student_master',
                            'source_hash' => hash('sha256', $fixtureSource . '|master|' . $institutionId),
                            'row_number' => 0,
                            'external_student_key' => 'TAGORE-E2E-LEGACY-' . $institutionId,
                            'student_id' => null,
                            'gross_amount' => 0,
                            'discount_amount' => 0,
                            'concession_amount' => 0,
                            'paid_amount' => 0,
                            'opening_balance' => null,
                            'status' => 'reference',
                            'error_message' => null,
                            'raw_json' => json_encode(['sheet' => 'E2E FIXTURE', 'data' => ['STUDENT NAME' => $fixtureStudentName]], JSON_UNESCAPED_UNICODE),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        \Illuminate\Support\Facades\DB::table('tagore_fee_import_rows')->insert([
                            'batch_id' => $fixtureBatchId,
                            'row_type' => 'student_fee',
                            'source_hash' => hash('sha256', $fixtureSource . '|' . $institutionId),
                            'row_number' => 1,
                            'external_student_key' => 'TAGORE-E2E-LEGACY-' . $institutionId,
                            'student_id' => null,
                            'gross_amount' => 1000,
                            'discount_amount' => 0,
                            'concession_amount' => 0,
                            'paid_amount' => 0,
                            'opening_balance' => null,
                            'status' => 'error',
                            'error_message' => 'Synthetic acceptance row: explicit student mapping required.',
                            'raw_json' => json_encode(['sheet' => 'E2E FIXTURE', 'data' => ['STUDENT NAME' => $fixtureStudentName, 'TOTAL' => 1000]], JSON_UNESCAPED_UNICODE),
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                        $fixtureBatch = \Illuminate\Support\Facades\DB::table('tagore_fee_import_batches')->where('id', $fixtureBatchId)->first();
                    }
                }
            }

            // Fee-import mapping is a separate read-only detail surface from reconciliation.
            // Exercise both screens with the latest institution-owned batch, only for roles
            // allowed by LegacyStudentMappingController.
            if ($roles->intersect(['OWNER', 'PRINCIPAL', 'ACCOUNTS'])->isNotEmpty()
                && \Illuminate\Support\Facades\Schema::hasTable('tagore_fee_import_batches')
                && \Illuminate\Support\Facades\Schema::hasColumn('tagore_fee_import_batches', 'institution_id')) {
                $feeMappingBatchId = \Illuminate\Support\Facades\DB::table('tagore_fee_import_batches')
                    ->where('institution_id', $institutionId)
                    ->orderByDesc('id')
                    ->value('id');
                if ($feeMappingBatchId) {
                    $details->push(['uri' => '/tagore/accounts/fees/import/' . (int) $feeMappingBatchId . '/mapping']);
                    $details->push(['uri' => '/tagore/accounts/fees/import/' . (int) $feeMappingBatchId . '/mapping/suggestions']);
                }
            }

            // Fee PDFs are selected against the active user's own child for parent/student
            // sessions. Staff may inspect the latest institution-scoped obligation/payment.
            $feeObligations = \Illuminate\Support\Facades\DB::table('tagore_fee_obligations')
                ->where('institution_id', $institutionId);
            if ($roles->intersect(['PARENT', 'STUDENT'])->isNotEmpty()) {
                $feeObligations->where('student_id', $studentId ?: 0);
            }
            $obligationId = $feeObligations->orderByDesc('id')->value('id');
            if ($obligationId) $details->push(['uri' => '/tagore/fees/obligations/' . (int) $obligationId . '/due-slip']);

            $successfulPayments = \Illuminate\Support\Facades\DB::table('tagore_payments')
                ->where('institution_id', $institutionId)->where('status', 'success');
            if ($roles->intersect(['PARENT', 'STUDENT'])->isNotEmpty()) {
                $successfulPayments->where('student_id', $studentId ?: 0);
            }
            $paymentId = $successfulPayments->orderByDesc('id')->value('id');
            if ($paymentId) $details->push(['uri' => '/tagore/accounts/fees/payment/' . (int) $paymentId . '/receipt']);

            // Payroll items are scoped through their parent run; the item table itself
            // intentionally has no institution_id column.
            if ($roles->intersect(['OWNER', 'PRINCIPAL', 'ACCOUNTS'])->isNotEmpty()
                && \Illuminate\Support\Facades\Schema::hasTable('tagore_payroll_items')
                && \Illuminate\Support\Facades\Schema::hasTable('tagore_payroll_runs')) {
                $payrollId = \Illuminate\Support\Facades\DB::table('tagore_payroll_items as pi')
                    ->join('tagore_payroll_runs as pr', 'pr.id', '=', 'pi.payroll_run_id')
                    ->where('pr.institution_id', $institutionId)
                    ->orderByDesc('pi.id')->value('pi.id');
                if ($payrollId) $details->push(['uri' => '/tagore/payroll/payslip/' . (int) $payrollId]);
            }

            // Exercise result and marks details through their institution-owned parent
            // records; these child tables do not carry institution_id themselves.
            if (\Illuminate\Support\Facades\Schema::hasTable('tagore_cbt_attempts')
                && \Illuminate\Support\Facades\Schema::hasTable('tagore_cbt_exams')) {
                $attempts = \Illuminate\Support\Facades\DB::table('tagore_cbt_attempts as a')
                    ->join('tagore_cbt_exams as e', 'e.id', '=', 'a.exam_id')
                    ->where('e.institution_id', $institutionId)->whereNotNull('a.submitted_at');
                if ($roles->intersect(['PARENT', 'STUDENT'])->isNotEmpty()) {
                    $attempts->where('a.student_id', $studentId ?: 0);
                }
                $attemptId = $attempts->orderByDesc('a.id')->value('a.id');
                if ($attemptId) $details->push(['uri' => '/tagore/cbt/attempts/' . (int) $attemptId . '/result']);
            }

            if ($roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR', 'TEACHER'])->isNotEmpty()
                && \Illuminate\Support\Facades\Schema::hasTable('tagore_exam_subjects')
                && \Illuminate\Support\Facades\Schema::hasTable('tagore_exams')) {
                $examSubjectId = \Illuminate\Support\Facades\DB::table('tagore_exam_subjects as es')
                    ->join('tagore_exams as e', 'e.id', '=', 'es.exam_id')
                    ->where('e.institution_id', $institutionId)
                    ->orderByDesc('es.id')->value('es.id');
                if ($examSubjectId) $details->push(['uri' => '/tagore/examinations/subjects/' . (int) $examSubjectId . '/marks']);

                $examId = \Illuminate\Support\Facades\DB::table('tagore_exams')
                    ->where('institution_id', $institutionId)
                    ->orderByDesc('id')->value('id');
                if ($examId && $studentId) {
                    $details->push(['uri' => '/tagore/examinations/' . (int) $examId . '/admit-card/' . (int) $studentId]);
                }

                // Progress is available only when the selected institution has a
                // submitted attempt. Choose a student from that exact dataset rather
                // than generating a guaranteed 404 for an arbitrary student fixture.
                if ($roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR', 'TEACHER'])->isNotEmpty()
                    && \Illuminate\Support\Facades\Schema::hasTable('tagore_cbt_attempts')
                    && \Illuminate\Support\Facades\Schema::hasTable('tagore_cbt_exams')) {
                    $cbtStudentId = \Illuminate\Support\Facades\DB::table('tagore_cbt_attempts as a')
                        ->join('tagore_cbt_exams as e', 'e.id', '=', 'a.exam_id')
                        ->where('e.institution_id', $institutionId)
                        ->where('a.status', 'submitted')
                        ->orderByDesc('a.submitted_at')
                        ->value('a.student_id');
                    if ($cbtStudentId) {
                        $details->push(['uri' => '/tagore/cbt/students/' . (int) $cbtStudentId . '/progress']);
                    }
                }
            }

            // Parent Olympiad overview is scoped to the linked child selected above.
            if ($studentId && $roles->contains('PARENT')) {
                $details->push(['uri' => '/tagore/parent/olympiad/' . (int) $studentId]);
            }

            // Add a completed parent Olympiad result only when a published event and
            // submitted child registration already exist in the selected institution.
            if ($studentId && $roles->contains('PARENT')
                && \Illuminate\Support\Facades\Schema::hasTable('tagore_olympiad_registrations')) {
                $resultEventId = \Illuminate\Support\Facades\DB::table('tagore_olympiad_registrations as r')
                    ->join('tagore_olympiads as o', 'o.id', '=', 'r.olympiad_id')
                    ->where('r.student_user_id', $studentId)
                    ->whereIn('r.status', ['submitted', 'submitted_late'])
                    ->where('o.institution_id', $institutionId)
                    ->where('o.status', 'published')
                    ->orderByDesc('r.id')->value('o.id');
                if ($resultEventId) {
                    $details->push(['uri' => '/tagore/parent/olympiad/' . (int) $studentId . '/' . (int) $resultEventId . '/result']);
                }
            }

            // Student document downloads are included only for an active, institution-
            // owned document whose private object actually exists.
            if ($studentId && $roles->intersect(['PARENT', 'STUDENT'])->isNotEmpty()
                && \Illuminate\Support\Facades\Schema::hasTable('tagore_document_records')) {
                $studentDocument = \Illuminate\Support\Facades\DB::table('tagore_document_records')
                    ->where('institution_id', $institutionId)->where('owner_id', $studentId)
                    ->where('status', 'active')
                    ->where(fn ($q) => $q->whereNull('owner_type')->orWhereIn('owner_type', ['student', 'student_profile', 'student_record']))
                    ->orderByDesc('id')->first(['id', 'path']);
                if ($studentDocument && \Illuminate\Support\Facades\Storage::disk('private')->exists($studentDocument->path)) {
                    $details->push(['uri' => '/tagore/child/' . (int) $studentId . '/documents/' . (int) $studentDocument->id . '/download']);
                }
            }

            // Security evidence is tested only when both the institution-scoped
            // incident record and its stored evidence object are present.
            if ($roles->intersect(['OWNER', 'PRINCIPAL', 'BRANCH_ADMIN', 'COORDINATOR'])->isNotEmpty()
                && \Illuminate\Support\Facades\Schema::hasTable('tagore_security_incidents')
                && \Illuminate\Support\Facades\Schema::hasTable('tagore_security_incident_evidence')) {
                $evidence = \Illuminate\Support\Facades\DB::table('tagore_security_incident_evidence as e')
                    ->join('tagore_security_incidents as si', 'si.id', '=', 'e.incident_id')
                    ->where('si.institution_id', $institutionId)->orderByDesc('e.id')
                    ->first(['e.id as evidence_id', 'si.id as incident_id', 'e.storage_path']);
                if ($evidence && \Illuminate\Support\Facades\Storage::disk('local')->exists($evidence->storage_path)) {
                    $details->push(['uri' => '/tagore/security/incidents/' . (int) $evidence->incident_id . '/evidence/' . (int) $evidence->evidence_id]);
                }
            }

            // Exercise an actual homework attachment download for the selected student,
            // but only when a published assignment and a stored attachment already exist.
            if ($studentId && $roles->intersect(['PARENT', 'STUDENT'])->isNotEmpty()
                && \\Illuminate\\Support\\Facades\\Schema::hasTable('student_homework')
                && \\Illuminate\\Support\\Facades\\Schema::hasTable('homeworks')) {
                $submissions = \\Illuminate\\Support\\Facades\\DB::table('student_homework as sh')
                    ->join('homeworks as h', 'h.id', '=', 'sh.homework_id')
                    ->where('sh.user_id', $studentId)
                    ->where('h.school_id', $student->school_id)
                    ->where('h.status', 'publish')
                    ->whereNull('h.deleted_at')
                    ->orderByDesc('sh.id')
                    ->get(['sh.id', 'sh.attachment']);
                foreach ($submissions as $submission) {
                    $attachments = json_decode((string) $submission->attachment, true) ?: [];
                    foreach ($attachments as $index => $path) {
                        if (is_string($path) && str_starts_with($path, 'homework-submissions/')
                            && \\Illuminate\\Support\\Facades\\Storage::disk('local')->exists($path)) {
                            $details->push(['uri' => '/tagore/homework/submissions/' . (int) $submission->id . '/attachments/' . (int) $index]);
                            break 2;
                        }
                    }
                }
            }

            // Exercise staff-accessible institution document downloads separately from
            // the student-profile document route above.
            if ($roles->intersect(['OWNER', 'PRINCIPAL', 'COORDINATOR', 'TEACHER', 'HR', 'ACCOUNTS'])->isNotEmpty()
                && \\Illuminate\\Support\\Facades\\Schema::hasTable('tagore_document_records')) {
                $institutionDocument = \\Illuminate\\Support\\Facades\\DB::table('tagore_document_records')
                    ->where('institution_id', $institutionId)->where('status', 'active')
                    ->where(fn ($q) => $q->whereNull('owner_type')->orWhere('owner_type', 'institution'))
                    ->orderByDesc('id')->first(['id', 'path']);
                if ($institutionDocument && \\Illuminate\\Support\\Facades\\Storage::disk('private')->exists($institutionDocument->path)) {
                    $details->push(['uri' => '/tagore/documents/' . (int) $institutionDocument->id . '/download']);
                }
            }

            // Test the one-time gate-pass verification endpoint with a disposable,
            // approved token. This mutation is confined to the testing database and
            // deliberately runs only in the Owner inventory.
            if ($roles->contains('OWNER') && $studentId
                && \\Illuminate\\Support\\Facades\\Schema::hasTable('tagore_security_gatepasses')) {
                $gatepassToken = \\Illuminate\\Support\\Str::random(64);
                $gatepassId = \\Illuminate\\Support\\Facades\\DB::table('tagore_security_gatepasses')->insertGetId([
                    'institution_id' => $institutionId,
                    'student_id' => $studentId,
                    'pass_type' => 'E2E route verification',
                    'reason' => 'Disposable acceptance fixture; no real-world access granted.',
                    'valid_from' => now()->subMinute(),
                    'valid_until' => now()->addMinutes(10),
                    'token_hash' => hash('sha256', $gatepassToken),
                    'status' => 'approved',
                    'approved_by' => (int) $user->id,
                    'verified_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                if ($gatepassId) {
                    $details->push(['uri' => '/tagore/security/gatepass/verify/' . $gatepassToken]);
                }
            }

            // A signed website preview is included only when the institution has a
            // real page and the corresponding website site record.
            if ($roles->intersect(['OWNER', 'PRINCIPAL'])->isNotEmpty()
                && \\Illuminate\\Support\\Facades\\Schema::hasTable('tagore_cms_pages')
                && \\Illuminate\\Support\\Facades\\Schema::hasTable('tagore_website_sites')) {
                $previewPageId = \\Illuminate\\Support\\Facades\\DB::table('tagore_cms_pages as p')
                    ->join('tagore_website_sites as s', 's.institution_id', '=', 'p.institution_id')
                    ->where('p.institution_id', $institutionId)
                    ->where('s.status', 'active')
                    ->orderByDesc('p.id')->value('p.id');
                if ($previewPageId) {
                    $signedPreview = \\Illuminate\\Support\\Facades\\URL::temporarySignedRoute(
                        'tagore.website.preview', now()->addMinutes(10), ['pageId' => (int) $previewPageId]
                    );
                    $details->push(['uri' => parse_url($signedPreview, PHP_URL_PATH) . '?' . parse_url($signedPreview, PHP_URL_QUERY)]);
                }
            }

            // Employees may download only their own payslip from the staff self-service route.
            if (\Illuminate\Support\Facades\Schema::hasTable('tagore_payroll_items')
                && \Illuminate\Support\Facades\Schema::hasColumn('tagore_payroll_items', 'user_id')) {
                $ownPayslipId = \Illuminate\Support\Facades\DB::table('tagore_payroll_items')
                    ->where('user_id', (int) $user->id)->orderByDesc('id')->value('id');
                if ($ownPayslipId) {
                    $details->push(['uri' => '/tagore/payroll/my-payslips/' . (int) $ownPayslipId . '/download']);
                }
            }
        }

        return response()->json($paths->concat($details)->unique('uri')->values());
    });
}
