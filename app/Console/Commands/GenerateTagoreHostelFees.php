<?php

namespace App\Console\Commands;

use App\Services\Tagore\FeeService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class GenerateTagoreHostelFees extends Command
{
    protected $signature = 'tagore:hostel-fees:generate';
    protected $description = 'Generate the current monthly hostel fee demand once per active resident allocation.';

    public function handle(FeeService $fees): int
    {
        $period = now()->startOfMonth()->toDateString();
        $allocations = DB::table('tagore_hostel_allocations as a')
            ->join('tagore_hostel_rooms as r', 'r.id', '=', 'a.room_id')
            ->join('tagore_institutions as i', 'i.id', '=', 'r.institution_id')
            ->join('users as u', 'u.id', '=', 'a.student_id')
            ->where('r.status', 'active')
            ->where('i.status', 'active')
            ->whereDate('a.check_in', '<=', Carbon::parse($period)->endOfMonth()->toDateString())
            ->where(function ($query) use ($period) {
                $query->where('a.status', 'active')
                    ->orWhere(function ($checkedOut) use ($period) {
                        $checkedOut->where('a.status', 'checked_out')
                            ->whereNotNull('a.check_out')
                            ->whereDate('a.check_out', '>=', $period);
                    });
            })
            ->where('r.fee', '>', 0)
            ->orderBy('a.id')
            ->get([
                'a.id as allocation_id', 'a.student_id', 'a.check_in',
                'r.institution_id', 'r.fee', 'r.hostel_name', 'r.room_no',
                'i.school_id',
            ]);

        $created = 0;
        $skipped = 0;
        foreach ($allocations as $allocation) {
            if (Carbon::parse($allocation->check_in)->startOfMonth()->gt(Carbon::parse($period))) {
                $skipped++;
                continue;
            }

            DB::transaction(function () use ($allocation, $period, $fees, &$created, &$skipped) {
                $locked = DB::table('tagore_hostel_allocations')
                    ->where('id', $allocation->allocation_id)
                    ->lockForUpdate()->first();
                if (!$locked || DB::table('tagore_hostel_fee_cycles')
                    ->where('allocation_id', $allocation->allocation_id)
                    ->whereDate('billing_period', $period)->exists()) {
                    $skipped++;
                    return;
                }

                $academicYearId = DB::table('academic_years')
                    ->where('school_id', $allocation->school_id)
                    ->whereDate('start_date', '<=', $period)
                    ->whereDate('end_date', '>=', $period)
                    ->value('id');

                $amount = round((float) $allocation->fee, 2);
                $obligationId = $fees->createObligation(
                    (int) $allocation->student_id,
                    (int) $allocation->institution_id,
                    [
                        'academic_year_id' => $academicYearId ? (int) $academicYearId : null,
                        'due_date' => $period,
                        'items' => [[
                            'fee_head' => 'Hostel accommodation',
                            'code' => 'HOSTEL-MONTHLY',
                            'gross_amount' => $amount,
                            'metadata' => [
                                'source' => 'hostel_allocation',
                                'allocation_id' => (int) $allocation->allocation_id,
                                'billing_period' => $period,
                                'hostel_name' => $allocation->hostel_name,
                                'room_no' => $allocation->room_no,
                            ],
                        ]],
                        'gross_amount' => $amount,
                    ],
                    null
                );

                DB::table('tagore_hostel_fee_cycles')->insert([
                    'allocation_id' => $allocation->allocation_id,
                    'fee_obligation_id' => $obligationId,
                    'billing_period' => $period,
                    'amount' => $amount,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $created++;
            });
        }

        $this->info("Hostel fee cycle {$period}: {$created} created, {$skipped} skipped.");
        return self::SUCCESS;
    }
}
