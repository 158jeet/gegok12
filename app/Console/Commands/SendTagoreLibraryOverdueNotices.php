<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SendTagoreLibraryOverdueNotices extends Command
{
    protected $signature = 'tagore:library:overdue-notices';
    protected $description = 'Send idempotent in-app overdue loan reminders to borrowers and linked parents.';

    public function handle(): int
    {
        $noticeDate = today()->toDateString();
        $sent = 0;
        $loans = DB::table('books_lending as l')
            ->join('books as b', function ($join) {
                $join->on('b.id', '=', 'l.book_id')->orOn(function ($legacy) {
                    $legacy->on('b.book_code', '=', 'l.book_code_no')->whereNull('l.book_id');
                });
            })
            ->join('users as borrower', 'borrower.id', '=', 'l.user_id')
            ->join('tagore_institutions as i', 'i.school_id', '=', 'b.school_id')
            ->whereColumn('borrower.school_id', 'b.school_id')
            ->where('l.status', 'pending')->whereNull('l.deleted_at')
            ->whereDate('l.due_date', '<', $noticeDate)
            ->where('i.status', 'active')->whereNull('i.deleted_at')
            ->orderBy('l.id')->get(['l.id as lending_id', 'l.user_id', 'l.due_date', 'b.title', 'i.id as institution_id']);

        foreach ($loans as $loan) {
            $recipients = collect([(int) $loan->user_id])->merge(
                DB::table('tagore_parent_students')->where('student_id', $loan->user_id)
                    ->where('status', 'active')->pluck('parent_user_id')->map(fn ($id) => (int) $id)
            )->unique()->values();

            foreach ($recipients as $recipientId) {
                $inserted = DB::table('tagore_library_overdue_notices')->insertOrIgnore([
                    'lending_id' => $loan->lending_id,
                    'recipient_user_id' => $recipientId,
                    'notice_date' => $noticeDate,
                    'created_at' => now(),
                ]);
                if ($inserted !== 1) continue;

                DB::table('notifications')->insert([
                    'id' => (string) Str::uuid(),
                    'type' => \App\Notifications\NewMessageNotification::class,
                    'notifiable_type' => \App\Models\User::class,
                    'notifiable_id' => $recipientId,
                    'data' => json_encode(['data' => [
                        'title' => 'Library book overdue',
                        'message' => $loan->title.' was due on '.$loan->due_date.'. Please return it to the library.',
                        'url' => '/tagore/library',
                    ]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'read_at' => null, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $sent++;
            }
        }

        $this->info("Library overdue reminders for {$noticeDate}: {$sent} delivered in-app.");
        return self::SUCCESS;
    }
}
