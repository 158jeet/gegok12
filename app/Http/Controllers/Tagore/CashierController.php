<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use App\Events\SinglePushEvent;
use App\Services\Tagore\FeeService;
use App\Services\Tagore\FeeReceiptMailer;
use Illuminate\Support\Facades\Log;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CashierController extends Controller
{
    public function index(Request $request): View
    {
        [$roles, $institutionIds] = $this->scope($request);
        $filters = $this->filters($request);
        $todayStart = now()->startOfDay();
        $monthStart = now()->startOfMonth();

        $collectorUserId = $this->cashierOnly($roles) ? (int) $request->user()->id : null;
        $payments = DB::table('tagore_payments as p')
            ->whereIn('p.institution_id', $institutionIds)
            ->where('p.status', 'success');
        if ($collectorUserId) $this->restrictToCollector($payments, $collectorUserId);
        $today = (clone $payments)->where('p.paid_at', '>=', $todayStart)->where('p.paid_at', '<', $todayStart->copy()->addDay());
        $month = (clone $payments)->where('p.paid_at', '>=', $monthStart)->where('p.paid_at', '<=', now());

        $summary = [
            'today_total' => round((float) (clone $today)->sum('p.amount'), 2),
            'today_count' => (clone $today)->count(),
            'month_total' => round((float) (clone $month)->sum('p.amount'), 2),
            'month_count' => (clone $month)->count(),
            'outstanding' => round((float) DB::table('tagore_fee_obligations')->whereIn('institution_id', $institutionIds)->sum('outstanding_amount'), 2),
            'students_with_dues' => DB::table('tagore_fee_obligations')->whereIn('institution_id', $institutionIds)->where('outstanding_amount', '>', 0)->distinct()->count('student_id'),
        ];

        $modeTotals = (clone $today)->select('p.payment_mode')
            ->selectRaw('COUNT(*) as transactions, COALESCE(SUM(p.amount),0) as amount')
            ->groupBy('p.payment_mode')->orderByDesc('amount')->get();

        $transactions = $this->filteredPayments($institutionIds, $filters, $collectorUserId)
            ->orderByDesc('p.paid_at')->orderByDesc('p.id')->paginate(25)->withQueryString();

        $dueQuery = DB::table('tagore_fee_obligations as o')
            ->join('users as u', 'u.id', '=', 'o.student_id')
            ->join('tagore_institutions as i', 'i.id', '=', 'o.institution_id')
            ->whereIn('o.institution_id', $institutionIds)
            ->where('o.outstanding_amount', '>', 0)->whereNull('u.deleted_at');
        if ($filters['q'] !== '') {
            $needle = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']) . '%';
            $dueQuery->where(function ($query) use ($needle) {
                $query->where('u.name', 'like', $needle)
                    ->orWhere('u.registration_number', 'like', $needle)
                    ->orWhere('u.id', 'like', $needle);
            });
        }
        $dueStudents = $dueQuery->groupBy('u.id', 'u.name', 'u.registration_number', 'i.id', 'i.display_name')
            ->selectRaw('u.id as student_id, u.name as student_name, u.registration_number, i.id as institution_id, i.display_name as institution, SUM(o.outstanding_amount) as outstanding')
            ->orderByDesc('outstanding')->orderBy('u.name')->limit(40)->get();

        $institutions = DB::table('tagore_institutions')->whereIn('id', $institutionIds)
            ->orderBy('display_name')->get(['id', 'display_name']);
        $activeShift = DB::table('tagore_cashier_shifts')->where('cashier_user_id', $request->user()->id)->where('status', 'open')->first();
        $shiftModeTotals = $activeShift
            ? DB::table('tagore_payments')->where('cashier_shift_id', $activeShift->id)->where('status', 'success')
                ->whereIn('payment_mode', ['upi', 'card', 'cheque', 'bank_transfer', 'other'])
                ->select('payment_mode')->selectRaw('COUNT(*) as transactions, COALESCE(SUM(amount),0) as amount')
                ->groupBy('payment_mode')->get()
            : collect();
        $recentShifts = DB::table('tagore_cashier_shifts as s')
            ->join('tagore_institutions as i', 'i.id', '=', 's.institution_id')
            ->where('s.cashier_user_id', $request->user()->id)->orderByDesc('s.opened_at')->limit(10)
            ->get(['s.*', 'i.display_name as institution_name']);

        return view('tagore.cashier.index', compact('roles', 'filters', 'summary', 'modeTotals', 'transactions', 'dueStudents', 'institutions', 'activeShift', 'shiftModeTotals', 'recentShifts'));
    }

    public function family(Request $request): View
    {
        [$roles, $institutionIds] = $this->scope($request);
        abort_unless($roles->intersect(['OWNER', 'ACCOUNTS', 'CASHIER'])->isNotEmpty(), 403);
        if ($this->cashierOnly($roles)) $this->assertCashierPermission($request, 'fee.collect');

        $search = trim((string) $request->query('q', ''));
        $activeShift = DB::table('tagore_cashier_shifts')
            ->where('cashier_user_id', $request->user()->id)->where('status', 'open')->first();
        $rows = collect();
        if (mb_strlen($search) >= 2) {
            $needle = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $search) . '%';
            $query = DB::table('tagore_parent_students as ps')
                ->join('users as p', 'p.id', '=', 'ps.parent_user_id')
                ->join('users as s', 's.id', '=', 'ps.student_id')
                ->join('tagore_institutions as i', 'i.school_id', '=', 's.school_id')
                ->join('tagore_fee_obligations as o', function ($join) {
                    $join->on('o.student_id', '=', 's.id')->on('o.institution_id', '=', 'i.id');
                })
                ->where('ps.status', 'active')->where('p.usergroup_id', 7)->where('p.status', 'active')
                ->where('s.usergroup_id', 6)->where('s.status', 'active')
                ->whereNull('p.deleted_at')->whereNull('s.deleted_at')
                ->where('i.status', 'active')->whereNull('i.deleted_at')
                ->where('o.outstanding_amount', '>', 0)->whereIn('i.id', $institutionIds)
                ->where(function ($filter) use ($needle) {
                    $filter->where('p.name', 'like', $needle)
                        ->orWhere('p.mobile_no', 'like', $needle)
                        ->orWhere('p.email', 'like', $needle)
                        ->orWhere('s.name', 'like', $needle)
                        ->orWhere('s.registration_number', 'like', $needle);
                });
            if ($this->cashierOnly($roles) && $activeShift) {
                $query->where('i.id', (int) $activeShift->institution_id);
            }
            $rows = $query->orderBy('p.name')->orderBy('s.name')->orderBy('o.due_date')
                ->limit(200)->get([
                    'p.id as parent_user_id', 'p.name as parent_name', 'p.mobile_no as parent_phone',
                    's.id as student_id', 's.name as student_name', 's.registration_number',
                    'i.id as institution_id', 'i.display_name as institution_name',
                    'o.id as fee_obligation_id', 'o.due_date', 'o.net_amount', 'o.paid_amount', 'o.outstanding_amount',
                ]);
        }
        $familyParents = $rows->groupBy('parent_user_id');
        $obligationIds = $rows->pluck('fee_obligation_id')->map(fn ($id) => (int) $id)->all();
        $installments = $obligationIds
            ? DB::table('tagore_fee_installments')->whereIn('fee_obligation_id', $obligationIds)
                ->where('outstanding_amount', '>', 0)->orderBy('due_date')->get()->groupBy('fee_obligation_id')
            : collect();

        return view('tagore.cashier.family', compact('search', 'familyParents', 'installments', 'activeShift'));
    }

    public function familyCollect(Request $request, FeeService $feeService, FeeReceiptMailer $receiptMailer)
    {
        [$roles, $institutionIds] = $this->scope($request);
        abort_unless($roles->intersect(['OWNER', 'ACCOUNTS', 'CASHIER'])->isNotEmpty(), 403);
        if ($this->cashierOnly($roles)) $this->assertCashierPermission($request, 'fee.collect');

        $data = $request->validate([
            'parent_user_id' => ['required', 'integer'],
            'payment_mode' => ['required', 'in:cash,upi,card,cheque,bank_transfer,other'],
            'reference_number' => ['nullable', 'string', 'max:160'],
            'allocations' => ['required', 'array', 'min:1', 'max:100'],
            'allocations.*.selected' => ['nullable', 'in:1'],
            'allocations.*.fee_obligation_id' => ['required', 'integer'],
            'allocations.*.student_id' => ['required', 'integer'],
            'allocations.*.institution_id' => ['required', 'integer'],
            'allocations.*.amount' => ['required', 'numeric', 'min:0.01'],
            'allocations.*.fee_installment_id' => ['nullable', 'integer'],
        ]);
        $parent = DB::table('users')->where('id', (int) $data['parent_user_id'])
            ->where('usergroup_id', 7)->where('status', 'active')->whereNull('deleted_at')->first();
        abort_unless($parent, 404, 'Active parent account not found.');

        $selected = collect($data['allocations'])->filter(fn ($row) => (string) ($row['selected'] ?? '') === '1')->values();
        abort_if($selected->isEmpty(), 422, 'Select at least one child fee obligation to collect.');

        $paymentIds = DB::transaction(function () use ($request, $data, $parent, $selected, $institutionIds, $roles, $feeService) {
            $groups = [];
            $obligationTotals = [];
            $installmentTotals = [];
            foreach ($selected as $line) {
                $studentId = (int) $line['student_id'];
                $institutionId = (int) $line['institution_id'];
                $obligationId = (int) $line['fee_obligation_id'];
                abort_unless(in_array($institutionId, $institutionIds, true), 403);
                abort_unless(DB::table('tagore_parent_students')->where('parent_user_id', $parent->id)
                    ->where('student_id', $studentId)->where('status', 'active')->exists(), 403, 'This child is not actively linked to the selected parent.');

                $obligation = DB::table('tagore_fee_obligations')->where('id', $obligationId)
                    ->where('student_id', $studentId)->where('institution_id', $institutionId)->lockForUpdate()->first();
                abort_unless($obligation && (float) $obligation->outstanding_amount > 0, 422, 'A selected fee obligation is no longer outstanding.');
                $amount = round((float) $line['amount'], 2);
                $obligationTotals[$obligationId] = round(($obligationTotals[$obligationId] ?? 0) + $amount, 2);
                abort_if($amount <= 0 || $obligationTotals[$obligationId] > (float) $obligation->outstanding_amount + 0.009, 422, 'Combined family allocations exceed this fee obligation balance.');

                $installmentId = empty($line['fee_installment_id']) ? null : (int) $line['fee_installment_id'];
                if ($installmentId !== null) {
                    $installment = DB::table('tagore_fee_installments')->where('id', $installmentId)
                        ->where('fee_obligation_id', $obligationId)->lockForUpdate()->first();
                    abort_unless($installment && (float) $installment->outstanding_amount > 0, 422, 'The selected installment is no longer outstanding.');
                    $installmentTotals[$installmentId] = round(($installmentTotals[$installmentId] ?? 0) + $amount, 2);
                    abort_if($installmentTotals[$installmentId] > (float) $installment->outstanding_amount + 0.009, 422, 'Combined allocations exceed the selected installment balance.');
                }

                $key = $studentId . ':' . $institutionId;
                $groups[$key] ??= ['student_id' => $studentId, 'institution_id' => $institutionId, 'allocations' => []];
                $groups[$key]['allocations'][] = [
                    'fee_obligation_id' => $obligationId,
                    'fee_installment_id' => $installmentId,
                    'amount' => $amount,
                ];
            }

            $ids = [];
            foreach ($groups as $group) {
                $shiftId = null;
                if ($this->cashierOnly($roles)) {
                    $shift = DB::table('tagore_cashier_shifts')->where('cashier_user_id', $request->user()->id)
                        ->where('institution_id', $group['institution_id'])->where('status', 'open')->lockForUpdate()->first();
                    abort_unless($shift, 409, 'Open a cashier shift for each institution before collecting family fees.');
                    $shiftId = (int) $shift->id;
                }
                $amount = round(collect($group['allocations'])->sum('amount'), 2);
                $ids[] = $feeService->recordOfflinePayment(
                    $group['student_id'], $group['institution_id'], $amount, (int) $parent->id,
                    (int) $request->user()->id, $data['reference_number'] ?? null,
                    $group['allocations'], $data['payment_mode'], $shiftId
                );
            }

            DB::table('tagore_audit_events')->insert([
                'user_id' => $request->user()->id,
                'institution_id' => (int) $groups[array_key_first($groups)]['institution_id'],
                'action' => 'FAMILY_COUNTER_CHECKOUT_RECORDED',
                'entity_type' => 'users',
                'entity_id' => (int) $parent->id,
                'old_values_json' => null,
                'new_values_json' => json_encode(['payment_ids' => $ids, 'child_count' => count($groups), 'payment_mode' => $data['payment_mode']]),
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 1000),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return $ids;
        });

        foreach ($paymentIds as $paymentId) {
            try {
                $receiptMailer->send((int) $paymentId);
            } catch (\Throwable $exception) {
                Log::warning('Family counter payment posted but receipt email could not be sent.', [
                    'payment_id' => $paymentId,
                    'parent_user_id' => $parent->id,
                    'exception' => $exception->getMessage(),
                ]);
            }
        }

        return redirect()->route('tagore.cashier.family', ['q' => $parent->name])
            ->with('success', count($paymentIds) . ' child payment receipt(s) issued in one family checkout.');
    }

    public function sendReminder(Request $request, int $studentId)
    {
        [$roles, $institutionIds] = $this->scope($request);
        if ($this->cashierOnly($roles)) $this->assertCashierPermission($request, 'fee.remind');

        $student = DB::table('users as u')
            ->join('tagore_institutions as i', 'i.school_id', '=', 'u.school_id')
            ->where('u.id', $studentId)->where('u.usergroup_id', 6)
            ->whereNull('u.deleted_at')->whereIn('i.id', $institutionIds)
            ->select('u.id', 'u.name', 'u.school_id', 'i.id as institution_id', 'i.display_name as institution')
            ->first();
        abort_unless($student, 404);

        $outstanding = round((float) DB::table('tagore_fee_obligations')
            ->where('student_id', $studentId)->where('institution_id', $student->institution_id)
            ->where('outstanding_amount', '>', 0)->sum('outstanding_amount'), 2);
        abort_if($outstanding <= 0, 422, 'This student has no outstanding fee balance.');

        $parentIds = DB::table('tagore_parent_students')
            ->where('student_id', $studentId)->where('status', 'active')
            ->pluck('parent_user_id')->unique()->values();
        $parents = DB::table('users')->whereIn('id', $parentIds)
            ->where('usergroup_id', 7)->whereNull('deleted_at')->get(['id']);

        if ($parents->isEmpty()) {
            return back()->with('warning', 'No active parent account is linked to this student. Verify the family link before sending a reminder.');
        }

        $message = 'Fee reminder: ₹' . number_format($outstanding, 2)
            . ' is currently outstanding for ' . $student->name . ' at ' . $student->institution
            . '. Please open the Tagore Parent Portal to review the fee details and payment options.';

        foreach ($parents as $parent) {
            event(new SinglePushEvent([
                'school_id' => $student->school_id,
                'user_id' => $parent->id,
                'message' => $message,
                'type' => 'private message',
            ]));
            DB::table('notifications')->insert([
                'id' => (string) \Illuminate\Support\Str::uuid(),
                'type' => \App\Notifications\NewMessageNotification::class,
                'notifiable_type' => \App\Models\User::class,
                'notifiable_id' => $parent->id,
                'data' => json_encode(['data' => [
                    'title' => 'Fee reminder',
                    'message' => $message,
                    'url' => '/tagore/parent',
                    'channel' => 'push',
                ]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'read_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        DB::table('tagore_audit_events')->insert([
            'user_id' => $request->user()->id,
            'institution_id' => $student->institution_id,
            'action' => 'FEE_DUE_REMINDER_SENT',
            'entity_type' => 'users',
            'entity_id' => $studentId,
            'old_values_json' => null,
            'new_values_json' => json_encode([
                'outstanding_amount' => $outstanding,
                'parent_user_ids' => $parents->pluck('id')->all(),
                'channel' => 'parent_app_push',
            ]),
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('success', $parents->count() . ' fee reminder(s) sent to linked parent app account(s).');
    }


    public function openShift(Request $request)
    {
        [$roles, $institutionIds] = $this->scope($request);
        abort_unless($roles->contains('CASHIER'), 403);
        $this->assertCashierPermission($request, 'cashier.shift.open');
        $data = $request->validate([
            'institution_id' => ['required', 'integer'],
            'opening_float' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'opening_note' => ['nullable', 'string', 'max:1000'],
        ]);
        $institutionId = (int) $data['institution_id'];
        abort_unless(in_array($institutionId, $institutionIds, true), 403);

        $shiftId = DB::transaction(function () use ($request, $data, $institutionId) {
            $existing = DB::table('tagore_cashier_shifts')->where('cashier_user_id', $request->user()->id)
                ->where('active_guard', 1)->lockForUpdate()->first();
            abort_if($existing, 409, 'Close your existing cashier shift before opening another.');
            $id = DB::table('tagore_cashier_shifts')->insertGetId([
                'institution_id' => $institutionId, 'cashier_user_id' => $request->user()->id,
                'opening_float' => round((float) $data['opening_float'], 2),
                'opening_note' => $data['opening_note'] ?? null, 'opened_at' => now(),
                'status' => 'open', 'review_status' => 'not_submitted', 'active_guard' => 1,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->auditShift($request, $institutionId, 'CASHIER_SHIFT_OPENED', $id, ['opening_float' => round((float) $data['opening_float'], 2)]);
            return $id;
        });
        return back()->with('success', 'Cashier shift #' . $shiftId . ' opened. Collections are now enabled.');
    }

    public function closeShift(Request $request, int $shiftId)
    {
        [$roles, $institutionIds] = $this->scope($request);
        abort_unless($roles->contains('CASHIER'), 403);
        $this->assertCashierPermission($request, 'cashier.shift.close');
        $data = $request->validate([
            'denominations' => ['required', 'array'],
            'denominations.500' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'denominations.200' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'denominations.100' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'denominations.50' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'denominations.20' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'denominations.10' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'denominations.5' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'denominations.2' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'denominations.1' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'non_cash_actuals' => ['nullable', 'array'],
            'non_cash_actuals.upi' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'non_cash_actuals.card' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'non_cash_actuals.cheque' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'non_cash_actuals.bank_transfer' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'non_cash_actuals.other' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'variance_note' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $shiftId, $data, $institutionIds) {
            $shift = DB::table('tagore_cashier_shifts')->where('id', $shiftId)
                ->where('cashier_user_id', $request->user()->id)->whereIn('institution_id', $institutionIds)
                ->lockForUpdate()->first();
            abort_unless($shift && $shift->status === 'open', 404);
            $denominations = array_map('intval', $data['denominations']);
            $actualCash = 0.0;
            foreach ($denominations as $value => $count) $actualCash += ((int) $value) * $count;
            $cashCollected = (float) DB::table('tagore_payments')->where('cashier_shift_id', $shiftId)
                ->where('status', 'success')->where('payment_mode', 'cash')->sum('amount');
            $expectedCash = round((float) $shift->opening_float + $cashCollected, 2);
            $actualCash = round($actualCash, 2);
            $variance = round($actualCash - $expectedCash, 2);
            $paymentModeTotals = DB::table('tagore_payments')->where('cashier_shift_id', $shiftId)
                ->where('status', 'success')->whereIn('payment_mode', ['upi', 'card', 'cheque', 'bank_transfer', 'other'])
                ->select('payment_mode')->selectRaw('COALESCE(SUM(amount),0) as amount')
                ->groupBy('payment_mode')->pluck('amount', 'payment_mode')->map(fn ($amount) => round((float) $amount, 2))->all();
            $paymentModeActuals = [];
            $paymentModeVariances = [];
            foreach (['upi', 'card', 'cheque', 'bank_transfer', 'other'] as $mode) {
                $expectedMode = round((float) ($paymentModeTotals[$mode] ?? 0), 2);
                if ($expectedMode > 0 && !isset($data['non_cash_actuals'][$mode])) {
                    abort(422, 'Enter the statement / terminal total for every non-cash payment mode used in this shift.');
                }
                $actualMode = round((float) ($data['non_cash_actuals'][$mode] ?? 0), 2);
                $paymentModeActuals[$mode] = $actualMode;
                $paymentModeVariances[$mode] = round($actualMode - $expectedMode, 2);
            }
            $hasNonCashVariance = collect($paymentModeVariances)->contains(fn ($amount) => abs((float) $amount) > 0.009);
            abort_if((abs($variance) > 0.009 || $hasNonCashVariance) && trim((string) ($data['variance_note'] ?? '')) === '', 422,
                'A variance explanation is required when counted cash or non-cash settlement totals differ from expected collections.');

            DB::table('tagore_cashier_shifts')->where('id', $shiftId)->update([
                'denominations_json' => json_encode($denominations), 'cash_collected' => round($cashCollected, 2),
                'expected_cash' => $expectedCash, 'actual_cash' => $actualCash, 'cash_variance' => $variance,
                'payment_mode_totals_json' => json_encode($paymentModeTotals),
                'payment_mode_actuals_json' => json_encode($paymentModeActuals),
                'payment_mode_variances_json' => json_encode($paymentModeVariances),
                'variance_note' => $data['variance_note'] ?? null, 'closed_at' => now(),
                'status' => 'closed', 'review_status' => 'pending_review', 'active_guard' => null, 'updated_at' => now(),
            ]);
            $this->auditShift($request, (int) $shift->institution_id, 'CASHIER_SHIFT_CLOSED', $shiftId, [
                'cash_collected' => $cashCollected, 'expected_cash' => $expectedCash,
                'actual_cash' => $actualCash, 'cash_variance' => $variance, 'denominations' => $denominations,
                'payment_mode_totals' => $paymentModeTotals, 'payment_mode_actuals' => $paymentModeActuals,
                'payment_mode_variances' => $paymentModeVariances,
            ]);
        });
        return back()->with('success', 'Shift closed and submitted to Owner / Accounts for review.');
    }

    private function auditShift(Request $request, int $institutionId, string $action, int $shiftId, array $values): void
    {
        DB::table('tagore_audit_events')->insert([
            'user_id' => $request->user()->id, 'institution_id' => $institutionId,
            'action' => $action, 'entity_type' => 'tagore_cashier_shifts', 'entity_id' => $shiftId,
            'old_values_json' => null, 'new_values_json' => json_encode($values),
            'ip_address' => $request->ip(), 'user_agent' => substr((string) $request->userAgent(), 0, 1000),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        [$roles, $institutionIds] = $this->scope($request);
        if ($this->cashierOnly($roles)) $this->assertCashierPermission($request, 'payment.export');

        $filters = $this->filters($request);
        $collectorUserId = $this->cashierOnly($roles) ? (int) $request->user()->id : null;
        $rows = $this->filteredPayments($institutionIds, $filters, $collectorUserId)
            ->orderBy('p.paid_at')->orderBy('p.id')->limit(10000)->get();

        $filename = 'tagore-collection-' . $filters['from'] . '-to-' . $filters['to'] . '.csv';
        return response()->streamDownload(function () use ($rows) {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");
            fputcsv($output, ['Receipt', 'Student', 'Registration No', 'Institution', 'Payment Date', 'Payment Mode', 'Reference', 'Amount (INR)', 'Status']);
            foreach ($rows as $row) {
                fputcsv($output, [
                    $row->receipt_no, $row->student, $row->registration_number, $row->institution,
                    $row->paid_at, $row->payment_mode, $row->reference_number,
                    number_format((float) $row->amount, 2, '.', ''), $row->status,
                ]);
            }
            fclose($output);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filteredPayments(array $institutionIds, array $filters, ?int $collectorUserId = null)
    {
        $query = DB::table('tagore_payments as p')
            ->join('users as u', 'u.id', '=', 'p.student_id')
            ->join('tagore_institutions as i', 'i.id', '=', 'p.institution_id')
            ->whereIn('p.institution_id', $institutionIds)->where('p.status', 'success')
            ->whereBetween('p.paid_at', [
                Carbon::parse($filters['from'])->startOfDay(),
                Carbon::parse($filters['to'])->endOfDay(),
            ]);
        if ($collectorUserId) $this->restrictToCollector($query, $collectorUserId);
        if ($filters['mode'] !== '') $query->where('p.payment_mode', $filters['mode']);
        if ($filters['q'] !== '') {
            $needle = '%' . str_replace(['%', '_'], ['\\%', '\\_'], $filters['q']) . '%';
            $query->where(function ($sub) use ($needle) {
                $sub->where('u.name', 'like', $needle)
                    ->orWhere('u.registration_number', 'like', $needle)
                    ->orWhere('p.receipt_no', 'like', $needle)
                    ->orWhere('p.reference_number', 'like', $needle)
                    ->orWhere('p.id', 'like', $needle);
            });
        }
        return $query->select([
            'p.id', 'p.receipt_no', 'p.amount', 'p.payment_mode', 'p.reference_number',
            'p.paid_at', 'p.status', 'u.name as student', 'u.registration_number',
            'i.display_name as institution',
        ]);
    }

    private function assertCashierPermission(Request $request, string $permission): void
    {
        $allowed = DB::table('tagore_user_roles as ur')
            ->join('tagore_role_permissions as rp', 'rp.role_id', '=', 'ur.role_id')
            ->join('tagore_permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('ur.user_id', $request->user()->id)->where('ur.status', 'active')
            ->where('p.code', $permission)->exists();
        abort_unless($allowed, 403);
    }

    private function cashierOnly($roles): bool
    {
        return $roles->contains('CASHIER') && $roles->intersect(['OWNER', 'PRINCIPAL', 'ACCOUNTS'])->isEmpty();
    }

    private function restrictToCollector($query, int $userId): void
    {
        $query->whereExists(function ($audit) use ($userId) {
            $audit->selectRaw('1')->from('tagore_audit_events as a')
                ->whereColumn('a.entity_id', 'p.id')
                ->where('a.entity_type', 'tagore_payments')
                ->where('a.action', 'FEE_PAYMENT_RECORDED')
                ->where('a.user_id', $userId);
        });
    }

    private function filters(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date'],
            'mode' => ['nullable', 'in:cash,upi,card,cheque,bank_transfer,other'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $from = $data['from'] ?? now()->toDateString();
        $to = $data['to'] ?? now()->toDateString();
        abort_if(Carbon::parse($to)->lt(Carbon::parse($from)), 422, 'The end date must be on or after the start date.');
        abort_if(Carbon::parse($from)->diffInDays(Carbon::parse($to)) > 366, 422, 'Choose a date range of one year or less.');
        return ['from' => $from, 'to' => $to, 'mode' => $data['mode'] ?? '', 'q' => trim($data['q'] ?? '')];
    }

    private function scope(Request $request): array
    {
        $userId = (int) $request->user()->id;
        $roles = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)->where('ur.status', 'active')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->pluck('r.code')->unique()->values();
        abort_unless($roles->intersect(['OWNER', 'PRINCIPAL', 'ACCOUNTS', 'CASHIER'])->isNotEmpty(), 403);

        $institutions = DB::table('tagore_institutions')->where('status', 'active');
        if (!$roles->contains('OWNER')) {
            $institutions->whereIn('id', DB::table('tagore_user_roles')->where('user_id', $userId)
                ->where('status', 'active')->whereNotNull('institution_id')
                ->where(fn ($q) => $q->whereNull('start_date')->orWhereDate('start_date', '<=', today()))
                ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', today()))
                ->pluck('institution_id'));
        }
        return [$roles, $institutions->pluck('id')->map(fn ($id) => (int) $id)->all()];
    }
}
