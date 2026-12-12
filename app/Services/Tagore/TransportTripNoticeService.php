<?php

namespace App\Services\Tagore;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TransportTripNoticeService
{
    public function notify(int $tripId, string $eventType, string $title, string $message, ?int $studentId = null): int
    {
        $trip = DB::table('tagore_transport_trips')->where('id', $tripId)->first();
        if (!$trip) return 0;
        $assignments = DB::table('tagore_transport_assignments as a')
            ->join('users as student', 'student.id', '=', 'a.student_id')
            ->where('a.route_id', $trip->route_id)->where('a.institution_id', $trip->institution_id)
            ->where('a.status', 'active')->where('student.usergroup_id', 6)
            ->where('student.status', 'active')->whereNull('student.deleted_at');
        if ($studentId !== null) $assignments->where('a.student_id', $studentId);
        $parentIds = DB::table('tagore_parent_students as ps')
            ->joinSub($assignments->select('a.student_id', 'student.school_id')->distinct(), 'assigned', fn ($join) => $join->on('assigned.student_id', '=', 'ps.student_id'))
            ->join('users as parent', 'parent.id', '=', 'ps.parent_user_id')
            ->whereColumn('parent.school_id', 'assigned.school_id')
            ->where('ps.status', 'active')->where('parent.usergroup_id', 7)
            ->where('parent.status', 'active')->whereNull('parent.deleted_at')
            ->distinct()->pluck('parent.id');
        $delivered = 0;
        foreach ($parentIds as $parentId) {
            $created = DB::transaction(function () use ($trip, $tripId, $eventType, $title, $message, $parentId) {
                $inserted = DB::table('tagore_transport_trip_notices')->insertOrIgnore([
                    'trip_id' => $tripId, 'institution_id' => $trip->institution_id,
                    'recipient_user_id' => $parentId, 'event_type' => $eventType,
                    'created_at' => now(),
                ]);
                if ($inserted !== 1) return false;
                DB::table('notifications')->insert([
                    'id' => (string) Str::uuid(), 'type' => \App\Notifications\NewMessageNotification::class,
                    'notifiable_type' => \App\Models\User::class, 'notifiable_id' => $parentId,
                    'data' => json_encode(['data' => ['title' => $title, 'message' => $message, 'url' => route('tagore.parent.dashboard')]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'read_at' => null, 'created_at' => now(), 'updated_at' => now(),
                ]);
                return true;
            }, 3);
            if ($created) $delivered++;
        }
        return $delivered;
    }
}