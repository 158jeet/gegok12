<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SupportTicketController extends Controller
{
    private const CATEGORIES = ['general', 'technical', 'fees', 'admissions', 'hr', 'transport', 'hostel', 'website', 'security'];

    public function index(Request $request): View
    {
        [$roles, $ids, $canManage, $isOwner] = $this->context($request);
        abort_unless($ids !== [], 403);

        $query = DB::table('tagore_support_tickets as t')
            ->join('users as requester', 'requester.id', '=', 't.requester_id')
            ->leftJoin('users as assignee', 'assignee.id', '=', 't.assignee_id')
            ->leftJoin('tagore_institutions as i', 'i.id', '=', 't.institution_id');

        if ($isOwner) {
            // Owner has the single group-wide support view.
        } elseif ($canManage) {
            $query->where(function ($scope) use ($ids, $request) {
                $scope->whereIn('t.institution_id', $ids)->orWhere('t.requester_id', $request->user()->id);
            });
        } else {
            $query->where('t.requester_id', $request->user()->id);
        }

        $tickets = $query->orderByRaw("CASE t.priority WHEN 'urgent' THEN 0 WHEN 'high' THEN 1 WHEN 'normal' THEN 2 ELSE 3 END")
            ->orderByRaw("CASE t.status WHEN 'closed' THEN 2 WHEN 'waiting' THEN 1 ELSE 0 END")
            ->orderByDesc('t.updated_at')
            ->limit(150)
            ->get([
                't.*',
                'requester.name as requester_name',
                'assignee.name as assignee_name',
                'i.display_name as institution_name',
            ]);

        $ticketIds = $tickets->pluck('id')->map(fn ($id) => (int) $id)->all();
        $replies = $ticketIds === []
            ? collect()
            : DB::table('tagore_support_ticket_replies as r')
                ->leftJoin('users as u', 'u.id', '=', 'r.author_id')
                ->whereIn('r.ticket_id', $ticketIds)
                ->when(!$canManage, fn ($query) => $query->where('r.is_internal', false))
                ->orderBy('r.created_at')
                ->get(['r.*', 'u.name as author_name'])
                ->groupBy('ticket_id');

        $institutions = DB::table('tagore_institutions')
            ->whereIn('id', $ids)
            ->where('status', 'active')
            ->orderBy('display_name')
            ->get(['id', 'display_name']);

        $summary = [
            'open' => $tickets->whereIn('status', ['open', 'in_progress'])->count(),
            'waiting' => $tickets->where('status', 'waiting')->count(),
            'overdue' => $tickets->filter(fn ($ticket) => $ticket->status !== 'closed' && $ticket->sla_due_at && now()->gt($ticket->sla_due_at))->count(),
            'closed' => $tickets->where('status', 'closed')->count(),
        ];
        $assignees = $canManage
            ? DB::table('tagore_user_roles as ur')
                ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
                ->join('users as u', 'u.id', '=', 'ur.user_id')
                ->whereIn('ur.institution_id', $ids)
                ->where('ur.status', 'active')
                ->where('r.status', 'active')
                ->where(fn ($query) => $query->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
                ->where(fn ($query) => $query->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
                ->whereNotIn('r.code', ['STUDENT', 'PARENT'])
                ->whereNull('u.deleted_at')
                ->distinct()
                ->orderBy('u.name')
                ->get(['u.id', 'u.name', 'ur.institution_id'])
            : collect();

        return view('tagore.support.index', compact('tickets', 'replies', 'institutions', 'summary', 'assignees', 'canManage', 'isOwner'));
    }

    public function store(Request $request)
    {
        [, $ids] = $this->context($request);
        abort_unless($ids !== [], 403);

        $data = $request->validate([
            'institution_id' => 'required|integer',
            'subject' => 'required|string|max:190',
            'category' => 'required|in:'.implode(',', self::CATEGORIES),
            'priority' => 'required|in:low,normal,high,urgent',
            'description' => 'required|string|max:10000',
        ]);
        $institutionId = (int) $data['institution_id'];
        abort_unless(in_array($institutionId, $ids, true), 403);

        $slaHours = match ($data['priority']) {
            'urgent' => 4,
            'high' => 24,
            'normal' => 72,
            default => 120,
        };

        $ticketId = DB::transaction(function () use ($data, $institutionId, $request, $slaHours) {
            $id = DB::table('tagore_support_tickets')->insertGetId([
                'institution_id' => $institutionId,
                'requester_id' => $request->user()->id,
                'ticket_number' => null,
                'subject' => $data['subject'],
                'category' => $data['category'],
                'priority' => $data['priority'],
                'status' => 'open',
                'description' => $data['description'],
                'sla_due_at' => now()->addHours($slaHours),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            DB::table('tagore_support_tickets')->where('id', $id)->update([
                'ticket_number' => 'TAG-'.now()->format('ymd').'-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT),
            ]);

            return $id;
        });

        $ticketNumber = DB::table('tagore_support_tickets')->where('id', $ticketId)->value('ticket_number');

        return back()->with('success', 'Support ticket created. Reference: '.$ticketNumber);
    }

    public function update(Request $request, int $ticketId)
    {
        [, $ids, $canManage, $isOwner] = $this->context($request);
        abort_unless($canManage, 403);

        $ticket = DB::table('tagore_support_tickets')->where('id', $ticketId)->first();
        abort_unless($ticket, 404);
        if (!$isOwner) {
            abort_unless(in_array((int) $ticket->institution_id, $ids, true), 403);
        }

        $data = $request->validate([
            'status' => 'required|in:open,in_progress,waiting,closed',
            'priority' => 'required|in:low,normal,high,urgent',
            'assignee_id' => 'nullable|integer',
        ]);

        $assigneeId = empty($data['assignee_id']) ? null : (int) $data['assignee_id'];
        if ($assigneeId !== null) {
            abort_unless(DB::table('tagore_user_roles as ur')
                ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
                ->where('ur.user_id', $assigneeId)
                ->where('ur.institution_id', $ticket->institution_id)
                ->where('ur.status', 'active')
                ->where('r.status', 'active')
                ->where(fn ($query) => $query->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
                ->where(fn ($query) => $query->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
                ->exists(), 422, 'The assignee must have an active role in this institution.');
        }

        $slaHours = match ($data['priority']) {
            'urgent' => 4,
            'high' => 24,
            'normal' => 72,
            default => 120,
        };
        $slaDueAt = $ticket->sla_due_at;
        if ($data['status'] !== 'closed' && ($ticket->priority !== $data['priority'] || !$slaDueAt)) {
            $slaDueAt = now()->addHours($slaHours);
        }
        DB::table('tagore_support_tickets')->where('id', $ticketId)->update([
            'status' => $data['status'],
            'priority' => $data['priority'],
            'assignee_id' => $assigneeId,
            'sla_due_at' => $slaDueAt,
            'resolved_at' => $data['status'] === 'closed' ? ($ticket->resolved_at ?: now()) : null,
            'updated_at' => now(),
        ]);

        return back()->with('success', 'Ticket triage updated.');
    }

    public function reply(Request $request, int $ticketId)
    {
        [, $ids, $canManage, $isOwner] = $this->context($request);
        $ticket = DB::table('tagore_support_tickets')->where('id', $ticketId)->first();
        abort_unless($ticket, 404);

        $isRequester = (int) $ticket->requester_id === (int) $request->user()->id;
        $isScopedManager = $canManage && ($isOwner || in_array((int) $ticket->institution_id, $ids, true));
        abort_unless($isRequester || $isScopedManager, 403);

        $data = $request->validate([
            'body' => 'required|string|max:5000',
            'is_internal' => 'nullable|boolean',
        ]);
        $isInternal = (bool) ($data['is_internal'] ?? false);
        abort_if($isInternal && !$isScopedManager, 403);

        DB::transaction(function () use ($ticket, $request, $data, $isInternal, $isScopedManager) {
            DB::table('tagore_support_ticket_replies')->insert([
                'ticket_id' => $ticket->id,
                'author_id' => $request->user()->id,
                'body' => $data['body'],
                'is_internal' => $isInternal,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $updates = ['updated_at' => now()];
            if ($isScopedManager && !$isInternal && !$ticket->first_response_at) {
                $updates['first_response_at'] = now();
            }
            if ($ticket->status === 'open' && $isScopedManager && !$isInternal) {
                $updates['status'] = 'in_progress';
            }
            DB::table('tagore_support_tickets')->where('id', $ticket->id)->update($updates);
        });

        return back()->with('success', $isInternal ? 'Internal note saved.' : 'Ticket reply sent.');
    }

    private function context(Request $request): array
    {
        $today = today();
        $assignments = DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $request->user()->id)
            ->where('ur.status', 'active')
            ->where('r.status', 'active')
            ->where(fn ($query) => $query->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', $today))
            ->where(fn ($query) => $query->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', $today))
            ->get(['r.code', 'ur.institution_id']);

        $roles = $assignments->pluck('code')->unique()->values();
        $isOwner = $roles->contains('OWNER');
        $canManage = $isOwner || $roles->intersect(['ACCOUNTS', 'PRINCIPAL', 'COORDINATOR'])->isNotEmpty();
        $ids = $isOwner || $roles->contains('ACCOUNTS')
            ? DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->pluck('id')->map(fn ($id) => (int) $id)->all()
            : $assignments->pluck('institution_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();

        return [$roles, $ids, $canManage, $isOwner];
    }
}
