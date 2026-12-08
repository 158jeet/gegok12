<?php

namespace App\Services\Tagore;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PayrollService
{
    public function generate(int $institutionId, string $month, array $employees, int $userId): int
    {
        if (!preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month)) {
            throw ValidationException::withMessages(['month' => 'Payroll month must use YYYY-MM format.']);
        }
        if ($employees === [] || count($employees) > 1000) {
            throw ValidationException::withMessages(['employees' => 'A payroll run must contain between 1 and 1000 employees.']);
        }

        return DB::transaction(function () use ($institutionId, $month, $employees, $userId) {
            $run = DB::table('tagore_payroll_runs')->where('institution_id', $institutionId)->where('month', $month)->lockForUpdate()->first();
            if ($run && in_array($run->status, ['approved', 'paid'], true)) {
                throw ValidationException::withMessages(['month' => 'This payroll run has already been approved or paid.']);
            }

            $runId = $run?->id ?: DB::table('tagore_payroll_runs')->insertGetId([
                'institution_id' => $institutionId, 'month' => $month, 'status' => 'draft', 'generated_by' => $userId,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('tagore_payroll_items')->where('payroll_run_id', $runId)->delete();

            $schoolId = (int) DB::table('tagore_institutions')->where('id', $institutionId)->where('status', 'active')->value('school_id');
            abort_unless($schoolId, 422, 'Institution is not linked to an active school.');
            $monthStart = \Carbon\Carbon::createFromFormat('Y-m-d', $month.'-01')->startOfMonth();
            $monthEnd = $monthStart->copy()->endOfMonth();
            $policy = DB::table('tagore_payroll_policies')->where('institution_id', $institutionId)
                ->where('status', 'approved')->whereDate('effective_from', '<=', $monthStart->toDateString())
                ->orderByDesc('effective_from')->orderByDesc('id')->first();
            $defaultPfRate = (float) ($policy->pf_rate ?? 12);
            $pfWageCap = (float) ($policy->pf_wage_cap ?? 15000);
            $defaultEsiRate = (float) ($policy->esi_rate ?? 0);
            $esiWageLimit = (float) ($policy->esi_wage_limit ?? 21000);
            $defaultAttendanceProration = (bool) ($policy->attendance_proration_default ?? false);

            $employeeIds = array_map(fn ($employee) => (int) ($employee['employee_id'] ?? 0), $employees);
            if (in_array(0, $employeeIds, true) || count($employeeIds) !== count(array_unique($employeeIds))) {
                throw ValidationException::withMessages(['employees' => 'Each employee must be selected once per payroll run.']);
            }
            $attendanceByEmployee = DB::table('tagore_employee_attendance')
                ->where('institution_id', $institutionId)->whereIn('employee_id', $employeeIds)
                ->whereBetween('attendance_date', [$monthStart->toDateString(), $monthEnd->toDateString()])
                ->whereNotNull('approved_at')
                ->selectRaw("employee_id, attendance_date, 1 as sessions, CASE WHEN status = 'present' THEN 1 WHEN status = 'half_day' THEN 0.5 ELSE 0 END as present_sessions")
                ->get()->groupBy('employee_id');

            $grossTotal = 0.0;
            $deductionTotal = 0.0;
            $netTotal = 0.0;
            foreach ($employees as $employee) {
                $employeeId = (int) ($employee['employee_id'] ?? 0);
                if (!is_numeric($employee['basic_salary'] ?? null)) {
                    throw ValidationException::withMessages(['employees' => 'Each employee must have a numeric basic salary.']);
                }
                $contractBasic = round((float) $employee['basic_salary'], 2);
                $employeeUser = DB::table('users')->where('id', $employeeId)->where('school_id', $schoolId)
                    ->whereNull('deleted_at')->first(['id', 'usergroup_id']);
                if (!$employeeUser || !in_array((int) $employeeUser->usergroup_id, [5, 8, 10, 11, 12, 13], true)) {
                    throw ValidationException::withMessages(['employees' => 'Each payroll employee must be an active staff account in the selected institution.']);
                }
                if ($contractBasic < 0) {
                    throw ValidationException::withMessages(['employees' => 'Basic salary cannot be negative.']);
                }

                $allowances = (array) ($employee['allowances'] ?? []);
                foreach ($allowances as $allowance) {
                    if (!is_numeric($allowance) || (float) $allowance < 0) {
                        throw ValidationException::withMessages(['employees' => 'Each allowance must be a non-negative number.']);
                    }
                }
                $allowanceTotal = round(collect($allowances)->sum(fn ($value) => (float) $value), 2);
                $attendanceRows = $attendanceByEmployee->get($employeeId, collect());
                $workingDays = $attendanceRows->count();
                $attendanceDays = round($attendanceRows->sum(function ($row) {
                    $sessions = max(1, (int) $row->sessions);
                    return (float) $row->present_sessions / $sessions;
                }), 2);
                $attendanceRatio = $workingDays > 0 ? min(1, max(0, $attendanceDays / $workingDays)) : 1.0;
                $prorationRequested = filter_var($employee['attendance_proration'] ?? $defaultAttendanceProration, FILTER_VALIDATE_BOOLEAN);
                $prorationApplied = $prorationRequested && $workingDays > 0;
                $appliedRatio = $prorationApplied ? $attendanceRatio : 1.0;

                $basic = round($contractBasic * $appliedRatio, 2);
                $proratedAllowances = collect($allowances)->map(fn ($value) => round((float) $value * $appliedRatio, 2))->all();
                $gross = round(($contractBasic + $allowanceTotal) * $appliedRatio, 2);
                $pfRateInput = $employee['pf_rate'] ?? $defaultPfRate;
                $esiRateInput = $employee['esi_rate'] ?? $defaultEsiRate;
                $tdsInput = $employee['tds'] ?? 0;
                $otherInput = $employee['other_deductions'] ?? 0;
                if (!is_numeric($pfRateInput) || !is_numeric($esiRateInput) || !is_numeric($tdsInput) || !is_numeric($otherInput)) {
                    throw ValidationException::withMessages(['employees' => 'PF, ESI, TDS and other deduction values must be numeric.']);
                }
                $pfRate = (float) $pfRateInput;
                $esiRate = (float) $esiRateInput;
                $tds = round((float) $tdsInput, 2);
                $other = round((float) $otherInput, 2);
                if ($pfRate < 0 || $pfRate > 100 || $esiRate < 0 || $esiRate > 100 || $tds < 0 || $other < 0) {
                    throw ValidationException::withMessages(['employees' => 'PF and ESI rates must be 0–100 percent; TDS and other deductions cannot be negative.']);
                }
                $pf = round(min($basic, $pfWageCap) * $pfRate / 100, 2);
                $esi = $gross <= $esiWageLimit ? round($gross * $esiRate / 100, 2) : 0.0;
                $deductions = round($pf + $esi + $tds + $other, 2);
                $net = round($gross - $deductions, 2);
                if ($net < 0) throw ValidationException::withMessages(['employees' => 'Deductions cannot exceed gross salary.']);

                $attendanceSnapshot = [
                    'month' => $month,
                    'present_equivalent_days' => $attendanceDays,
                    'recorded_working_days' => $workingDays,
                    'actual_attendance_ratio' => round($attendanceRatio, 4),
                    'proration_requested' => $prorationRequested,
                    'proration_applied' => $prorationApplied,
                    'no_attendance_data_fallback' => $prorationRequested && $workingDays === 0,
                ];
                $earnings = [
                    'contract_basic_salary' => $contractBasic,
                    'prorated_basic_salary' => $basic,
                    'contract_allowances' => $allowances,
                    'prorated_allowances' => $proratedAllowances,
                    'attendance' => $attendanceSnapshot,
                ];
                $deductionBreakdown = [
                    'pf' => $pf, 'pf_rate' => $pfRate, 'pf_wage_cap' => $pfWageCap,
                    'esi' => $esi, 'esi_rate' => $esiRate, 'esi_wage_limit' => $esiWageLimit,
                    'tds' => $tds, 'other' => $other,
                    'policy_id' => $policy->id ?? null,
                ];

                $grossTotal += $gross;
                $deductionTotal += $deductions;
                $netTotal += $net;
                DB::table('tagore_payroll_items')->insert([
                    'payroll_run_id' => $runId,
                    'employee_id' => $employeeId,
                    'basic_salary' => $basic,
                    'contract_basic_salary' => $contractBasic,
                    'attendance_days' => $attendanceDays,
                    'working_days' => $workingDays,
                    'attendance_ratio' => round($attendanceRatio, 4),
                    'attendance_snapshot_json' => json_encode($attendanceSnapshot, JSON_THROW_ON_ERROR),
                    'gross_amount' => $gross,
                    'pf_amount' => $pf,
                    'esi_amount' => $esi,
                    'tds_amount' => $tds,
                    'other_deductions' => $other,
                    'net_amount' => $net,
                    'earnings_json' => json_encode($earnings, JSON_THROW_ON_ERROR),
                    'deductions_json' => json_encode($deductionBreakdown, JSON_THROW_ON_ERROR),
                    'payslip_no' => 'TAG-PS-'.$institutionId.'-'.$month.'-'.$employeeId,
                    'status' => 'processed',
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            DB::table('tagore_payroll_runs')->where('id', $runId)->update([
                'gross_total' => round($grossTotal, 2),
                'deduction_total' => round($deductionTotal, 2),
                'net_total' => round($netTotal, 2),
                'status' => 'processed',
                'generated_by' => $userId,
                'updated_at' => now(),
            ]);

            return (int) $runId;
        }, 3);
    }

    public function approve(int $runId, int $userId): void
    {
        DB::transaction(function () use ($runId, $userId) {
            $run = DB::table('tagore_payroll_runs')->where('id', $runId)->lockForUpdate()->first();
            if (!$run || $run->status !== 'processed') throw ValidationException::withMessages(['payroll' => 'Only processed payroll can be approved.']);
            abort_if((int) $run->generated_by === $userId, 403, 'The payroll preparer cannot approve their own payroll run.');
            DB::table('tagore_payroll_runs')->where('id', $runId)->update([
                'status' => 'approved', 'approved_by' => $userId, 'approved_at' => now(), 'updated_at' => now(),
            ]);
        }, 3);
    }

    public function markPaid(int $runId): void
    {
        DB::transaction(function () use ($runId) {
            $run = DB::table('tagore_payroll_runs')->where('id', $runId)->lockForUpdate()->first();
            if (!$run || $run->status !== 'approved') throw ValidationException::withMessages(['payroll' => 'Only approved payroll can be marked paid.']);
            DB::table('tagore_payroll_runs')->where('id', $runId)->update(['status' => 'paid', 'paid_at' => now(), 'updated_at' => now()]);
            DB::table('tagore_payroll_items')->where('payroll_run_id', $runId)->update(['status' => 'paid', 'paid_at' => now(), 'updated_at' => now()]);
        }, 3);
    }
    public function close(int $runId, int $userId): void
    {
        DB::transaction(function () use ($runId, $userId) {
            $run = DB::table('tagore_payroll_runs')->where('id', $runId)->lockForUpdate()->first();
            if (!$run || $run->status !== 'paid') {
                throw ValidationException::withMessages(['payroll' => 'Only fully paid payroll runs can be closed.']);
            }
            abort_if((int) $run->generated_by === $userId, 403, 'The payroll preparer cannot close their own payroll run.');
            abort_if((int) ($run->approved_by ?? 0) === $userId, 403, 'The payroll approver cannot close the same payroll run.');
            $items = DB::table('tagore_payroll_items')->where('payroll_run_id', $runId)->count();
            $paid = DB::table('tagore_payroll_items')->where('payroll_run_id', $runId)->where('status', 'paid')->count();
            abort_unless($items > 0 && $items === $paid, 422, 'Every payslip must be paid before payroll can be closed.');
            DB::table('tagore_payroll_runs')->where('id', $runId)->update([
                'status' => 'closed',
                'closed_by' => $userId,
                'closed_at' => now(),
                'updated_at' => now(),
            ]);
        }, 3);
    }

}
