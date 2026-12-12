<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class SendTagoreDailyAttendanceNotices extends Command
{
    protected $signature = 'tagore:attendance:absence-notices';
    protected $description = 'Send idempotent in-app absence notices to linked parents for recorded student absences.';

    public function handle(): int
    {
        $fromDate=today()->subDays(7)->toDateString();
        $toDate=today()->toDateString();
        $sent=0;

        $records=DB::table('attendances as a')
            ->join('users as student','student.id','=','a.user_id')
            ->join('tagore_parent_students as ps','ps.student_id','=','a.user_id')
            ->join('users as parent','parent.id','=','ps.parent_user_id')
            ->leftJoin('absent_reasons as reason','reason.id','=','a.reason_id')
            ->where('a.status',0)->whereNull('a.deleted_at')
            ->whereBetween(DB::raw('DATE(a.date)'),[$fromDate,$toDate])
            ->where('student.usergroup_id',6)->where('student.status','active')->whereNull('student.deleted_at')
            ->where('parent.status','active')->whereNull('parent.deleted_at')
            ->where('ps.status','active')
            ->whereExists(function($query){
                $query->selectRaw('1')->from('tagore_institutions as i')
                    ->whereColumn('i.school_id','a.school_id')
                    ->where('i.status','active')->whereNull('i.deleted_at');
            })
            ->orderBy('a.id')->orderBy('parent.id')
            ->distinct()
            ->get([
                'a.id as attendance_id','a.user_id as student_id','a.date','a.session',
                'student.name as student_name','parent.id as parent_user_id',
                'reason.title as reason_title',
            ]);

        foreach($records as $record){
            $noticeDate=Carbon::parse($record->date)->toDateString();
            $delivered=DB::transaction(function() use($record,$noticeDate){
                $inserted=DB::table('tagore_attendance_notices')->insertOrIgnore([
                'attendance_id'=>$record->attendance_id,
                'recipient_user_id'=>$record->parent_user_id,
                'notice_date'=>$noticeDate,
                'created_at'=>now(),
            ]);
                if($inserted!==1) return false;

            $session=strtolower((string)$record->session)==='afternoon'?'afternoon':'morning';
            $reason=$record->reason_title ? ' Recorded reason: '.$record->reason_title.'.' : '';
            DB::table('notifications')->insert([
                'id'=>(string)Str::uuid(),
                'type'=>\App\Notifications\NewMessageNotification::class,
                'notifiable_type'=>\App\Models\User::class,
                'notifiable_id'=>$record->parent_user_id,
                'data'=>json_encode(['data'=>[
                    'title'=>'Student absence alert',
                    'message'=>$record->student_name.' was marked absent for the '.$session.' session on '.$noticeDate.'.'.$reason,
                    'url'=>'/tagore/attendance/corrections',
                ]],JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES),
                'read_at'=>null,
                'created_at'=>now(),
                'updated_at'=>now(),
            ]);
                return true;
            },3);
            if($delivered) $sent++;
        }

        $this->info("Student absence notices from {$fromDate} to {$toDate}: {$sent} delivered in-app.");
        return self::SUCCESS;
    }
}
