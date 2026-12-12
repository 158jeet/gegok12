<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Str;
use Tests\TestCase;

class TagoreLibraryFineAndRenewalTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DB::beginTransaction();
    }

    protected function tearDown(): void
    {
        if (DB::transactionLevel() > 0) DB::rollBack();
        parent::tearDown();
    }

    private function configureLibraryFinanceMapping(User $owner, int $institutionId): array
    {
        $incomeId=DB::table('tagore_finance_accounts')->insertGetId([
            'institution_id'=>$institutionId,'code'=>'QA-LIB-INCOME-'.bin2hex(random_bytes(3)),
            'name'=>'QA Library Fine Income','account_type'=>'income','normal_balance'=>'credit',
            'opening_balance'=>0,'status'=>'active','created_at'=>now(),'updated_at'=>now(),
        ]);
        $cashId=DB::table('tagore_finance_accounts')->insertGetId([
            'institution_id'=>$institutionId,'code'=>'QA-LIB-CASH-'.bin2hex(random_bytes(3)),
            'name'=>'QA Library Cash','account_type'=>'asset','normal_balance'=>'debit',
            'opening_balance'=>0,'status'=>'active','created_at'=>now(),'updated_at'=>now(),
        ]);
        $noncashId=DB::table('tagore_finance_accounts')->insertGetId([
            'institution_id'=>$institutionId,'code'=>'QA-LIB-BANK-'.bin2hex(random_bytes(3)),
            'name'=>'QA Library Bank Clearing','account_type'=>'asset','normal_balance'=>'debit',
            'opening_balance'=>0,'status'=>'active','created_at'=>now(),'updated_at'=>now(),
        ]);

        $this->actingAs($owner)->post(route('tagore.library.finance-mapping'),[
            'institution_id'=>$institutionId,
            'fine_income_account_id'=>$incomeId,
            'cash_account_id'=>$cashId,
            'noncash_account_id'=>$noncashId,
        ])->assertRedirect()->assertSessionHas('success');

        return [$incomeId,$cashId,$noncashId];
    }

    private function issuedLoan(): array
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $yearId = (int) DB::table('academic_years')->where('school_id', $institution->school_id)
            ->where('status', 1)->whereNull('deleted_at')->value('id');
        $categoryId = (int) DB::table('books_category')->where('school_id', $institution->school_id)->value('id');
        $student = User::factory()->create(['school_id' => $institution->school_id, 'usergroup_id' => 6, 'name' => 'Fine QA '.Str::uuid()]);
        $cardNo = random_int(10000000, 99999999);
        DB::table('library_card')->insert([
            'school_id' => $institution->school_id, 'user_id' => $student->id, 'library_card_no' => $cardNo,
            'book_limit' => 2, 'status' => 1, 'expiry_date' => today()->addYear()->toDateString(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $bookId = DB::table('books')->insertGetId([
            'school_id' => $institution->school_id, 'academic_year_id' => $yearId, 'category_id' => $categoryId,
            'book_code' => (string) random_int(100000, 999999), 'title' => 'Fine test '.Str::uuid(),
            'author' => 'Tagore QA', 'isbn_number' => random_int(1000000000, 9999999999),
            'availability' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($owner)->post(route('tagore.library.issue'), [
            'institution_id' => $institution->id, 'book_id' => $bookId, 'borrower_id' => $student->id,
            'library_card_no' => $cardNo, 'due_date' => today()->addDays(14)->toDateString(),
        ])->assertRedirect()->assertSessionHas('success');
        $loan = DB::table('books_lending')->where('book_id', $bookId)->firstOrFail();
        return [$owner, $institution, $student, $bookId, $loan];
    }

    public function test_overdue_return_assesses_fine_and_accepts_partial_then_final_payment(): void
    {
        [$owner, $institution, $student, $bookId, $loan] = $this->issuedLoan();
        [$incomeAccountId,$cashAccountId,$noncashAccountId]=$this->configureLibraryFinanceMapping($owner,(int)$institution->id);
        DB::table('books_lending')->where('id', $loan->id)->update(['due_date' => today()->subDay()->toDateString()]);
        $this->actingAs($owner)->patch(route('tagore.library.return', $loan->id))
            ->assertRedirect()->assertSessionHas('success');
        $fine = DB::table('tagore_library_fines')->where('lending_id', $loan->id)->firstOrFail();
        $this->assertSame('5.00', number_format((float) $fine->amount, 2, '.', ''));
        $this->assertSame('unpaid', $fine->status);
        $this->actingAs($owner)->post(route('tagore.library.fines.pay', $fine->id), [
            'amount' => 2.50, 'payment_method' => 'cash', 'reference' => 'LIB-FINE-TEST-1',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('tagore_library_fines', ['id' => $fine->id, 'paid_amount' => '2.50', 'status' => 'partially_paid']);
        $partialPayment=DB::table('tagore_library_fine_payments')->where('fine_id',$fine->id)->orderBy('id')->firstOrFail();
        $this->assertNotNull($partialPayment->finance_journal_id);
        $this->assertDatabaseHas('tagore_finance_journals',['id'=>$partialPayment->finance_journal_id,'source_key'=>'library-fine-payment:'.$partialPayment->id,'status'=>'posted']);
        $partialLines=DB::table('tagore_finance_journal_lines')->where('journal_id',$partialPayment->finance_journal_id)->get()->keyBy('account_id');
        $this->assertEquals(2.50,(float)$partialLines->get($cashAccountId)->debit);
        $this->assertEquals(2.50,(float)$partialLines->get($incomeAccountId)->credit);
        $this->actingAs($owner)->post(route('tagore.library.fines.pay', $fine->id), [
            'amount' => 2.50, 'payment_method' => 'upi', 'reference' => 'LIB-FINE-TEST-2',
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('tagore_library_fines', ['id' => $fine->id, 'paid_amount' => '5.00', 'status' => 'paid']);
        $this->assertSame(2, DB::table('tagore_library_fine_payments')->where('fine_id', $fine->id)->count());
        $finalPayment=DB::table('tagore_library_fine_payments')->where('fine_id',$fine->id)->orderByDesc('id')->firstOrFail();
        $finalLines=DB::table('tagore_finance_journal_lines')->where('journal_id',$finalPayment->finance_journal_id)->get()->keyBy('account_id');
        $this->assertEquals(2.50,(float)$finalLines->get($noncashAccountId)->debit);
        $this->assertEquals(2.50,(float)$finalLines->get($incomeAccountId)->credit);
    }

    public function test_fine_payment_is_rejected_until_finance_accounts_are_mapped(): void
    {
        [$owner, $institution, $student, $bookId, $loan] = $this->issuedLoan();
        DB::table('books_lending')->where('id', $loan->id)->update(['due_date' => today()->subDay()->toDateString()]);
        $this->actingAs($owner)->patch(route('tagore.library.return', $loan->id));
        $fine = DB::table('tagore_library_fines')->where('lending_id', $loan->id)->firstOrFail();

        $this->actingAs($owner)->post(route('tagore.library.fines.pay', $fine->id), [
            'amount' => 1.00, 'payment_method' => 'cash', 'reference' => 'NO-MAP',
        ])->assertStatus(422);

        $this->assertSame(0, DB::table('tagore_library_fine_payments')->where('fine_id', $fine->id)->count());
        $this->assertDatabaseHas('tagore_library_fines', ['id' => $fine->id, 'paid_amount' => '0.00', 'status' => 'unpaid']);
    }

    public function test_renewal_is_blocked_by_waiting_reservation_and_allowed_after_queue_clears(): void
    {
        [$owner, $institution, $student, $bookId, $loan] = $this->issuedLoan();
        $waiting = User::factory()->create(['school_id' => $institution->school_id, 'usergroup_id' => 6, 'name' => 'Waiting student']);
        $reservationId = DB::table('tagore_library_reservations')->insertGetId([
            'institution_id' => $institution->id, 'book_id' => $bookId, 'user_id' => $waiting->id,
            'status' => 'queued', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $newDue = today()->addDays(28)->toDateString();
        $this->actingAs($owner)->patch(route('tagore.library.renew', $loan->id), ['due_date' => $newDue])->assertStatus(409);
        DB::table('tagore_library_reservations')->where('id', $reservationId)->update(['status' => 'cancelled']);
        $this->actingAs($owner)->patch(route('tagore.library.renew', $loan->id), ['due_date' => $newDue])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('books_lending', ['id' => $loan->id, 'due_date' => $newDue, 'renewal_count' => 1]);
    }

    public function test_fine_waiver_requires_a_different_approver(): void
    {
        [$owner, $institution, $student, $bookId, $loan] = $this->issuedLoan();
        DB::table('books_lending')->where('id', $loan->id)->update(['due_date' => today()->subDay()->toDateString()]);
        $this->actingAs($owner)->patch(route('tagore.library.return', $loan->id));
        $fine = DB::table('tagore_library_fines')->where('lending_id', $loan->id)->firstOrFail();
        $this->actingAs($owner)->post(route('tagore.library.fines.waiver', $fine->id), ['reason' => 'Approved hardship request'])
            ->assertRedirect();
        $this->actingAs($owner)->patch(route('tagore.library.fines.waiver-decision', $fine->id), ['decision' => 'approve'])
            ->assertForbidden();
        $principal = User::factory()->create(['school_id' => $owner->school_id, 'usergroup_id' => 5, 'name' => 'Independent principal']);
        $roleId = (int) DB::table('tagore_roles')->where('code', 'PRINCIPAL')->value('id');
        DB::table('tagore_user_roles')->insert([
            'user_id' => $principal->id, 'role_id' => $roleId, 'institution_id' => $institution->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($principal)->patch(route('tagore.library.fines.waiver-decision', $fine->id), ['decision' => 'approve'])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('tagore_library_fines', ['id' => $fine->id, 'status' => 'waived', 'waived_amount' => '5.00']);
    }

    public function test_daily_overdue_notices_reach_borrower_and_linked_parent_once_per_day(): void
    {
        [$owner, $institution, $student, $bookId, $loan] = $this->issuedLoan();
        DB::table('books_lending')->where('id', $loan->id)->update(['due_date' => today()->subDay()->toDateString()]);
        $parent = User::factory()->create(['school_id' => $institution->school_id, 'usergroup_id' => 5, 'name' => 'Library reminder parent']);
        DB::table('tagore_parent_students')->insert([
            'parent_user_id' => $parent->id, 'student_id' => $student->id, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        Artisan::call('tagore:library:overdue-notices');
        $this->assertSame(2, DB::table('tagore_library_overdue_notices')->where('lending_id', $loan->id)->count());
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $student->id)->where('type', \App\Notifications\NewMessageNotification::class)->count());
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $parent->id)->where('type', \App\Notifications\NewMessageNotification::class)->count());

        Artisan::call('tagore:library:overdue-notices');
        $this->assertSame(2, DB::table('tagore_library_overdue_notices')->where('lending_id', $loan->id)->count());
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $student->id)->where('type', \App\Notifications\NewMessageNotification::class)->count());
        $this->assertSame(1, DB::table('notifications')->where('notifiable_id', $parent->id)->where('type', \App\Notifications\NewMessageNotification::class)->count());
    }}
