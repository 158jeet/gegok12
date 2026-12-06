<?php

namespace App\\Http\\Controllers\\Tagore;

use App\\Http\\Controllers\\Controller;
use App\\Models\\User;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;
use Illuminate\\View\\View;

class InboxController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();
        abort_unless($user, 401);

        $base = DB::table('notifications')
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $user->id);
        $unreadCount = (clone $base)->whereNull('read_at')->count();
        $notifications = (clone $base)->orderByRaw('CASE WHEN read_at IS NULL THEN 0 ELSE 1 END')
            ->orderByDesc('created_at')->paginate(30)->withQueryString();

        $notifications->getCollection()->transform(function ($notification) {
            $data = json_decode((string) $notification->data, true);
            $data = is_array($data) ? $data : [];
            $payload = $data['data'] ?? $data;
            if (!is_array($payload)) $payload = ['message' => (string) $payload];
            $notification->display_title = (string) ($payload['title'] ?? $payload['subject'] ?? 'School notification');
            $notification->display_message = (string) ($payload['message'] ?? $payload['body'] ?? $payload['data'] ?? 'You have a new notification.');
            $notification->action_url = isset($payload['url']) && is_string($payload['url']) && str_starts_with($payload['url'], '/') && !str_starts_with($payload['url'], '//')
                ? $payload['url'] : null;
            return $notification;
        });

        return view('tagore.inbox.index', compact('notifications', 'unreadCount'));
    }

    public function markRead(Request $request, string $notificationId)
    {
        $updated = DB::table('notifications')
            ->where('id', $notificationId)
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);
        abort_unless($updated === 1 || DB::table('notifications')
            ->where('id', $notificationId)
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $request->user()->id)
            ->exists(), 404);

        return back()->with('success', 'Notification marked as read.');
    }

    public function markAllRead(Request $request)
    {
        $updated = DB::table('notifications')
            ->where('notifiable_type', User::class)
            ->where('notifiable_id', $request->user()->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return back()->with('success', $updated.' notification(s) marked as read.');
    }
}
