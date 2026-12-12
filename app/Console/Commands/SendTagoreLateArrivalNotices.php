<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SendTagoreLateArrivalNotices extends Command
{
    protected $signature = 'tagore:attendance:late-arrival-notices';
    protected $description = 'Send idempotent in-app late-arrival alerts to linked active parents.';

    public function handle(): int
    {
        $records = DB::table('tagore_student_late_arrivals as a')
            ->join('users as student', 'student.id', '=', 'a.student_id')
            ->join('tagore_parent_students as ps', 'ps.student_id', '=', 'a.student_id')
            ->join('users as parent', 'parent.id', '=', 'ps.parent_user_id')
            ->join('tagore_institutions as i', 'i.id', '=', 'a.institution_id')
            ->where('i.status', 'active')->whereNull('i.deleted_at')
            ->where('ps.status', 'active')->where('student.status', 'active')->where('parent.status', 'active')
            ->whereNull('student.deleted_at')->whereNull('parent.deleted_at')
            ->whereDate('a.arrival_date', '>=', today()->subDays(14))
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')->from('tagore_student_late_arrival_notices as n')
                    ->whereColumn('n.late_arrival_id', 'a.id')->whereColumn('n.recipient_user_id', 'parent.id');
            })
            ->orderBy('a.id')->get([
                'a.id as arrival_id', 'a.arrival_date', 'a.session', 'a.arrived_at', 'a.minutes_late',
                'student.name as student_name', 'parent.id as parent_user_id',
            ]);
        $sent = 0;
        foreach ($records as $record) {
            $created = DB::transaction(function () use ($record) {
                $inserted = DB::table('tagore_student_late_arrival_notices')->insertOrIgnore([
                    'late_arrival_id' => $record->arrival_id, 'recipient_user_id' => $record->parent_user_id,
                    'sent_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
                if ($inserted !== 1) return false;
                DB::table('notifications')->insert([
                    'id' => (string) Str::uuid(), 'type' => \App\Notifications\NewMessageNotification::class,
                    'notifiable_type' => \App\Models\User::class, 'notifiable_id' => $record->parent_user_id,
                    'data' => json_encode(['data' => [
                        'title' => 'Student late-arrival alert',
                        'message' => $record->student_name.' arrived '.$record->minutes_late.' minutes late for the '.($record->session === 'afternoon' ? 'afternoon' : 'morning').' session on '.$record->arrival_date.' at '.$record->arrived_at.'.',
                        'url' => '/tagore/attendance/late-arrivals',
                    ]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'read_at' => null, 'created_at' => now(), 'updated_at' => now(),
                ]);
                return true;
            }, 3);
            if ($created) $sent++;
        }
        $this->info("Student late-arrival notices delivered in-app: {$sent}.");
        return self::SUCCESS;
    }
}
