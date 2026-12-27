<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use App\Services\Tagore\CommunicationCostService;
use App\Services\Tagore\CommunicationService;
use App\Jobs\Tagore\ProcessCommunicationCampaign;
use App\Services\Tagore\CommunicationTemplateFingerprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class CommunicationController extends Controller
{
    public function index(Request $request): View
    {
        [$roles, $ids] = $this->context($request);
        abort_unless($roles->contains('OWNER') || $roles->contains('ACCOUNTS') || $roles->intersect(['PRINCIPAL', 'BRANCH_ADMIN', 'COORDINATOR'])->isNotEmpty(), 403);

        $institutions = DB::table('tagore_institutions')
            ->whereIn('id', $ids)
            ->where('status', 'active')
            ->orderBy('display_name')
            ->get(['id', 'display_name']);
        $campaigns = DB::table('tagore_message_campaigns as c')
            ->join('tagore_institutions as i', 'i.id', '=', 'c.institution_id')
            ->leftJoin('tagore_communication_templates as t', 't.id', '=', 'c.template_id')
            ->whereIn('c.institution_id', $ids)
            ->orderByDesc('c.id')
            ->limit(100)
            ->get(['c.*', 'i.display_name as institution_name', 't.name as template_name']);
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
            ->selectRaw("SUM(CASE WHEN d.status IN ('sent','delivered','read') THEN 1 ELSE 0 END) as sent")
            ->selectRaw("SUM(CASE WHEN d.status = 'failed' THEN 1 ELSE 0 END) as failed")
            ->selectRaw("SUM(CASE WHEN d.status = 'suppressed' THEN 1 ELSE 0 END) as suppressed")
            ->selectRaw("SUM(CASE WHEN d.status IN ('queued','sending') THEN 1 ELSE 0 END) as pending")
            ->first();
        $deliverySummary->total = (int) ($deliverySummary->total ?? 0);
        $deliverySummary->sent = (int) ($deliverySummary->sent ?? 0);
        $deliverySummary->failed = (int) ($deliverySummary->failed ?? 0);
        $deliverySummary->suppressed = (int) ($deliverySummary->suppressed ?? 0);
        $deliverySummary->pending = (int) ($deliverySummary->pending ?? 0);
        $eligibleDeliveries = max(0, $deliverySummary->total - $deliverySummary->suppressed);
        $deliverySummary->success_rate = $eligibleDeliveries > 0
            ? round(($deliverySummary->sent / $eligibleDeliveries) * 100, 1)
            : 0;

        $isOwner = $roles->contains('OWNER');
        $canManageTemplates = $isOwner || $roles->intersect(['PRINCIPAL', 'BRANCH_ADMIN', 'COORDINATOR'])->isNotEmpty();
        $templates = DB::table('tagore_communication_templates')
            ->where(function ($query) use ($ids, $isOwner) {
                $query->whereIn('institution_id', $ids);
                if ($isOwner) {
                    $query->orWhereNull('institution_id');
                } else {
                    $query->orWhere(function ($global) {
                        $global->whereNull('institution_id')->where('status', 'approved');
                    });
                }
            })
            ->orderBy('name')
            ->limit(150)
            ->get();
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
            'deliverySummary', 'rateCards', 'isOwner', 'totalSpend', 'totalUnrated', 'templates', 'canManageTemplates'
        ));
    }

    public function showCampaign(Request $request, int $id): View
    {
        [$roles, $ids] = $this->context($request);
        abort_unless($roles->contains('OWNER') || $roles->contains('ACCOUNTS') || $roles->intersect(['PRINCIPAL', 'BRANCH_ADMIN', 'COORDINATOR'])->isNotEmpty(), 403);

        $campaign = DB::table('tagore_message_campaigns as c')
            ->join('tagore_institutions as i', 'i.id', '=', 'c.institution_id')
            ->where('c.id', $id)
            ->whereIn('c.institution_id', $ids)
            ->first(['c.*', 'i.display_name as institution_name']);
        abort_unless($campaign, 404);

        $deliverySummary = DB::table('tagore_message_deliveries')
            ->where('campaign_id', $id)
            ->selectRaw('COUNT(*) as total')
            ->selectRaw("SUM(CASE WHEN status IN ('sent','delivered','read') THEN 1 ELSE 0 END) as successful")
            ->selectRaw("SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed")
            ->selectRaw("SUM(CASE WHEN status = 'suppressed' THEN 1 ELSE 0 END) as suppressed")
            ->selectRaw("SUM(CASE WHEN status IN ('queued','sending') THEN 1 ELSE 0 END) as pending")
            ->first();

        $deliveries = DB::table('tagore_message_deliveries as d')
            ->join('users as u', 'u.id', '=', 'd.user_id')
            ->where('d.campaign_id', $id)
            ->orderByDesc('d.id')
            ->select([
                'd.id', 'd.channel', 'd.status', 'd.attempt_count', 'd.last_attempt_at',
                'd.sent_at', 'd.delivered_at', 'u.name as recipient_name',
            ])
            ->paginate(50)
            ->withQueryString();

        return view('tagore.communication.show', compact('campaign', 'deliverySummary', 'deliveries'));
    }

    public function previewAudience(Request $request)
    {
        [$roles, $ids] = $this->context($request);
        abort_unless($roles->contains('OWNER') || $roles->contains('ACCOUNTS') || $roles->intersect(['PRINCIPAL', 'BRANCH_ADMIN', 'COORDINATOR'])->isNotEmpty(), 403);
        $data = $request->validate([
            'institution_id' => 'required|integer', 'audience_json' => 'required|json',
            'message_type' => 'nullable|in:transactional,marketing',
            'channel' => 'nullable|in:email,sms,whatsapp,push',
        ]);
        $institutionId = (int) $data['institution_id'];
        $channel = $data['channel'] ?? 'email';
        abort_unless(in_array($institutionId, $ids, true), 403);
        $audience = json_decode($data['audience_json'], true);
        abort_unless(is_array($audience) && (!empty($audience['user_ids']) || !empty($audience['usergroup_ids'])), 422, 'Select recipient IDs or user groups.');
        $schoolId = DB::table('tagore_institutions')->where('id', $institutionId)->value('school_id');
        abort_unless($schoolId, 422, 'The selected institution is not linked to an active school.');
        $query = DB::table('users')->whereNull('deleted_at')->where('school_id', $schoolId);
        $requestedIds = array_values(array_unique(array_filter(array_map('intval', (array) ($audience['user_ids'] ?? [])), fn ($id) => $id > 0)));
        if (!empty($audience['user_ids'])) {
            abort_unless($requestedIds !== [], 422, 'Recipient IDs must contain positive user IDs.');
            $query->whereIn('id', $requestedIds);
        }
        $groupIds = array_values(array_unique(array_filter(array_map('intval', (array) ($audience['usergroup_ids'] ?? [])), fn ($id) => $id > 0)));
        if (!empty($audience['usergroup_ids'])) {
            abort_unless($groupIds !== [], 422, 'User group IDs must contain positive IDs.');
            $query->whereIn('usergroup_id', $groupIds);
        }
        $count = (clone $query)->count();
        $matchedIds = $requestedIds ? (clone $query)->whereIn('id', $requestedIds)->count() : null;
        $eligibleCount = $count;
        if (($data['message_type'] ?? 'transactional') === 'marketing') {
            $eligibleCount = (clone $query)->whereExists(function ($consent) use ($institutionId, $channel) {
                $consent->selectRaw('1')->from('tagore_communication_preferences as cp')
                    ->whereColumn('cp.user_id', 'users.id')->where('cp.institution_id', $institutionId)
                    ->where('cp.channel', $channel)->where('cp.purpose', 'marketing')->where('cp.status', 'opted_in');
            })->count();
        }

        return response()->json([
            'recipient_count' => $count,
            'eligible_recipient_count' => $eligibleCount,
            'suppressed_for_missing_consent' => max(0, $count - $eligibleCount),
            'requested_user_ids' => count($requestedIds),
            'matched_user_ids' => $matchedIds,
            'excluded_user_ids' => $matchedIds === null ? 0 : max(0, count($requestedIds) - $matchedIds),
            'institution_id' => $institutionId,
        ]);
    }

    public function twilioStatus(Request $request)
    {
        $authToken = (string) config('services.twilio.token');
        abort_unless($authToken !== '', 503, 'Twilio status callbacks are not configured.');
        $signature = (string) $request->header('X-Twilio-Signature', '');
        $callbackUrl = rtrim((string) config('app.url'), '/') . '/tagore/communications/twilio/status';
        $validator = new \Twilio\Security\RequestValidator($authToken);
        abort_unless($signature !== '' && $validator->validate($signature, $callbackUrl, $request->post()), 403, 'Invalid provider callback signature.');

        $data = $request->validate([
            'MessageSid' => ['required', 'string', 'max:80'],
            'MessageStatus' => ['required', 'string', 'max:40'],
            'ErrorCode' => ['nullable', 'string', 'max:40'],
            'ErrorMessage' => ['nullable', 'string', 'max:1000'],
        ]);
        $delivery = DB::table('tagore_message_deliveries')
            ->where('provider_reference', $data['MessageSid'])
            ->whereIn('channel', ['sms', 'whatsapp'])->first();
        abort_unless($delivery, 404, 'No communication delivery matches this provider message.');

        $providerStatus = strtolower($data['MessageStatus']);
        $mapped = match ($providerStatus) {
            'accepted', 'queued', 'sending' => 'sending',
            'sent' => 'sent',
            'delivered' => 'delivered',
            'read' => 'read',
            'undelivered', 'failed' => 'failed',
            default => null,
        };
        abort_unless($mapped, 422, 'Unsupported Twilio message status.');

        $payload = $request->post();
        $payloadHash = hash('sha256', json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '');
        DB::transaction(function () use ($delivery, $providerStatus, $mapped, $data, $payload, $payloadHash): void {
            $inserted = DB::table('tagore_communication_provider_events')->insertOrIgnore([
                'provider' => 'twilio', 'provider_reference' => $data['MessageSid'],
                'provider_status' => $providerStatus, 'payload_hash' => $payloadHash,
                'payload_json' => json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                'received_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($inserted !== 1) return;

            $current = DB::table('tagore_message_deliveries')->where('id', $delivery->id)->lockForUpdate()->first();
            $rank = ['queued' => 0, 'sending' => 1, 'sent' => 2, 'delivered' => 3, 'read' => 4, 'failed' => 4];
            if (($rank[$mapped] ?? -1) < ($rank[$current->status] ?? -1) || in_array($current->status, ['failed', 'read'], true)) return;

            $updates = ['status' => $mapped, 'updated_at' => now()];
            if (in_array($mapped, ['delivered', 'read'], true)) $updates['delivered_at'] = $current->delivered_at ?: now();
            if ($mapped === 'failed') $updates['error'] = trim((string) ($data['ErrorCode'] ?? '') . ' ' . (string) ($data['ErrorMessage'] ?? 'Provider reported delivery failure.'));
            DB::table('tagore_message_deliveries')->where('id', $delivery->id)->update($updates);

            $counts = DB::table('tagore_message_deliveries')->where('campaign_id', $delivery->campaign_id)
                ->selectRaw("SUM(CASE WHEN status IN ('sent','delivered','read') THEN 1 ELSE 0 END) as sent_count")
                ->selectRaw("SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as failed_count")->first();
            DB::table('tagore_message_campaigns')->where('id', $delivery->campaign_id)->update([
                'sent_count' => (int) ($counts->sent_count ?? 0),
                'failed_count' => (int) ($counts->failed_count ?? 0), 'updated_at' => now(),
            ]);
        });

        return response()->json(['ok' => true]);
    }

    public function create(Request $request)
    {
        [$roles, $ids] = $this->context($request);
        abort_unless($roles->contains('OWNER') || $roles->contains('ACCOUNTS') || $roles->intersect(['PRINCIPAL', 'BRANCH_ADMIN', 'COORDINATOR'])->isNotEmpty(), 403);
        $data = $request->validate([
            'institution_id' => 'required|integer',
            'title' => 'required|string|max:190',
            'channel' => 'required|in:email,sms,whatsapp,push',
            'message_type' => 'nullable|in:transactional,marketing',
            'audience_json' => 'required|json',
            'template_id' => 'nullable|integer',
            'message' => 'nullable|string|max:10000',
            'scheduled_at' => 'nullable|date',
        ]);
        $institutionId = (int) $data['institution_id'];
        abort_unless(in_array($institutionId, $ids, true), 403);
        $templateId = null;
        $templateFingerprint = null;
        $message = trim((string) ($data['message'] ?? ''));
        if (!empty($data['template_id'])) {
            $template = DB::table('tagore_communication_templates')
                ->where('id', (int) $data['template_id'])
                ->where('channel', $data['channel'])
                ->where('status', 'approved')
                ->where(function ($query) use ($institutionId) {
                    $query->whereNull('institution_id')->orWhere('institution_id', $institutionId);
                })
                ->first();
            abort_unless($template, 422, 'Select an approved template for this channel and institution.');
            $templateId = (int) $template->id;
            $templateFingerprint = CommunicationTemplateFingerprint::calculate($template);
            $message = (string) $template->body;
        }
        abort_if(in_array($data['channel'], ['sms', 'whatsapp'], true) && $templateId === null, 422, 'SMS and WhatsApp campaigns require an approved registered template.');
        abort_unless($message !== '', 422, 'Enter a message or select an approved template.');
        $audience = json_decode($data['audience_json'], true);
        abort_unless(is_array($audience), 422, 'Audience JSON must be an object/array.');
        abort_unless(!empty($audience['user_ids']) || !empty($audience['usergroup_ids']), 422, 'Choose explicit recipient IDs or user groups; blank audiences are blocked.');
        $schoolId = DB::table('tagore_institutions')->where('id', $institutionId)->value('school_id');
        abort_unless($schoolId, 422, 'The selected institution is not linked to an active school.');
        $recipientQuery = DB::table('users')->whereNull('deleted_at')->where('school_id', $schoolId);
        if (!empty($audience['user_ids'])) {
            $userIds = array_values(array_unique(array_filter(array_map('intval', (array) $audience['user_ids']), fn ($id) => $id > 0)));
            abort_unless($userIds !== [], 422, 'Recipient IDs must contain positive user IDs.');
            $recipientQuery->whereIn('id', $userIds);
        }
        if (!empty($audience['usergroup_ids'])) {
            $groupIds = array_values(array_unique(array_filter(array_map('intval', (array) $audience['usergroup_ids']), fn ($id) => $id > 0)));
            abort_unless($groupIds !== [], 422, 'User group IDs must contain positive IDs.');
            $recipientQuery->whereIn('usergroup_id', $groupIds);
        }
        abort_if($recipientQuery->count() < 1, 422, 'The selected audience has no active recipients in this institution.');

        $status = empty($data['scheduled_at']) ? 'queued' : 'scheduled';
        $id = DB::table('tagore_message_campaigns')->insertGetId([
            'institution_id' => $institutionId,
            'title' => $data['title'],
            'channel' => $data['channel'],
            'message_type' => $data['message_type'] ?? 'transactional',
            'template_id' => $templateId,
            'template_fingerprint' => $templateFingerprint,
            'audience_json' => $data['audience_json'],
            'message' => $message,
            'scheduled_at' => $data['scheduled_at'] ?? null,
            'status' => $status,
            'created_by' => $request->user()->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($status === 'queued') {
            ProcessCommunicationCampaign::dispatch($id);
        }

        return back()->with('success', $status === 'queued'
            ? 'Communication campaign queued for delivery (#' . $id . ').'
            : 'Communication campaign scheduled (#' . $id . ').');
    }

    public function send(Request $request, int $id, CommunicationService $service)
    {
        [$roles, $ids] = $this->context($request);
        abort_unless($roles->contains('OWNER') || $roles->contains('ACCOUNTS') || $roles->intersect(['PRINCIPAL', 'BRANCH_ADMIN', 'COORDINATOR'])->isNotEmpty(), 403);
        $campaign = DB::table('tagore_message_campaigns')->where('id', $id)->whereIn('institution_id', $ids)->first();
        abort_unless($campaign, 404);
        abort_if(in_array($campaign->status, ['sent', 'failed', 'suppressed'], true), 422, 'This campaign is already in a terminal state.');
        ProcessCommunicationCampaign::dispatch($id);
        return back()->with('success', 'Campaign queued for background delivery. Track recipient-level status in the campaign report.');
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

    public function storeTemplate(Request $request)
    {
        return $this->persistTemplate($request);
    }

    public function updateTemplate(Request $request, int $templateId)
    {
        return $this->persistTemplate($request, $templateId);
    }

    private function persistTemplate(Request $request, ?int $templateId = null)
    {
        [$roles, $ids] = $this->context($request);
        $isOwner = $roles->contains('OWNER');
        abort_unless($isOwner || $roles->intersect(['PRINCIPAL', 'BRANCH_ADMIN', 'COORDINATOR'])->isNotEmpty(), 403);

        $existing = null;
        if ($templateId !== null) {
            $existing = DB::table('tagore_communication_templates')->where('id', $templateId)->first();
            abort_unless($existing, 404);
            if ($existing->institution_id === null) {
                abort_unless($isOwner, 403);
            } else {
                abort_unless(in_array((int) $existing->institution_id, $ids, true), 403);
            }
        }

        $data = $request->validate([
            'institution_id' => 'nullable|integer',
            'name' => 'required|string|max:120',
            'channel' => 'required|in:email,sms,whatsapp,push',
            'provider' => 'required|in:smtp,twilio,firebase',
            'subject' => 'nullable|string|max:190',
            'body' => 'required|string|max:10000',
            'language' => ['required', 'string', 'max:12', 'regex:/^[a-z]{2}(?:-[A-Z]{2})?$/'],
            'provider_template_id' => 'nullable|string|max:120',
            'dlt_entity_id' => 'nullable|string|max:80',
            'dlt_template_id' => 'nullable|string|max:120',
            'sender_id' => ['nullable', 'string', 'max:32', 'regex:/^[A-Za-z0-9]{3,32}$/'],
            'status' => 'required|in:draft,pending,approved,disabled',
        ]);

        $institutionId = empty($data['institution_id']) ? null : (int) $data['institution_id'];
        if ($institutionId === null) {
            abort_unless($isOwner, 403, 'Only the Owner can create or manage group-wide templates.');
        } else {
            abort_unless(in_array($institutionId, $ids, true), 403);
        }

        $expectedProvider = match ($data['channel']) {
            'email' => 'smtp',
            'sms', 'whatsapp' => 'twilio',
            'push' => 'firebase',
        };
        abort_unless($data['provider'] === $expectedProvider, 422, 'Provider must match the selected channel.');

        preg_match_all('/{{\s*([a-z_]+)\s*}}/', $data['body'], $matches);
        $allowedVariables = ['name', 'first_name', 'institution'];
        $unknownVariables = array_diff(array_unique($matches[1] ?? []), $allowedVariables);
        abort_unless($unknownVariables === [], 422, 'Supported template variables are {{name}}, {{first_name}} and {{institution}}.');

        if ($data['status'] === 'approved' && $data['channel'] === 'sms') {
            abort_unless($data['dlt_entity_id'] && $data['dlt_template_id'] && $data['sender_id'], 422, 'Approved SMS templates require DLT entity ID, DLT template ID and sender ID.');
            abort_unless(preg_match('/^\\d{10,25}$/', $data['dlt_entity_id']) === 1 && preg_match('/^\\d{10,25}$/', $data['dlt_template_id']) === 1 && preg_match('/^[A-Z0-9]{6}$/', $data['sender_id']) === 1, 422, 'DLT IDs must be numeric references and the registered sender ID must be six uppercase alphanumeric characters.');
        }
        if ($data['status'] === 'approved' && $data['channel'] === 'whatsapp') {
            abort_unless(is_string($data['provider_template_id']) && preg_match('/^HX[A-Za-z0-9]{32}$/', $data['provider_template_id']) === 1, 422, 'Approved WhatsApp templates require a valid Twilio Content SID (HX plus 32 characters).');
        }

        $values = [
            'institution_id' => $institutionId,
            'name' => $data['name'],
            'channel' => $data['channel'],
            'provider' => $data['provider'],
            'subject' => $data['subject'] ?? null,
            'body' => $data['body'],
            'language' => $data['language'],
            'provider_template_id' => $data['provider_template_id'] ?? null,
            'dlt_entity_id' => $data['dlt_entity_id'] ?? null,
            'dlt_template_id' => $data['dlt_template_id'] ?? null,
            'sender_id' => $data['sender_id'] ?? null,
            'status' => $data['status'],
            'updated_by' => $request->user()->id,
            'updated_at' => now(),
        ];

        if ($existing) {
            DB::table('tagore_communication_templates')->where('id', $templateId)->update($values);
            $message = 'Communication template updated.';
        } else {
            DB::table('tagore_communication_templates')->insert($values + [
                'created_by' => $request->user()->id,
                'created_at' => now(),
            ]);
            $message = 'Communication template saved.';
        }

        return back()->with('success', $message);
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