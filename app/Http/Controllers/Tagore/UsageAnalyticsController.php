<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class UsageAnalyticsController extends Controller
{
    public function index(Request $request): View
    {
        [$roles, $ids] = $this->context($request);
        abort_unless($roles->intersect(['OWNER', 'ACCOUNTS', 'PRINCIPAL', 'COORDINATOR'])->isNotEmpty(), 403);
        abort_unless($ids !== [], 403);
        $isGroupWide = $roles->intersect(['OWNER', 'ACCOUNTS'])->isNotEmpty();

        $filters = $request->validate([
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'institution_id' => 'nullable|integer',
        ]);
        $from = Carbon::parse($filters['from'] ?? now()->subDays(29)->toDateString())->startOfDay();
        $toDate = Carbon::parse($filters['to'] ?? now()->toDateString())->startOfDay();
        abort_if($toDate->lt($from), 422, 'The end date must be on or after the start date.');
        abort_if($from->diffInDays($toDate) > 90, 422, 'Usage reports are limited to a 90-day window.');
        $to = $toDate->copy()->endOfDay();

        $institutionId = isset($filters['institution_id']) ? (int) $filters['institution_id'] : null;
        if ($institutionId !== null) {
            abort_unless(in_array($institutionId, $ids, true), 403);
        }

        $institutions = DB::table('tagore_institutions')
            ->whereIn('id', $ids)
            ->where('status', 'active')
            ->orderBy('display_name')
            ->get(['id', 'display_name']);

        $base = DB::table('tagore_login_events as l')
            ->leftJoin('users as u', 'u.id', '=', 'l.user_id')
            ->leftJoin('tagore_institutions as i', 'i.id', '=', 'l.institution_id')
            ->whereBetween('l.login_at', [$from, $to]);
        if ($institutionId !== null) {
            $base->where('l.institution_id', $institutionId);
        } elseif ($isGroupWide) {
            $base->where(function ($query) use ($ids) {
                $query->whereIn('l.institution_id', $ids)->orWhereNull('l.institution_id');
            });
        } else {
            $base->whereIn('l.institution_id', $ids);
        }

        $totals = (clone $base)->selectRaw('COUNT(*) as logins')
            ->selectRaw('COUNT(DISTINCT l.user_id) as active_users')
            ->selectRaw('COUNT(DISTINCT l.session_fingerprint) as sessions')
            ->first();

        $daily = (clone $base)
            ->selectRaw('DATE(l.login_at) as login_date, COUNT(*) as logins, COUNT(DISTINCT l.user_id) as active_users')
            ->groupByRaw('DATE(l.login_at)')
            ->orderBy('login_date')
            ->get();

        $institutionUsage = (clone $base)
            ->selectRaw("l.institution_id, COALESCE(i.display_name, 'Group-wide / multi-institution') as institution_name, COUNT(*) as logins, COUNT(DISTINCT l.user_id) as active_users, MAX(l.login_at) as last_login")
            ->groupBy('l.institution_id', 'i.display_name')
            ->orderByDesc('logins')
            ->get();

        $topUsers = (clone $base)
            ->selectRaw('l.user_id, u.name, u.email, COUNT(*) as logins, MAX(l.login_at) as last_login')
            ->groupBy('l.user_id', 'u.name', 'u.email')
            ->orderByDesc('logins')
            ->limit(15)
            ->get();

        $recent = (clone $base)
            ->select(['l.id', 'u.name', 'u.email', 'i.display_name as institution_name', 'l.login_at', 'l.logout_at'])
            ->orderByDesc('l.login_at')
            ->limit(50)
            ->get();

        $deliveries = DB::table('tagore_message_deliveries as d')
            ->join('tagore_message_campaigns as c', 'c.id', '=', 'd.campaign_id')
            ->whereBetween('d.created_at', [$from, $to]);
        if ($institutionId !== null) {
            $deliveries->where('c.institution_id', $institutionId);
        } else {
            $deliveries->whereIn('c.institution_id', $ids);
        }
        $attempts = DB::table('tagore_login_attempts as a')
            ->leftJoin('users as u', 'u.id', '=', 'a.user_id')
            ->leftJoin('tagore_institutions as i', 'i.id', '=', 'a.institution_id')
            ->whereBetween('a.attempted_at', [$from, $to]);
        if ($institutionId !== null) {
            $attempts->where('a.institution_id', $institutionId);
        } elseif ($isGroupWide) {
            $attempts->where(function ($query) use ($ids) {
                $query->whereIn('a.institution_id', $ids)->orWhereNull('a.institution_id');
            });
        } else {
            $attempts->whereIn('a.institution_id', $ids);
        }
        $attemptTotals = (clone $attempts)
            ->selectRaw("SUM(CASE WHEN a.event_type = 'failed' THEN 1 ELSE 0 END) as failed")
            ->selectRaw("SUM(CASE WHEN a.event_type = 'lockout' THEN 1 ELSE 0 END) as lockouts")
            ->first();
        $recentAttempts = (clone $attempts)
            ->select(['a.id', 'a.event_type', 'a.attempted_at', 'u.name', 'u.email', 'i.display_name as institution_name'])
            ->orderByDesc('a.attempted_at')
            ->limit(50)
            ->get();

        $deliveryTotals = (clone $deliveries)
            ->selectRaw('COUNT(*) as attempts')
            ->selectRaw("SUM(CASE WHEN d.status = 'sent' THEN 1 ELSE 0 END) as sent")
            ->selectRaw("SUM(CASE WHEN d.status = 'failed' THEN 1 ELSE 0 END) as failed")
            ->first();

        $costs = DB::table('tagore_communication_cost_ledger')->whereBetween('created_at', [$from, $to]);
        if ($institutionId !== null) {
            $costs->where('institution_id', $institutionId);
        } else {
            $costs->whereIn('institution_id', $ids);
        }
        $communicationCost = (float) (clone $costs)->where('status', 'charged')->sum('amount');
        $unratedCosts = (clone $costs)->where('status', 'unrated')->count();

        return view('tagore.usage.index', [
            'institutions' => $institutions,
            'daily' => $daily,
            'institutionUsage' => $institutionUsage,
            'topUsers' => $topUsers,
            'recent' => $recent,
            'attemptTotals' => $attemptTotals,
            'recentAttempts' => $recentAttempts,
            'totals' => $totals,
            'deliveryTotals' => $deliveryTotals,
            'communicationCost' => $communicationCost,
            'unratedCosts' => $unratedCosts,
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'institutionId' => $institutionId,
            'isGroupWide' => $isGroupWide,
        ]);
    }

    private function context(Request $request): array
    {
        $userId = (int) $request->user()->id;
        $assignments = DB::table('tagore_user_roles as ur')
            ->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)
            ->where('ur.status', 'active')
            ->where('r.status', 'active')
            ->where(fn ($query) => $query->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($query) => $query->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->get(['r.code', 'ur.institution_id']);

        $roles = $assignments->pluck('code')->unique()->values();
        $ids = $roles->intersect(['OWNER', 'ACCOUNTS'])->isNotEmpty()
            ? DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->pluck('id')->map(fn ($id) => (int) $id)->all()
            : $assignments->pluck('institution_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all();

        return [$roles, $ids];
    }
}
