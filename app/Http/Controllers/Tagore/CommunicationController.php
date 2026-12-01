<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use App\Services\Tagore\CommunicationCostService;
use App\Services\Tagore\CommunicationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CommunicationController extends Controller
{
    public function index(Request $request): View
    {
        [$roles, $ids] = $this->context($request);
        abort_unless($roles->contains('OWNER') || $roles->contains('ACCOUNTS') || $roles->intersect(['PRINCIPAL', 'COORDINATOR'])->isNotEmpty(), 403);

        $institutions = DB::table('tagore_institutions')
            ->whereIn('id', $ids)
            ->where('status', 'active')
            ->orderBy('display_name')
            ->get(['id', 'display_name']);
        $campaigns = DB::table('tagore_message_campaigns as c')
            ->join('tagore_institutions as i', 'i.id', '=', 'c.institution_id')
            ->whereIn('c.institution_id', $ids)
            ->orderByDesc('c.id')
            ->limit(100)
            ->get(['c.*', 'i.display_name as institution_name']);
        $campaignIds = $campaigns->pluck('id')->map(fn ($id) => (int) $id)->all();
        $campaignCosts = DB::table('tagore_communication_cost_ledger')
            ->whereIn('campaign_id', $campaignIds)
            ->groupBy('campaign_id')
            ->select('campaign_id')
            ->selectRaw('SUM(amount) as amount')
            ->selectRaw("SUM(CASE WHEN status = 'unrated' THEN 1 ELSE 0 END) as unrated")
            ->get()
            ->keyBy('campaign_id');

        $monthStart = now()->startOfMonth();
        $monthEnd = now()->endOfMonth();
        $costSummary = DB::table('tagore_communication_cost_ledger')
            ->whereIn('institution_id', $ids)
            ->whereBetween('delivered_at', [$monthStart, $monthEnd])
            ->groupBy('institution_id')
            ->select('institution_id')
            ->selectRaw("SUM(CASE WHEN status = 'charged' THEN amount ELSE 0 END) as spent")
            ->selectRaw('SUM(units) as units')
            ->selectRaw("SUM(CASE WHEN status = 'unrated' THEN 1 ELSE 0 END) as unrated")
            ->get()
            ->keyBy('institution_id');
        $wallets = DB::table('tagore_communication_wallets')
            ->whereIn('institution_id', $ids)
            ->get()
            ->keyBy('institution_id');
        $deliverySummary = DB::table('tagore_message_deliveries as d')
            ->join('tagore_message_campaigns as c', 'c.id', '=', 'd.campaign_id')
            ->whereIn('c.institution_id', $ids)
            ->whereBetween('d.created_at', [$monthStart, $monthEnd])
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN d.status = 'sent' THEN 1 ELSE 0 END) as sent")
            ->selectRaw("SUM(CASE WHEN d.status = 'failed' THEN 1 ELSE 0 END) as failed")
            ->selectRaw("SUM(CASE WHEN d.status IN ('queued','sending') THEN 1 ELSE 0 END) as pending")
            ->first();
        $deliverySummary->total = (int) ($deliverySummary->total ?? 0);
        $deliverySummary->sent = (int) ($deliverySummary->sent ?? 0);
        $deliverySummary->failed = (int) ($deliverySummary->failed ?? 0);
        $deliverySummary->pending = (int) ($deliverySummary->pending ?? 0);
        $deliverySummary->success_rate = $deliverySummary->total > 0
            ? round(($deliverySummary->sent / $deliverySummary->total) * 100, 1)
            : 0;

        $isOwner = $roles->contains('OWNER');
        $rateCards = $isOwner
            ? DB::table('tagore_communication_rate_cards')
                ->where(function ($query) use ($ids) {
                    $query->whereNull('institution_id')->orWhereIn('institution_id', $ids);
                })
                ->orderByDesc('effective_from')
                ->orderBy('channel')
                ->limit(100)
                ->get()
            : collect();
        $totalSpend = (float) $costSummary->sum('spent');
        $totalUnrated = (int) $costSummary->sum('unrated');

        return view('tagore.communication.index', compact(
            'institutions', 'campaigns', 'campaignCosts', 'costSummary', 'wallets',
            'deliverySummary', 'rateCards', 'isOwner', 'totalSpend', 'totalUnrated'
        ));
    }

    public function create(Request $request)
    {
        [$roles, $ids] = $this->context($request);
        abort_unless($roles->contains('OWNER') || $roles->contains('ACCOUNTS') || $roles->intersect(['PRINCIPAL', 'COORDINATOR'])->isNotEmpty(), 403);
        $data = $request->validate([
            'institution_id' => 'required|integer',
            'title' => 'required|string|max:190',
            'channel' => 'required|in:email,sms,whatsapp,push',
            'audience_json' => 'required|json',
            'message' => 'required|string|max:10000',
            'scheduled_at' => 'nullable|date',
        ]);
        abort_unless(in_array((int) $data['institution_id'], $ids, true), 403);
        $audience = json_decode($data['audience_json'], true);
        abort_unless(is_array($audience), 422, 'Audience JSON must be an object/array.');
        abort_unless(!empty($audience['user_ids']) || !empty($audience['usergroup_ids']), 422, 'Choose explicit recipient IDs or user groups; blank audiences are blocked.');

        $status = empty($data['scheduled_at']) ? 'queued' : 'scheduled';
        $id = DB::table('tagore_message_campaigns')->insertGetId([
            'institution_id' => $data['institution_id'],
            'title' => $data['title'],
            'channel' => $data['channel'],
            'audience_json' => $data['audience_json'],
            'message' => $data['message'],
            'scheduled_at' => $data['scheduled_at'] ?? null,
            'status' => $status,
            'created_by' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($status === 'queued') {
            app(CommunicationService::class)->sendCampaign($id);
        }

        return back()->with('success', 'Communication campaign created (#' . $id . ').');
    }

    public function send(Request $request, int $id, CommunicationService $service)
    {
        [$roles, $ids] = $this->context($request);
        abort_unless($roles->contains('OWNER') || $roles->contains('ACCOUNTS') || $roles->intersect(['PRINCIPAL', 'COORDINATOR'])->isNotEmpty(), 403);
        $campaign = DB::table('tagore_message_campaigns')->where('id', $id)->whereIn('institution_id', $ids)->first();
        abort_unless($campaign, 404);
        $result = $service->sendCampaign($id);
        return back()->with('success', 'Campaign processed: ' . $result['sent'] . ' sent, ' . $result['failed'] . ' failed.');
    }

    public function saveRate(Request $request, CommunicationCostService $costs)
    {
        [$roles, $ids] = $this->context($request);
        abort_unless($roles->contains('OWNER'), 403);
        $data = $request->validate([
            'institution_id' => 'nullable|integer',
            'channel' => 'required|in:email,sms,whatsapp,push',
            'provider' => 'required|in:smtp,twilio,firebase',
            'unit_rate' => 'required|numeric|min:0|max:999999',
            'currency' => 'required|in:INR',
            'effective_from' => 'required|date',
            'effective_until' => 'nullable|date|after_or_equal:effective_from',
        ]);

        $expectedProvider = $costs->providerForChannel($data['channel']);
        abort_unless($data['provider'] === $expectedProvider, 422, 'Provider must match the selected channel.');
        $institutionId = empty($data['institution_id']) ? null : (int) $data['institution_id'];
        if ($institutionId !== null) {
            abort_unless(in_array($institutionId, $ids, true), 403);
        }

        $overlap = DB::table('tagore_communication_rate_cards')
            ->where('channel', $data['channel'])
            ->where('provider', $data['provider'])
            ->where('status', 'active');
        if ($institutionId === null) {
            $overlap->whereNull('institution_id');
        } else {
            $overlap->where('institution_id', $institutionId);
        }
        $overlap->where(function ($query) use ($data) {
            $query->whereNull('effective_until')->orWhereDate('effective_until', '>=', $data['effective_from']);
        });
        if (!empty($data['effective_until'])) {
            $overlap->whereDate('effective_from', '<=', $data['effective_until']);
        }
        abort_if($overlap->exists(), 422, 'An active rate card already overlaps this effective period. Deactivate it or close its date range first.');

        DB::table('tagore_communication_rate_cards')->insert([
            'institution_id' => $institutionId,
            'channel' => $data['channel'],
            'provider' => $data['provider'],
            'unit_rate' => $data['unit_rate'],
            'currency' => $data['currency'],
            'effective_from' => $data['effective_from'],
            'effective_until' => $data['effective_until'] ?? null,
            'status' => 'active',
            'created_by' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('success', 'Communication rate card saved.');
    }

    public function deactivateRate(Request $request, int $id)
    {
        [$roles, $ids] = $this->context($request);
        abort_unless($roles->contains('OWNER'), 403);
        $rate = DB::table('tagore_communication_rate_cards')->where('id', $id)->first();
        abort_unless($rate, 404);
        if ($rate->institution_id !== null) {
            abort_unless(in_array((int) $rate->institution_id, $ids, true), 403);
        }

        DB::table('tagore_communication_rate_cards')->where('id', $id)->update([
            'status' => 'inactive',
            'updated_at' => now(),
        ]);

        return back()->with('success', 'Rate card deactivated. Historical delivery costs remain unchanged.');
    }
    public function saveWallet(Request $request)
    {
        [$roles, $ids] = $this->context($request);
        abort_unless($roles->contains('OWNER'), 403);
        $data = $request->validate([
            'institution_id' => 'required|integer',
            'monthly_budget' => 'required|numeric|min:0|max:999999999',
            'low_balance_threshold' => 'required|numeric|min:0|max:999999999',
        ]);
        $institutionId = (int) $data['institution_id'];
        abort_unless(in_array($institutionId, $ids, true), 403);
        abort_if((float) $data['low_balance_threshold'] > (float) $data['monthly_budget'], 422, 'Low-balance threshold cannot exceed the monthly budget.');

        $values = [
            'currency' => 'INR',
            'monthly_budget' => $data['monthly_budget'],
            'low_balance_threshold' => $data['low_balance_threshold'],
            'status' => 'active',
            'updated_by' => $request->user()->id,
            'updated_at' => now(),
        ];
        $existing = DB::table('tagore_communication_wallets')->where('institution_id', $institutionId)->first();
        if ($existing) {
            DB::table('tagore_communication_wallets')->where('id', $existing->id)->update($values);
        } else {
            DB::table('tagore_communication_wallets')->insert($values + [
                'institution_id' => $institutionId,
                'created_at' => now(),
            ]);
        }

        return back()->with('success', 'Institution messaging budget saved.');
    }

    public function device(Request $request)
    {
        $data = $request->validate(['token' => 'required|string|max:500', 'platform' => 'nullable|string|max:30']);
        DB::table('tagore_user_devices')->updateOrInsert(
            ['user_id' => $request->user()->id, 'token' => $data['token']],
            ['platform' => $data['platform'] ?? null, 'last_seen_at' => now(), 'updated_at' => now(), 'created_at' => now()]
        );
        return response()->json(['ok' => true]);
    }

    private function context(Request $request): array
    {
        $userId = (int) $request->user()->id;
        $roles = DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)
            ->where('ur.status', 'active')
            ->pluck('r.code')
            ->unique()
            ->values();
        $ids = $roles->contains('OWNER') || $roles->contains('ACCOUNTS')
            ? DB::table('tagore_institutions')->where('status', 'active')->pluck('id')->map(fn ($id) => (int) $id)->all()
            : DB::table('tagore_user_roles')->where('user_id', $userId)->where('status', 'active')->whereNotNull('institution_id')->pluck('institution_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        return [$roles, $ids];
    }
}