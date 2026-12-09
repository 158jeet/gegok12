<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class TagoreLibraryCirculationWorkflowTest extends TestCase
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

    private function fixture(int $availability = 2): array
    {
        $owner = User::query()->where('email', 'owner@tagore-demo.local')->firstOrFail();
        $institution = DB::table('tagore_institutions')->where('school_id', $owner->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->firstOrFail();
        $academicYearId = (int) DB::table('academic_years')->where('school_id', $institution->school_id)
            ->where('status', 1)->whereNull('deleted_at')->value('id');
        $categoryId = (int) DB::table('books_category')->where('school_id', $institution->school_id)->value('id');
        $this->assertGreaterThan(0, $academicYearId);
        $this->assertGreaterThan(0, $categoryId);

        $student = User::factory()->create([
            'school_id' => $institution->school_id,
            'usergroup_id' => 6,
            'name' => 'Library QA Student '.Str::uuid(),
        ]);
        $cardNo = random_int(10000000, 99999999);
        DB::table('library_card')->insert([
            'school_id' => $institution->school_id,
            'user_id' => $student->id,
            'library_card_no' => $cardNo,
            'book_limit' => 2,
            'status' => 1,
            'expiry_date' => today()->addYear()->toDateString(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $bookCode = (string) random_int(100000, 999999);
        $bookId = DB::table('books')->insertGetId([
            'school_id' => $institution->school_id,
            'academic_year_id' => $academicYearId,
            'category_id' => $categoryId,
            'book_code' => $bookCode,
            'title' => 'Library circulation acceptance '.Str::uuid(),
            'author' => 'Tagore QA',
            'isbn_number' => random_int(1000000000, 9999999999),
            'availability' => $availability,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return [$owner, $institution, $student, $cardNo, $bookId];
    }

    public function test_issue_return_and_circulation_audit_are_atomic(): void
    {
        [$owner, $institution, $student, $cardNo, $bookId] = $this->fixture(1);
        $dueDate = today()->addDays(14)->toDateString();

        $this->actingAs($owner)->post(route('tagore.library.issue'), [
            'institution_id' => $institution->id,
            'book_id' => $bookId,
            'borrower_id' => $student->id,
            'library_card_no' => $cardNo,
            'due_date' => $dueDate,
        ])->assertRedirect()->assertSessionHas('success');

        $loan = DB::table('books_lending')->where('user_id', $student->id)->where('book_id', $bookId)->firstOrFail();
        $this->assertSame('pending', $loan->status);
        $this->assertSame($dueDate, $loan->due_date);
        $this->assertSame(0, (int) DB::table('books')->where('id', $bookId)->value('availability'));
        $this->assertDatabaseHas('tagore_library_circulation_events', [
            'institution_id' => $institution->id,
            'book_id' => $bookId,
            'borrower_id' => $student->id,
            'lending_id' => $loan->id,
            'event_type' => 'issued',
        ]);

        $this->actingAs($owner)->patch(route('tagore.library.return', $loan->id))
            ->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('books_lending', [
            'id' => $loan->id, 'status' => 'returned', 'return_date' => today()->toDateString(),
        ]);
        $this->assertSame(1, (int) DB::table('books')->where('id', $bookId)->value('availability'));
        $this->assertDatabaseHas('tagore_library_circulation_events', [
            'lending_id' => $loan->id, 'event_type' => 'returned',
        ]);

        $this->actingAs($owner)->patch(route('tagore.library.return', $loan->id))->assertStatus(409);
        $this->assertSame(1, (int) DB::table('books')->where('id', $bookId)->value('availability'));
    }

    public function test_issue_rejects_foreign_or_expired_library_cards_without_changing_stock(): void
    {
        [$owner, $institution, $student, $cardNo, $bookId] = $this->fixture(1);
        $otherStudent = User::factory()->create([
            'school_id' => $institution->school_id, 'usergroup_id' => 6, 'name' => 'Wrong card owner',
        ]);

        $this->actingAs($owner)->post(route('tagore.library.issue'), [
            'institution_id' => $institution->id, 'book_id' => $bookId,
            'borrower_id' => $otherStudent->id, 'library_card_no' => $cardNo,
            'due_date' => today()->addDays(7)->toDateString(),
        ])->assertStatus(422);

        DB::table('library_card')->where('library_card_no', $cardNo)->update(['expiry_date' => today()->subDay()]);
        $this->actingAs($owner)->post(route('tagore.library.issue'), [
            'institution_id' => $institution->id, 'book_id' => $bookId,
            'borrower_id' => $student->id, 'library_card_no' => $cardNo,
            'due_date' => today()->addDays(7)->toDateString(),
        ])->assertStatus(422);

        $this->assertSame(1, (int) DB::table('books')->where('id', $bookId)->value('availability'));
        $this->assertSame(0, DB::table('books_lending')->where('book_id', $bookId)->count());
    }

    public function test_reservation_queue_has_priority_and_ready_reservation_can_be_fulfilled(): void
    {
        [$owner, $institution, $student, $cardNo, $bookId] = $this->fixture(1);
        $reservationId = DB::table('tagore_library_reservations')->insertGetId([
            'institution_id' => $institution->id, 'book_id' => $bookId, 'user_id' => $student->id,
            'reserved_until' => today()->addDays(2)->toDateString(), 'status' => 'ready',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $otherStudent = User::factory()->create([
            'school_id' => $institution->school_id, 'usergroup_id' => 6, 'name' => 'Queue bypass attempt',
        ]);
        $otherCard = random_int(10000000, 99999999);
        DB::table('library_card')->insert([
            'school_id' => $institution->school_id, 'user_id' => $otherStudent->id,
            'library_card_no' => $otherCard, 'book_limit' => 2, 'status' => 1,
            'expiry_date' => today()->addYear()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($owner)->post(route('tagore.library.issue'), [
            'institution_id' => $institution->id, 'book_id' => $bookId,
            'borrower_id' => $otherStudent->id, 'library_card_no' => $otherCard,
            'due_date' => today()->addDays(7)->toDateString(),
        ])->assertRedirect()->assertSessionHasErrors('borrower_id');
        $this->assertSame(1, (int) DB::table('books')->where('id', $bookId)->value('availability'));

        $this->actingAs($owner)->post(route('tagore.library.reservations.fulfill', $reservationId), [
            'library_card_no' => $cardNo, 'due_date' => today()->addDays(7)->toDateString(),
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('tagore_library_reservations', ['id' => $reservationId, 'status' => 'fulfilled']);
        $this->assertDatabaseHas('books_lending', ['book_id' => $bookId, 'user_id' => $student->id, 'status' => 'pending']);
        $this->assertSame(0, (int) DB::table('books')->where('id', $bookId)->value('availability'));
    }

    public function test_barcode_is_unique_per_institution_and_students_cannot_issue_books(): void
    {
        [$owner, $institution, $student, $cardNo, $bookId] = $this->fixture(1);
        $this->actingAs($owner)->patch(route('tagore.library.books.barcode', $bookId), ['barcode' => 'TAG-LIB-0001'])
            ->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('books', ['id' => $bookId, 'barcode' => 'TAG-LIB-0001']);

        $secondBookId = DB::table('books')->insertGetId([
            'school_id' => $institution->school_id,
            'academic_year_id' => DB::table('books')->where('id', $bookId)->value('academic_year_id'),
            'category_id' => DB::table('books')->where('id', $bookId)->value('category_id'),
            'book_code' => (string) random_int(100000, 999999),
            'title' => 'Second barcode test book', 'author' => 'Tagore QA',
            'isbn_number' => random_int(1000000000, 9999999999), 'availability' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($owner)->patch(route('tagore.library.books.barcode', $secondBookId), ['barcode' => 'TAG-LIB-0001'])
            ->assertStatus(422);

        $this->actingAs($student)->post(route('tagore.library.issue'), [
            'institution_id' => $institution->id, 'book_id' => $bookId,
            'borrower_id' => $student->id, 'library_card_no' => $cardNo,
            'due_date' => today()->addDays(7)->toDateString(),
        ])->assertForbidden();
        $this->assertSame(1, (int) DB::table('books')->where('id', $bookId)->value('availability'));
    }

    public function test_return_promotes_next_reservation_and_notifies_borrower(): void
    {
        [$owner, $institution, $student, $cardNo, $bookId] = $this->fixture(1);
        $nextStudent = User::factory()->create([
            'school_id' => $institution->school_id, 'usergroup_id' => 6, 'name' => 'Next library borrower',
        ]);
        $nextCard = random_int(10000000, 99999999);
        DB::table('library_card')->insert([
            'school_id' => $institution->school_id, 'user_id' => $nextStudent->id,
            'library_card_no' => $nextCard, 'book_limit' => 2, 'status' => 1,
            'expiry_date' => today()->addYear()->toDateString(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($owner)->post(route('tagore.library.issue'), [
            'institution_id' => $institution->id, 'book_id' => $bookId,
            'borrower_id' => $student->id, 'library_card_no' => $cardNo,
            'due_date' => today()->addDays(7)->toDateString(),
        ])->assertRedirect()->assertSessionHas('success');
        $loanId = (int) DB::table('books_lending')->where('book_id', $bookId)->value('id');
        $reservationId = DB::table('tagore_library_reservations')->insertGetId([
            'institution_id' => $institution->id, 'book_id' => $bookId, 'user_id' => $nextStudent->id,
            'status' => 'queued', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($owner)->patch(route('tagore.library.return', $loanId))->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('tagore_library_reservations', [
            'id' => $reservationId, 'status' => 'ready', 'reserved_until' => today()->addDays(2)->toDateString(),
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $nextStudent->id,
            'type' => \App\Notifications\NewMessageNotification::class,
        ]);
        $this->assertDatabaseHas('tagore_library_circulation_events', [
            'reservation_id' => $reservationId, 'event_type' => 'reservation_ready',
        ]);
    }
    public function test_parent_can_reserve_for_linked_child_but_not_an_unlinked_student(): void
    {
        [$owner, $institution, $student, $cardNo, $bookId] = $this->fixture(1);
        $parent = User::factory()->create([
            'school_id' => $institution->school_id, 'usergroup_id' => 7, 'name' => 'Library parent account',
        ]);
        $parentRoleId = (int) DB::table('tagore_roles')->where('code', 'PARENT')->value('id');
        DB::table('tagore_user_roles')->insert([
            'user_id' => $parent->id, 'role_id' => $parentRoleId, 'institution_id' => $institution->id,
            'status' => 'active', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('tagore_parent_students')->insert([
            'parent_user_id' => $parent->id, 'student_id' => $student->id, 'relationship' => 'parent',
            'is_primary' => true, 'is_guardian' => true, 'status' => 'active',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($parent)->post(route('tagore.library.reserve'), [
            'institution_id' => $institution->id, 'book_id' => $bookId, 'borrower_id' => $student->id,
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('tagore_library_reservations', [
            'institution_id' => $institution->id, 'book_id' => $bookId, 'user_id' => $student->id, 'status' => 'queued',
        ]);

        $unlinkedStudent = User::factory()->create([
            'school_id' => $institution->school_id, 'usergroup_id' => 6, 'name' => 'Unlinked library student',
        ]);
        $this->actingAs($parent)->post(route('tagore.library.reserve'), [
            'institution_id' => $institution->id, 'book_id' => $bookId, 'borrower_id' => $unlinkedStudent->id,
        ])->assertForbidden();
    }
}
