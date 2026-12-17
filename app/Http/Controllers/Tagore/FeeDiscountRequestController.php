<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\NewMessageNotification;
use App\Services\Tagore\AuditService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class FeeDiscountRequestController extends Controller
{
    private const MANAGER_ROLES = ['OWNER', 'PRINCIPAL', 'ACCOUNTS'];

    public function index(Request $request): View
    {
        $userId = (int) $request->user()->id;
        $roles = $this->roles($userId);
        $canManage = $roles->intersect(self::MANAGER_ROLES)->isNotEmpty();
        $isTeacher = $roles->contains('TEACHER');
        abort_unless($canManage || $isTeacher, 403);

        $institutionIds = $this->institutionIds($userId, $roles);
        $query = DB::table('tagore_fee_discount_requests as r')
            ->join('users as student', 'student.id', '=', 'r.student_id')
            ->join('tagore_institutions as institution', 'institution.id', '=', 'r.institution_id')
            ->join('users as requester', 'requester.id', '=', 'r.requested_by')
            ->leftJoin('users as decider', 'decider.id', '=', 'r.decided_by')
            ->whereColumn('institution.school_id', 'student.school_id')
            ->select([
                'r.*',
                'student.name as student_name',
                'requester.name as requester_name',
                'decider.name as decider_name',
                'institution.display_name as institution_name',
            ])
            ->orderByDesc('r.created_at')
            ->orderByDesc('r.id');

        if ($canManage) {
            $query->whereIn('r.institution_id', $institutionIds);
        } else {
            $query->where('r.requested_by', $userId);
        }

        $requests = $query->limit(250)->get();
        $obligations = collect();

        if ($isTeacher) {
            $obligations = DB::table('tagore_fee_obligations as obligation')
                ->join('users as student', 'student.id', '=', 'obligation.student_id')
                ->join('tagore_institutions as institution', 'institution.id', '=', 'obligation.institution_id')
                ->join('student_academics as academic', 'academic.user_id', '=', 'student.id')
                ->join('standards_link as classLink', 'classLink.id', '=', 'academic.standardLink_id')
                ->where('classLink.status', true)
                ->whereNull('classLink.deleted_at')
                ->where(function ($query) use ($userId) {
                    $query->where('classLink.class_teacher_id', $userId)
                        ->orWhereExists(function ($subjectAssignment) use ($userId) {
                            $subjectAssignment->selectRaw('1')->from('class_teacher_links as assignment')
                                ->whereColumn('assignment.standardLink_id', 'academic.standardLink_id')
                                ->whereColumn('assignment.school_id', 'academic.school_id')
                                ->where('assignment.teacher_id', $userId)
                                ->where('assignment.status', true)
                                ->whereNull('assignment.deleted_at');
                        });
                })
                ->whereIn('obligation.institution_id', $institutionIds)
                ->where('student.usergroup_id', 6)
                ->whereNull('academic.deleted_at')
                ->where('obligation.outstanding_amount', '>', 0)
                ->orderBy('student.name')
                ->orderBy('obligation.due_date')
                ->limit(500)
                ->get([
                    'obligation.id',
                    'obligation.student_id',
                    'obligation.institution_id',
                    'obligation.due_date',
                    'obligation.outstanding_amount',
                    'student.name as student_name',
                    'institution.display_name as institution_name',
                ])
                ->unique('id')
                ->values();
        }

        return view('tagore.fees.discount-requests', compact('roles', 'canManage', 'requests', 'obligations'));
    }

    public function store(Request $request, AuditService $audit)
    {
        $userId = (int) $request->user()->id;
        $roles = $this->roles($userId);
        abort_unless($roles->contains('TEACHER'), 403);

        $data = $request->validate([
            'fee_obligation_id' => ['required', 'integer', 'exists:tagore_fee_obligations,id'],
            'requested_amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'reason' => ['required', 'string', 'min:8', 'max:2000'],
        ]);

        $requestId = DB::transaction(function () use ($request, $audit, $userId, $data) {
            $obligation = DB::table('tagore_fee_obligations')
                ->where('id', $data['fee_obligation_id'])
                ->lockForUpdate()
                ->first();
            abort_unless($obligation && (float) $obligation->outstanding_amount > 0, 422, 'This fee obligation has no outstanding balance.');

            $student = DB::table('users')
                ->where('id', $obligation->student_id)
                ->where('usergroup_id', 6)
                ->first(['id', 'school_id', 'name']);
            abort_unless($student, 422, 'The selected fee obligation is not linked to a valid student.');
            $institutionMatches = DB::table('tagore_institutions')->where('id', $obligation->institution_id)->where('school_id', $student->school_id)->exists();
            abort_unless($institutionMatches, 403, 'The student and fee obligation must belong to the same institution.');

            $this->assertInstitutionAccess($userId, $obligation->institution_id, $this->roles($userId));
            $assigned = DB::table('student_academics as academic')
                ->join('standards_link as classLink', 'classLink.id', '=', 'academic.standardLink_id')
                ->where('classLink.status', true)
                ->whereNull('classLink.deleted_at')
                ->where('academic.school_id', $student->school_id)
                ->where('academic.user_id', $student->id)
                ->whereNull('academic.deleted_at')
                ->where(function ($query) use ($userId) {
                    $query->where('classLink.class_teacher_id', $userId)
                        ->orWhereExists(function ($subjectAssignment) use ($userId) {
                            $subjectAssignment->selectRaw('1')->from('class_teacher_links as assignment')
                                ->whereColumn('assignment.standardLink_id', 'academic.standardLink_id')
                                ->whereColumn('assignment.school_id', 'academic.school_id')
                                ->where('assignment.teacher_id', $userId)
                                ->where('assignment.status', true)
                                ->whereNull('assignment.deleted_at');
                        });
                })
                ->exists();
            abort_unless($assigned, 403, 'You can request a discount only for a student in a class assigned to you.');

            $amount = round((float) $data['requested_amount'], 2);
            $pendingAmount = (float) DB::table('tagore_fee_discount_requests')
                ->where('fee_obligation_id', $obligation->id)
                ->where('status', 'pending')
                ->sum('requested_amount');

            if ($pendingAmount + $amount > (float) $obligation->outstanding_amount + 0.009) {
                throw ValidationException::withMessages([
                    'requested_amount' => 'Pending discount requests plus this request cannot exceed the current outstanding balance.',
                ]);
            }

            $id = DB::table('tagore_fee_discount_requests')->insertGetId([
                'institution_id' => $obligation->institution_id,
                'student_id' => $student->id,
                'fee_obligation_id' => $obligation->id,
                'requested_by' => $userId,
                'requested_amount' => $amount,
                'approved_amount' => null,
                'reason' => trim($data['reason']),
                'status' => 'pending',
                'decided_by' => null,
                'decision_note' => null,
                'decided_at' => null,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->recordEvent($id, $userId, 'requested', null, 'pending', $amount, trim($data['reason']));
            $audit->record($request, 'FEE_DISCOUNT_REQUESTED', 'tagore_fee_discount_requests', $id, (int) $obligation->institution_id, null, [
                'student_id' => (int) $student->id,
                'fee_obligation_id' => (int) $obligation->id,
                'requested_amount' => $amount,
                'status' => 'pending',
            ]);
            foreach ($this->managerIds((int) $obligation->institution_id) as $managerId) {
                if ($managerId !== $userId) {
                    $this->notifyUser($managerId, 'Fee discount approval requested', $student->name.' has a teacher fee-discount request of ₹'.number_format($amount, 2).'.', '/tagore/fees/discount-requests');
                }
            }

            return $id;
        });

        return back()->with('success', 'Fee discount request #'.$requestId.' submitted for approval.');
    }

    public function decide(Request $request, int $requestId, AuditService $audit)
    {
        $userId = (int) $request->user()->id;
        $roles = $this->roles($userId);
        abort_unless($roles->intersect(self::MANAGER_ROLES)->isNotEmpty(), 403);

        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'approved_amount' => ['nullable', 'numeric', 'gt:0', 'decimal:0,2'],
            'decision_note' => ['nullable', 'string', 'max:2000', 'required_if:decision,rejected'],
        ]);

        DB::transaction(function () use ($request, $audit, $userId, $roles, $requestId, $data) {
            $discountRequest = DB::table('tagore_fee_discount_requests')
                ->where('id', $requestId)
                ->lockForUpdate()
                ->first();
            abort_unless($discountRequest, 404);
            abort_unless($discountRequest->status === 'pending', 409, 'This discount request has already been decided.');
            abort_unless((int) $discountRequest->requested_by !== $userId, 403, 'A requester cannot approve or reject their own request.');

            $this->assertInstitutionAccess($userId, (int) $discountRequest->institution_id, $roles);
            $approvedAmount = null;

            if ($data['decision'] === 'approved') {
                $approvedAmount = round((float) ($data['approved_amount'] ?? $discountRequest->requested_amount), 2);
                if ($approvedAmount <= 0 || $approvedAmount > (float) $discountRequest->requested_amount + 0.009) {
                    throw ValidationException::withMessages([
                        'approved_amount' => 'The approved amount must be positive and cannot exceed the amount requested.',
                    ]);
                }

                $this->applyApprovedDiscount($discountRequest, $approvedAmount, $userId);
            }

            $oldStatus = $discountRequest->status;
            $note = trim((string) ($data['decision_note'] ?? ''));
            DB::table('tagore_fee_discount_requests')->where('id', $requestId)->update([
                'status' => $data['decision'],
                'approved_amount' => $approvedAmount,
                'decided_by' => $userId,
                'decision_note' => $note !== '' ? $note : null,
                'decided_at' => now(),
                'updated_at' => now(),
            ]);

            $this->recordEvent($requestId, $userId, $data['decision'], $oldStatus, $data['decision'], $approvedAmount, $note ?: null);
            $audit->record($request, 'FEE_DISCOUNT_'.strtoupper($data['decision']), 'tagore_fee_discount_requests', $requestId, (int) $discountRequest->institution_id, [
                'status' => $oldStatus,
                'requested_amount' => (float) $discountRequest->requested_amount,
            ], [
                'status' => $data['decision'],
                'approved_amount' => $approvedAmount,
                'decision_note' => $note ?: null,
                'fee_obligation_id' => (int) $discountRequest->fee_obligation_id,
            ]);
            $amountText = $approvedAmount === null ? '' : ' Approved amount: ₹'.number_format($approvedAmount, 2).'.';
            $this->notifyUser((int) $discountRequest->requested_by, 'Fee discount request '.$data['decision'], 'Your fee discount request #'.$requestId.' was '.$data['decision'].'.'.$amountText.($note !== '' ? ' Note: '.$note : ''), '/tagore/fees/discount-requests');
        });

        return back()->with('success', 'Fee discount request '.$data['decision'].'.');
    }

    private function applyApprovedDiscount(object $discountRequest, float $amount, int $approverId): void
    {
        $obligation = DB::table('tagore_fee_obligations')
            ->where('id', $discountRequest->fee_obligation_id)
            ->lockForUpdate()
            ->first();
        abort_unless($obligation && (int) $obligation->institution_id === (int) $discountRequest->institution_id, 409);
        if ($amount > (float) $obligation->outstanding_amount + 0.009) {
            throw ValidationException::withMessages([
                'approved_amount' => 'The outstanding balance has changed. Review the current balance before approving.',
            ]);
        }

        $items = DB::table('tagore_fee_obligation_items')
            ->where('fee_obligation_id', $obligation->id)
            ->where('outstanding_amount', '>', 0)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $lineOutstanding = round((float) $items->sum('outstanding_amount'), 2);
        if ($lineOutstanding + 0.009 < $amount) {
            throw ValidationException::withMessages([
                'approved_amount' => 'The fee lines do not have enough outstanding balance to apply this discount safely.',
            ]);
        }

        $remaining = $amount;
        foreach ($items as $item) {
            if ($remaining <= 0.009) {
                break;
            }
            $allocation = min($remaining, (float) $item->outstanding_amount);
            DB::table('tagore_fee_obligation_items')->where('id', $item->id)->update([
                'discount_amount' => round((float) $item->discount_amount + $allocation, 2),
                'net_amount' => round((float) $item->net_amount - $allocation, 2),
                'outstanding_amount' => round((float) $item->outstanding_amount - $allocation, 2),
                'updated_at' => now(),
            ]);
            $remaining = round($remaining - $allocation, 2);
        }

        $installments = DB::table('tagore_fee_installments')
            ->where('fee_obligation_id', $obligation->id)
            ->where('outstanding_amount', '>', 0)
            ->orderBy('installment_no')
            ->lockForUpdate()
            ->get();

        if ($installments->isNotEmpty()) {
            $installmentOutstanding = round((float) $installments->sum('outstanding_amount'), 2);
            if ($installmentOutstanding + 0.009 < $amount) {
                throw ValidationException::withMessages([
                    'approved_amount' => 'Installment balances do not reconcile to the discount amount.',
                ]);
            }
            $remaining = $amount;
            foreach ($installments as $installment) {
                if ($remaining <= 0.009) {
                    break;
                }
                $allocation = min($remaining, (float) $installment->outstanding_amount);
                $newOutstanding = round((float) $installment->outstanding_amount - $allocation, 2);
                $newAmount = round((float) $installment->amount - $allocation, 2);
                DB::table('tagore_fee_installments')->where('id', $installment->id)->update([
                    'amount' => $newAmount,
                    'outstanding_amount' => $newOutstanding,
                    'status' => $newOutstanding <= 0.009 ? 'paid' : ((float) $installment->paid_amount > 0 ? 'partial' : 'pending'),
                    'updated_at' => now(),
                ]);
                $remaining = round($remaining - $allocation, 2);
            }
        }

        $newNet = round((float) $obligation->net_amount - $amount, 2);
        $newOutstanding = round((float) $obligation->outstanding_amount - $amount, 2);
        DB::table('tagore_fee_obligations')->where('id', $obligation->id)->update([
            'discount_amount' => round((float) $obligation->discount_amount + $amount, 2),
            'net_amount' => $newNet,
            'outstanding_amount' => $newOutstanding,
            'status' => $newOutstanding <= 0.009 ? 'paid' : ((float) $obligation->paid_amount > 0 ? 'partial' : 'pending'),
            'updated_at' => now(),
        ]);

        DB::table('tagore_audit_events')->insert([
            'user_id' => $approverId,
            'institution_id' => $discountRequest->institution_id,
            'action' => 'FEE_DISCOUNT_APPLIED',
            'entity_type' => 'tagore_fee_obligations',
            'entity_id' => $obligation->id,
            'old_values_json' => json_encode(['discount_amount' => (float) $obligation->discount_amount, 'outstanding_amount' => (float) $obligation->outstanding_amount]),
            'new_values_json' => json_encode(['discount_amount' => round((float) $obligation->discount_amount + $amount, 2), 'outstanding_amount' => $newOutstanding, 'approved_request_id' => (int) $discountRequest->id]),
            'ip_address' => null,
            'user_agent' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function recordEvent(int $requestId, int $actorId, string $eventType, ?string $from, string $to, ?float $amount, ?string $note): void
    {
        DB::table('tagore_fee_discount_request_events')->insert([
            'request_id' => $requestId,
            'actor_id' => $actorId,
            'event_type' => $eventType,
            'from_status' => $from,
            'to_status' => $to,
            'amount' => $amount,
            'note' => $note,
            'metadata_json' => null,
            'created_at' => now(),
        ]);
    }

    private function managerIds(int $institutionId): array
    {
        return DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as role', 'role.id', '=', 'ur.role_id')
            ->where('ur.status', 'active')
            ->where('role.status', 'active')
            ->whereIn('role.code', self::MANAGER_ROLES)
            ->where(function ($query) use ($institutionId) {
                $query->where('ur.institution_id', $institutionId)
                    ->orWhere(function ($owner) {
                        $owner->whereNull('ur.institution_id')->where('role.code', 'OWNER');
                    });
            })
            ->where(fn ($query) => $query->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($query) => $query->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->pluck('ur.user_id')->unique()->map(fn ($id) => (int) $id)->values()->all();
    }

    private function notifyUser(int $userId, string $title, string $message, string $url): void
    {
        if (! DB::table('users')->where('id', $userId)->exists()) {
            return;
        }
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'type' => NewMessageNotification::class,
            'notifiable_type' => User::class,
            'notifiable_id' => $userId,
            'data' => json_encode(['data' => ['title' => $title, 'message' => $message, 'url' => $url]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'read_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function roles(int $userId)
    {
        return DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as role', 'role.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)
            ->where('ur.status', 'active')
            ->where(fn ($query) => $query->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($query) => $query->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->pluck('role.code')->unique()->values();
    }

    private function institutionIds(int $userId, $roles)
    {
        if ($roles->contains('OWNER')) {
            return DB::table('tagore_institutions')->where('status', 'active')->pluck('id');
        }

        return DB::table('tagore_user_roles')
            ->where('user_id', $userId)
            ->where('status', 'active')
            ->whereNotNull('institution_id')
            ->where(fn ($query) => $query->whereNull('start_date')->orWhereDate('start_date', '<=', today()))
            ->where(fn ($query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', today()))
            ->pluck('institution_id')->unique();
    }

    private function assertInstitutionAccess(int $userId, int $institutionId, $roles): void
    {
        if ($roles->contains('OWNER')) {
            return;
        }
        abort_unless(DB::table('tagore_user_roles')
            ->where('user_id', $userId)
            ->where('institution_id', $institutionId)
            ->where('status', 'active')
            ->where(fn ($query) => $query->whereNull('start_date')->orWhereDate('start_date', '<=', today()))
            ->where(fn ($query) => $query->whereNull('end_date')->orWhereDate('end_date', '>=', today()))
            ->exists(), 403);
    }
}
