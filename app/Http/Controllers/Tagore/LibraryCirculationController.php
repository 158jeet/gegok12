<?php

namespace App\Http\Controllers\Tagore;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LibraryCirculationController extends Controller
{
    private const STAFF = ['OWNER', 'ACCOUNTS', 'PRINCIPAL', 'COORDINATOR', 'LIBRARIAN'];

    public function index(Request $request): View
    {
        [$roles, $institutionIds] = $this->scope($request);
        abort_unless($roles->intersect(array_merge(self::STAFF, ['TEACHER', 'STUDENT', 'PARENT']))->isNotEmpty(), 403);

        $institutions = DB::table('tagore_institutions')->whereIn('id', $institutionIds)
            ->where('status', 'active')->whereNull('deleted_at')->orderBy('display_name')
            ->get(['id', 'display_name', 'school_id']);
        $schoolIds = $institutions->pluck('school_id')->unique()->values();
        $search = trim((string) $request->query('search', ''));
        $booksQuery = DB::table('books')->whereIn('school_id', $schoolIds);
        if ($search !== '') {
            $booksQuery->where(function ($query) use ($search) {
                $like = '%'.$search.'%';
                $query->where('title', 'like', $like)->orWhere('author', 'like', $like)
                    ->orWhere('book_code', 'like', $like)->orWhere('barcode', 'like', $like)
                    ->orWhere('isbn_number', 'like', $like);
            });
        }
        $books = $booksQuery->orderBy('title')->limit(500)
            ->get(['id', 'school_id', 'book_code', 'title', 'author', 'isbn_number', 'barcode', 'availability']);
        $borrowerIds = $this->visibleBorrowerIds($request, $roles);
        $borrowersQuery = DB::table('users')->whereIn('school_id', $schoolIds)->whereIn('usergroup_id', [5, 6, 8, 10, 11, 12, 13])
            ->where('status', 'active')->whereNull('deleted_at');
        if (!$roles->intersect(self::STAFF)->isNotEmpty()) $borrowersQuery->whereIn('id', $borrowerIds);
        $borrowers = $borrowersQuery->orderBy('name')->limit(1000)->get(['id', 'name', 'school_id']);
        $loans = DB::table('books_lending as l')
            ->join('books as b', function ($join) {
                $join->on('b.id', '=', 'l.book_id')->orOn(function ($legacy) {
                    $legacy->on('b.book_code', '=', 'l.book_code_no')->whereNull('l.book_id');
                });
            })
            ->join('users as u', 'u.id', '=', 'l.user_id')
            ->join('schools as s', 's.id', '=', 'b.school_id')
            ->whereColumn('b.school_id', 'u.school_id')
            ->whereIn('s.id', $schoolIds)->whereNull('l.deleted_at')
            ->when(!$roles->intersect(self::STAFF)->isNotEmpty(), fn ($q) => $q->whereIn('l.user_id', $borrowerIds))
            ->orderByDesc('l.issue_date')->limit(300)
            ->get(['l.*', 'b.id as book_id', 'b.title as book_title', 'b.barcode', 'u.name as borrower_name']);

        $reservations = DB::table('tagore_library_reservations as r')
            ->join('books as b', 'b.id', '=', 'r.book_id')
            ->join('users as u', 'u.id', '=', 'r.user_id')
            ->whereIn('r.institution_id', $institutionIds)
            ->when(!$roles->intersect(self::STAFF)->isNotEmpty(), fn ($q) => $q->whereIn('r.user_id', $borrowerIds))
            ->orderByRaw("CASE WHEN r.status = 'ready' THEN 0 WHEN r.status = 'queued' THEN 1 ELSE 2 END")
            ->orderBy('r.created_at')->limit(200)
            ->get(['r.*', 'b.title as book_title', 'b.barcode', 'u.name as borrower_name']);

        $fines = DB::table('tagore_library_fines as f')
            ->join('users as u', 'u.id', '=', 'f.user_id')
            ->join('books_lending as l', 'l.id', '=', 'f.lending_id')
            ->join('books as b', 'b.id', '=', 'l.book_id')
            ->leftJoinSub(DB::table('tagore_library_fine_payments')->selectRaw('fine_id, MAX(finance_journal_id) as latest_finance_journal_id')->groupBy('fine_id'), 'payments', function ($join) {
                $join->on('payments.fine_id', '=', 'f.id');
            })
            ->whereIn('f.institution_id', $institutionIds)
            ->when(!$roles->intersect(self::STAFF)->isNotEmpty(), fn ($q) => $q->whereIn('f.user_id', $borrowerIds))
            ->orderByDesc('f.assessed_at')->limit(300)
            ->get(['f.*', 'f.user_id as borrower_id', 'f.amount as assessed_amount', 'f.assessed_on as assessed_at', 'u.name as borrower_name', 'b.title as book_title', 'payments.latest_finance_journal_id']);
        $finePolicies = DB::table('tagore_library_fine_policies')->whereIn('institution_id', $institutionIds)->get()->keyBy('institution_id');
        $financeAccounts = DB::table('tagore_finance_accounts')->whereIn('institution_id', $institutionIds)->where('status', 'active')->orderBy('institution_id')->orderBy('code')->get();
        $financeMappings = DB::table('tagore_library_finance_mappings')->whereIn('institution_id', $institutionIds)->get()->keyBy('institution_id');
        $canManageFinanceMapping = $roles->contains('OWNER') || $roles->contains('ACCOUNTS');

        return view('tagore.library.index', compact('roles', 'institutions', 'books', 'borrowers', 'loans', 'reservations', 'fines', 'finePolicies', 'financeAccounts', 'financeMappings', 'canManageFinanceMapping', 'search'));
    }

    public function updateBarcode(Request $request, int $bookId)
    {
        [$roles, $ids] = $this->scope($request);
        $this->authorizeStaff($roles);
        $data = $request->validate(['barcode' => ['required', 'string', 'max:80', 'regex:/^[A-Za-z0-9._-]+$/']]);
        $book = DB::table('books as b')->join('tagore_institutions as i', 'i.school_id', '=', 'b.school_id')
            ->where('b.id', $bookId)->whereIn('i.id', $ids)->where('i.status', 'active')->first(['b.id', 'b.school_id']);
        abort_unless($book, 404);
        abort_if(DB::table('books')->where('school_id', $book->school_id)->where('barcode', $data['barcode'])
            ->where('id', '<>', $bookId)->exists(), 422, 'This barcode is already assigned to another book in this institution.');
        DB::table('books')->where('id', $bookId)->update(['barcode' => trim($data['barcode']), 'updated_at' => now()]);
        return back()->with('success', 'Book barcode saved.');
    }

    public function reserve(Request $request)
    {
        [$roles, $ids] = $this->scope($request);
        abort_unless($roles->intersect(array_merge(self::STAFF, ['TEACHER', 'STUDENT', 'PARENT']))->isNotEmpty(), 403);
        $data = $request->validate([
            'institution_id' => ['required', 'integer'],
            'book_id' => ['required', 'integer'],
            'borrower_id' => ['required', 'integer'],
            'reserved_until' => ['nullable', 'date', 'after_or_equal:today'],
        ]);
        abort_unless(in_array((int) $data['institution_id'], $ids, true), 403);
        $borrowerId = (int) $data['borrower_id'];
        $actorId = (int) $request->user()->id;
        if ($roles->contains('STUDENT')) {
            abort_unless($borrowerId === $actorId, 403, 'Students may reserve only for their own account.');
        } elseif ($roles->contains('PARENT')) {
            abort_unless(DB::table('tagore_parent_students')->where('parent_user_id', $actorId)
                ->where('student_id', $borrowerId)->where('status', 'active')->exists(), 403,
                'Parents may reserve only for a linked child.');
        }

        DB::transaction(function () use ($data, $borrowerId, $actorId) {
            $institution = DB::table('tagore_institutions')->where('id', $data['institution_id'])
                ->where('status', 'active')->whereNull('deleted_at')->first();
            abort_unless($institution, 404);
            $book = DB::table('books')->where('id', $data['book_id'])
                ->where('school_id', $institution->school_id)->lockForUpdate()->first();
            abort_unless($book, 422, 'Book does not belong to the selected institution.');
            abort_unless(DB::table('users')->where('id', $borrowerId)->where('school_id', $institution->school_id)
                ->where('status', 'active')->whereNull('deleted_at')->exists(), 422,
                'Borrower must be an active account in the selected institution.');
            abort_if(DB::table('tagore_library_reservations')->where('institution_id', $institution->id)
                ->where('book_id', $book->id)->where('user_id', $borrowerId)->whereIn('status', ['queued', 'ready'])->exists(),
                422, 'This borrower already has an active reservation for the book.');
            $reservationId = DB::table('tagore_library_reservations')->insertGetId([
                'institution_id' => $institution->id, 'book_id' => $book->id, 'user_id' => $borrowerId,
                'reserved_until' => $data['reserved_until'] ?? null, 'status' => 'queued',
                'created_at' => now(), 'updated_at' => now(),
            ]);
            $this->event((int) $institution->id, (int) $book->id, $borrowerId, $actorId, 'reserved', ['reservation_id' => $reservationId]);
            $this->notifyUser($borrowerId, 'Book reservation queued', $book->title.' has been added to the library reservation queue.', '/tagore/library');
        }, 3);

        return back()->with('success', 'Book reservation queued.');
    }

    public function issue(Request $request)
    {
        $data = $request->validate([
            'institution_id' => ['required', 'integer'],
            'book_id' => ['required', 'integer'],
            'borrower_id' => ['required', 'integer'],
            'library_card_no' => ['required', 'integer'],
            'due_date' => ['required', 'date', 'after_or_equal:today'],
        ]);
        $userId = (int) $request->user()->id;

        DB::transaction(function () use ($data, $userId, $request) {
            [$roles, $ids] = $this->scope($request);
            $this->authorizeStaff($roles);
            abort_unless(in_array((int) $data['institution_id'], $ids, true), 403);

            $institution = DB::table('tagore_institutions')->where('id', $data['institution_id'])
                ->where('status', 'active')->whereNull('deleted_at')->first();
            abort_unless($institution, 404);
            $book = DB::table('books')->where('id', $data['book_id'])
                ->where('school_id', $institution->school_id)->lockForUpdate()->first();
            abort_unless($book, 422, 'Book does not belong to the selected institution.');
            $this->createLoan($institution, $book, (int) $data['borrower_id'], (int) $data['library_card_no'],
                $userId, $data['due_date'], null);
        }, 3);

        return back()->with('success', 'Book issued and the circulation ledger updated.');
    }

    public function fulfillReservation(Request $request, int $reservationId)
    {
        $data = $request->validate(['library_card_no' => ['required', 'integer'], 'due_date' => ['required', 'date', 'after_or_equal:today']]);
        $userId = (int) $request->user()->id;

        DB::transaction(function () use ($reservationId, $data, $userId, $request) {
            [$roles, $ids] = $this->scope($request);
            $this->authorizeStaff($roles);
            $reservation = DB::table('tagore_library_reservations')->where('id', $reservationId)
                ->whereIn('institution_id', $ids)->lockForUpdate()->first();
            abort_unless($reservation, 404);
            abort_unless(in_array($reservation->status, ['queued', 'ready'], true), 409, 'Reservation is no longer awaiting fulfillment.');
            abort_if($reservation->reserved_until && $reservation->reserved_until < today()->toDateString(), 422, 'The reservation hold has expired.');

            $institution = DB::table('tagore_institutions')->where('id', $reservation->institution_id)
                ->where('status', 'active')->whereNull('deleted_at')->first();
            abort_unless($institution, 404);
            $book = DB::table('books')->where('id', $reservation->book_id)
                ->where('school_id', $institution->school_id)->lockForUpdate()->first();
            abort_unless($book, 404);
            $this->createLoan($institution, $book, (int) $reservation->user_id, (int) $data['library_card_no'],
                $userId, $data['due_date'], (int) $reservation->id);
        }, 3);

        return back()->with('success', 'Reserved book issued to the queued borrower.');
    }

    public function returnBook(Request $request, int $lendingId)
    {
        $userId = (int) $request->user()->id;
        DB::transaction(function () use ($request, $lendingId, $userId) {
            [$roles, $ids] = $this->scope($request);
            $this->authorizeStaff($roles);
            $loan = DB::table('books_lending as l')
                ->join('books as b', function ($join) {
                    $join->on('b.id', '=', 'l.book_id')->orOn(function ($legacy) {
                        $legacy->on('b.book_code', '=', 'l.book_code_no')->whereNull('l.book_id');
                    });
                })
                ->join('users as borrower', 'borrower.id', '=', 'l.user_id')
                ->join('schools as s', 's.id', '=', 'b.school_id')
                ->whereColumn('b.school_id', 'borrower.school_id')
                ->join('tagore_institutions as i', 'i.school_id', '=', 's.id')
                ->where('l.id', $lendingId)->whereIn('i.id', $ids)->where('i.status', 'active')
                ->whereNull('l.deleted_at')->lockForUpdate()
                ->first(['l.id', 'l.user_id', 'l.status', 'l.book_code_no', 'l.due_date', 'b.id as book_id', 'i.id as institution_id']);
            abort_unless($loan, 404);
            abort_unless($loan->status === 'pending', 409, 'Only an active loan can be returned.');

            DB::table('books_lending')->where('id', $lendingId)->where('status', 'pending')->update([
                'status' => 'returned', 'return_date' => today()->toDateString(), 'updated_at' => now(),
            ]);
            DB::table('books')->where('id', $loan->book_id)->increment('availability');
            $this->event((int) $loan->institution_id, (int) $loan->book_id, (int) $loan->user_id, $userId,
                'returned', ['lending_id' => $lendingId]);

            if ($loan->due_date && $loan->due_date < today()->toDateString()) {
                DB::table('tagore_library_fine_policies')->insertOrIgnore([
                    'institution_id' => $loan->institution_id, 'daily_rate' => 5, 'grace_days' => 0,
                    'max_fine' => 500, 'max_renewals' => 2, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
                ]);
                $policy = DB::table('tagore_library_fine_policies')->where('institution_id', $loan->institution_id)->where('active', true)->first();
                if ($policy) {
                    $overdueDays = max(0, \Illuminate\Support\Carbon::parse($loan->due_date)->diffInDays(today()) - (int) $policy->grace_days);
                    $fineAmount = min((float) $policy->max_fine, round($overdueDays * (float) $policy->daily_rate, 2));
                    if ($fineAmount > 0) {
                        $fineId = DB::table('tagore_library_fines')->insertGetId([
                            'institution_id' => $loan->institution_id, 'lending_id' => $lendingId,
                            'user_id' => $loan->user_id, 'overdue_days' => $overdueDays,
                            'daily_rate' => $policy->daily_rate, 'amount' => $fineAmount,
                            'status' => 'unpaid', 'assessed_by' => $userId, 'assessed_on' => today()->toDateString(), 'assessed_at' => now(),
                            'created_at' => now(), 'updated_at' => now(),
                        ]);
                        $this->event((int) $loan->institution_id, (int) $loan->book_id, (int) $loan->user_id, $userId,
                            'fine_assessed', ['lending_id' => $lendingId, 'fine_id' => $fineId, 'overdue_days' => $overdueDays, 'amount' => $fineAmount]);
                        $this->notifyUser((int) $loan->user_id, 'Library overdue fine assessed',
                            'A library fine of Rs '.number_format($fineAmount, 2).' has been assessed for the returned book.', '/tagore/library');
                    }
                }
            }

            $next = DB::table('tagore_library_reservations')->where('institution_id', $loan->institution_id)
                ->where('book_id', $loan->book_id)->where('status', 'queued')->orderBy('created_at')->orderBy('id')
                ->lockForUpdate()->first();
            if ($next) {
                DB::table('tagore_library_reservations')->where('id', $next->id)->update([
                    'status' => 'ready', 'reserved_until' => today()->addDays(2)->toDateString(), 'updated_at' => now(),
                ]);
                $holdUntil = today()->addDays(2)->toDateString();
                $this->event((int) $loan->institution_id, (int) $loan->book_id, (int) $next->user_id, $userId,
                    'reservation_ready', ['reservation_id' => $next->id, 'hold_days' => 2]);
                $bookTitle = (string) DB::table('books')->where('id', $loan->book_id)->value('title');
                $this->notifyUser((int) $next->user_id, 'Reserved book is ready', $bookTitle.' is ready for collection until '.$holdUntil.'.', '/tagore/library');
                $parentIds = DB::table('tagore_parent_students')->where('student_id', $next->user_id)->where('status', 'active')->pluck('parent_user_id');
                foreach ($parentIds as $parentId) $this->notifyUser((int) $parentId, 'Library reservation ready', $bookTitle.' is ready for your child until '.$holdUntil.'.', '/tagore/library');
            }
        }, 3);

        return back()->with('success', 'Book return recorded. The next queued reservation was moved to ready and an in-app notification was sent.');
    }

    public function cancelReservation(Request $request, int $reservationId)
    {
        [$roles, $ids] = $this->scope($request);
        $reservation = DB::table('tagore_library_reservations')->where('id', $reservationId)
            ->whereIn('institution_id', $ids)->first();
        abort_unless($reservation, 404);
        $self = (int) $reservation->user_id === (int) $request->user()->id;
        $linkedChild = $roles->contains('PARENT') && DB::table('tagore_parent_students')->where('parent_user_id', $request->user()->id)
            ->where('student_id', $reservation->user_id)->where('status', 'active')->exists();
        abort_unless($self || $linkedChild || $roles->intersect(self::STAFF)->isNotEmpty(), 403);
        abort_unless(in_array($reservation->status, ['queued', 'ready'], true), 409, 'Only an unfulfilled reservation can be cancelled.');
        DB::table('tagore_library_reservations')->where('id', $reservationId)->update(['status' => 'cancelled', 'updated_at' => now()]);
        $this->event((int) $reservation->institution_id, (int) $reservation->book_id, (int) $reservation->user_id,
            (int) $request->user()->id, 'reservation_cancelled', ['reservation_id' => $reservationId]);

        return back()->with('success', 'Reservation cancelled.');
    }

    public function updateFinePolicy(Request $request)
    {
        [$roles, $ids] = $this->scope($request);
        $this->authorizeStaff($roles);
        abort_unless($roles->contains('OWNER') || $roles->contains('PRINCIPAL'), 403);
        $data = $request->validate([
            'institution_id' => ['required', 'integer'], 'daily_rate' => ['required', 'numeric', 'min:0', 'max:1000'],
            'grace_days' => ['required', 'integer', 'min:0', 'max:30'], 'max_fine' => ['required', 'numeric', 'min:0', 'max:100000'],
            'max_renewals' => ['required', 'integer', 'min:0', 'max:10'],
        ]);
        $institutionId = (int) $data['institution_id'];
        abort_unless(in_array($institutionId, $ids, true), 403);
        DB::table('tagore_library_fine_policies')->updateOrInsert(
            ['institution_id' => $institutionId],
            ['daily_rate' => $data['daily_rate'], 'grace_days' => $data['grace_days'], 'max_fine' => $data['max_fine'],
             'max_renewals' => $data['max_renewals'], 'active' => true, 'updated_by' => $request->user()->id,
             'updated_at' => now(), 'created_at' => now()]
        );
        return back()->with('success', 'Library fine and renewal policy saved.');
    }

    public function renew(Request $request, int $lendingId)
    {
        $data = $request->validate(['due_date' => ['required', 'date', 'after:today']]);
        [$roles, $ids] = $this->scope($request);
        $this->authorizeStaff($roles);
        DB::transaction(function () use ($request, $lendingId, $ids, $data) {
            $loan = DB::table('books_lending as l')->join('books as b', 'b.id', '=', 'l.book_id')
                ->join('tagore_institutions as i', 'i.school_id', '=', 'b.school_id')
                ->where('l.id', $lendingId)->whereIn('i.id', $ids)->where('i.status', 'active')
                ->where('l.status', 'pending')->whereNull('l.deleted_at')->lockForUpdate()
                ->first(['l.*', 'b.id as scoped_book_id', 'i.id as institution_id']);
            abort_unless($loan, 404);
            abort_unless($loan->due_date && $data['due_date'] > $loan->due_date, 422, 'A renewal must extend the current due date.');
            DB::table('tagore_library_fine_policies')->insertOrIgnore([
                'institution_id' => $loan->institution_id, 'daily_rate' => 5, 'grace_days' => 0,
                'max_fine' => 500, 'max_renewals' => 2, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $policy = DB::table('tagore_library_fine_policies')->where('institution_id', $loan->institution_id)->first();
            abort_unless($policy && $policy->active, 422, 'Library renewal policy is not active.');
            abort_if((int) $loan->renewal_count >= (int) $policy->max_renewals, 422, 'The maximum number of renewals has been reached.');
            abort_if(DB::table('tagore_library_reservations')->where('institution_id', $loan->institution_id)
                ->where('book_id', $loan->scoped_book_id)->whereIn('status', ['queued', 'ready'])
                ->where('user_id', '<>', $loan->user_id)->exists(), 409, 'Another borrower is waiting for this book; renewal is blocked.');
            abort_if(DB::table('tagore_library_fines')->where('lending_id', $lendingId)
                ->whereIn('status', ['unpaid', 'partially_paid', 'waiver_pending'])->exists(), 409, 'Resolve the overdue fine before renewing.');
            DB::table('books_lending')->where('id', $lendingId)->update([
                'due_date' => $data['due_date'], 'renewal_count' => DB::raw('renewal_count + 1'), 'updated_at' => now(),
            ]);
            $this->event((int) $loan->institution_id, (int) $loan->scoped_book_id, (int) $loan->user_id,
                (int) $request->user()->id, 'renewed', ['lending_id' => $lendingId, 'old_due_date' => $loan->due_date, 'new_due_date' => $data['due_date']]);
        }, 3);
        return back()->with('success', 'Loan renewed and the new due date recorded.');
    }

    public function saveFinanceMapping(Request $request)
    {
        [$roles, $ids] = $this->scope($request);
        abort_unless($roles->contains('OWNER') || $roles->contains('ACCOUNTS'), 403);
        $data = $request->validate([
            'institution_id' => ['required', 'integer'],
            'fine_income_account_id' => ['required', 'integer'],
            'cash_account_id' => ['required', 'integer'],
            'noncash_account_id' => ['required', 'integer'],
        ]);
        $institutionId = (int) $data['institution_id'];
        abort_unless(in_array($institutionId, $ids, true), 403);

        $accounts = DB::table('tagore_finance_accounts')->where('institution_id', $institutionId)
            ->where('status', 'active')->whereIn('id', [
                $data['fine_income_account_id'], $data['cash_account_id'], $data['noncash_account_id'],
            ])->get()->keyBy('id');
        $income = $accounts->get((int) $data['fine_income_account_id']);
        $cash = $accounts->get((int) $data['cash_account_id']);
        $noncash = $accounts->get((int) $data['noncash_account_id']);
        abort_unless($income && $income->account_type === 'income' && $income->normal_balance === 'credit', 422,
            'Library fine receipts must map to an active credit-normal income account.');
        abort_unless($cash && $cash->account_type === 'asset' && $cash->normal_balance === 'debit', 422,
            'Cash receipts must map to an active debit-normal asset account.');
        abort_unless($noncash && $noncash->account_type === 'asset' && $noncash->normal_balance === 'debit', 422,
            'UPI/bank/card receipts must map to an active debit-normal asset or clearing account.');

        DB::transaction(function () use ($request, $institutionId, $data) {
            $existing = DB::table('tagore_library_finance_mappings')
                ->where('institution_id', $institutionId)->lockForUpdate()->first();
            $values = [
                'fine_income_account_id' => $data['fine_income_account_id'],
                'cash_account_id' => $data['cash_account_id'],
                'noncash_account_id' => $data['noncash_account_id'],
                'updated_by' => $request->user()->id,
                'updated_at' => now(),
            ];
            if ($existing) {
                DB::table('tagore_library_finance_mappings')->where('id', $existing->id)->update($values);
                $mappingId = (int) $existing->id;
            } else {
                $mappingId = DB::table('tagore_library_finance_mappings')->insertGetId($values + [
                    'institution_id' => $institutionId,
                    'created_by' => $request->user()->id,
                    'created_at' => now(),
                ]);
            }
            DB::table('tagore_library_finance_mapping_events')->insert([
                'mapping_id' => $mappingId,
                'institution_id' => $institutionId,
                'fine_income_account_id' => $data['fine_income_account_id'],
                'cash_account_id' => $data['cash_account_id'],
                'noncash_account_id' => $data['noncash_account_id'],
                'changed_by' => $request->user()->id,
                'created_at' => now(),
            ]);
        }, 3);

        return back()->with('success', 'Library fine finance mapping saved with an audit history.');
    }

    public function settleFine(Request $request, int $fineId)
    {
        [$roles, $ids] = $this->scope($request);
        $this->authorizeStaff($roles);
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'payment_method' => ['required', 'in:cash,upi,bank,card,cheque'],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);
        DB::transaction(function () use ($request, $fineId, $ids, $data) {
            $fine = DB::table('tagore_library_fines')->where('id', $fineId)->whereIn('institution_id', $ids)->lockForUpdate()->first();
            abort_unless($fine, 404);
            abort_unless(in_array($fine->status, ['unpaid', 'partially_paid'], true), 409, 'This fine is not payable.');
            $balance = round((float) $fine->amount - (float) $fine->paid_amount - (float) $fine->waived_amount, 2);
            $amount = round((float) $data['amount'], 2);
            abort_if($amount > $balance, 422, 'Payment exceeds the outstanding fine balance.');
            $paymentId = DB::table('tagore_library_fine_payments')->insertGetId([
                'fine_id' => $fineId, 'amount' => $amount, 'payment_method' => $data['payment_method'],
                'reference' => $data['reference'] ?? null, 'received_by' => $request->user()->id,
                'received_at' => now(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            $journalId = $this->postFinePaymentJournal($fine, $paymentId, $amount, $data['payment_method'], $request);
            DB::table('tagore_library_fine_payments')->where('id', $paymentId)->update([
                'finance_journal_id' => $journalId, 'updated_at' => now(),
            ]);
            $paid = round((float) $fine->paid_amount + $amount, 2);
            DB::table('tagore_library_fines')->where('id', $fineId)->update([
                'paid_amount' => $paid,
                'status' => $paid + (float) $fine->waived_amount >= (float) $fine->amount ? 'paid' : 'partially_paid',
                'paid_at' => $paid + (float) $fine->waived_amount >= (float) $fine->amount ? now() : null,
                'updated_at' => now(),
            ]);
        }, 3);
        return back()->with('success', 'Library fine payment receipted.');
    }

    private function postFinePaymentJournal(object $fine, int $paymentId, float $amount, string $method, Request $request): int
    {
        $mapping = DB::table('tagore_library_finance_mappings')
            ->where('institution_id', $fine->institution_id)->first();
        abort_unless($mapping, 422, 'Configure the library fine income, cash and non-cash accounts before accepting a fine payment.');

        $debitAccountId = $method === 'cash'
            ? (int) $mapping->cash_account_id
            : (int) $mapping->noncash_account_id;
        $accounts = DB::table('tagore_finance_accounts')->where('institution_id', $fine->institution_id)
            ->where('status', 'active')->whereIn('id', [
                $mapping->fine_income_account_id, $debitAccountId,
            ])->get()->keyBy('id');
        $income = $accounts->get((int) $mapping->fine_income_account_id);
        $debit = $accounts->get($debitAccountId);
        abort_unless($income && $income->account_type === 'income' && $income->normal_balance === 'credit'
            && $debit && $debit->account_type === 'asset' && $debit->normal_balance === 'debit',
            422, 'Library finance mapping is inactive or has an invalid account type.');

        $entryDate = today()->toDateString();
        $closedPeriod = DB::table('tagore_finance_periods')->where('institution_id', $fine->institution_id)
            ->where('status', 'closed')->whereDate('starts_on', '<=', $entryDate)
            ->whereDate('ends_on', '>=', $entryDate)->exists();
        abort_if($closedPeriod, 422, 'The library fine receipt date belongs to a closed accounting period.');

        $sourceKey = 'library-fine-payment:'.$paymentId;
        abort_if(DB::table('tagore_finance_journals')->where('source_key', $sourceKey)->exists(), 409,
            'A finance journal already exists for this library fine payment.');

        $journalId = DB::table('tagore_finance_journals')->insertGetId([
            'institution_id' => $fine->institution_id,
            'voucher_no' => 'LIBFINE-'.$fine->institution_id.'-'.$paymentId,
            'voucher_type' => 'receipt',
            'entry_date' => $entryDate,
            'narration' => 'Library fine payment #'.$paymentId,
            'status' => 'posted',
            'source_key' => $sourceKey,
            'created_by' => $request->user()->id,
            'posted_by' => $request->user()->id,
            'posted_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('tagore_finance_journal_lines')->insert([
            'journal_id' => $journalId, 'account_id' => $debitAccountId,
            'line_memo' => 'Library fine receipt - '.$method,
            'debit' => $amount, 'credit' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('tagore_finance_journal_lines')->insert([
            'journal_id' => $journalId, 'account_id' => $income->id,
            'line_memo' => 'Library fine income',
            'debit' => 0, 'credit' => $amount,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return $journalId;
    }

    public function requestFineWaiver(Request $request, int $fineId)
    {
        [$roles, $ids] = $this->scope($request);
        $this->authorizeStaff($roles);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $fine = DB::table('tagore_library_fines')->where('id', $fineId)->whereIn('institution_id', $ids)->first();
        abort_unless($fine, 404);
        abort_unless(in_array($fine->status, ['unpaid', 'partially_paid'], true), 409);
        DB::table('tagore_library_fines')->where('id', $fineId)->update([
            'status' => 'waiver_pending', 'waiver_reason' => trim($data['reason']),
            'waiver_requested_by' => $request->user()->id, 'updated_at' => now(),
        ]);
        return back()->with('success', 'Fine waiver submitted for independent approval.');
    }

    public function decideFineWaiver(Request $request, int $fineId)
    {
        [$roles, $ids] = $this->scope($request);
        abort_unless($roles->contains('OWNER') || $roles->contains('PRINCIPAL'), 403);
        $data = $request->validate(['decision' => ['required', 'in:approve,reject']]);
        DB::transaction(function () use ($request, $fineId, $ids, $data) {
            $fine = DB::table('tagore_library_fines')->where('id', $fineId)->whereIn('institution_id', $ids)
                ->where('status', 'waiver_pending')->lockForUpdate()->first();
            abort_unless($fine, 404);
            abort_if((int) $fine->waiver_requested_by === (int) $request->user()->id, 403, 'The waiver requester cannot approve their own request.');
            $changes = ['status' => $data['decision'] === 'approve' ? 'waived' : ((float) $fine->paid_amount > 0 ? 'partially_paid' : 'unpaid'),
                'updated_at' => now()];
            if ($data['decision'] === 'approve') {
                $changes['waived_amount'] = round((float) $fine->amount - (float) $fine->paid_amount, 2);
                $changes['waiver_approved_by'] = $request->user()->id;
                $changes['waiver_approved_at'] = now();
            }
            DB::table('tagore_library_fines')->where('id', $fineId)->update($changes);
        }, 3);
        return back()->with('success', 'Fine waiver decision recorded.');
    }
    private function createLoan(object $institution, object $book, int $borrowerId, int $cardNo, int $actorId, string $dueDate, ?int $reservationId): int
    {
        abort_if((int) $book->availability < 1, 422, 'No physical copy is currently available.');
        $legacyBookCode = ctype_digit((string) $book->book_code) ? (int) $book->book_code : 0;
        $borrower = DB::table('users')->where('id', $borrowerId)->where('school_id', $institution->school_id)
            ->where('status', 'active')->whereNull('deleted_at')->first(['id']);
        abort_unless($borrower, 422, 'Borrower must be an active account in the selected institution.');
        $card = DB::table('library_card')->where('library_card_no', $cardNo)->where('school_id', $institution->school_id)
            ->where('user_id', $borrowerId)->where('status', 1)->whereDate('expiry_date', '>=', today())
            ->lockForUpdate()->first();
        abort_unless($card, 422, 'An active, unexpired library card belonging to this borrower is required.');
        $activeCount = DB::table('books_lending')->where('user_id', $borrowerId)->where('library_card_no', $cardNo)
            ->where('status', 'pending')->whereNull('deleted_at')->count();
        abort_if($activeCount >= (int) $card->book_limit, 422, 'The borrower has reached the active book limit on this library card.');
        abort_if(DB::table('books_lending')->where('user_id', $borrowerId)->where('status', 'pending')->whereNull('deleted_at')
            ->where(function ($query) use ($book, $legacyBookCode) {
                $query->where('book_id', $book->id);
                if ($legacyBookCode > 0) $query->orWhere(fn ($legacy) => $legacy->whereNull('book_id')->where('book_code_no', $legacyBookCode));
            })->exists(), 422, 'This borrower already has an active loan for this book.');

        $firstReservation = DB::table('tagore_library_reservations')->where('institution_id', $institution->id)
            ->where('book_id', $book->id)->where(function ($query) {
                $query->where('status', 'queued')->orWhere(function ($ready) {
                    $ready->where('status', 'ready')->where(function ($hold) {
                        $hold->whereNull('reserved_until')->orWhereDate('reserved_until', '>=', today());
                    });
                });
            })
            ->orderByRaw("CASE WHEN status = 'ready' THEN 0 ELSE 1 END")->orderBy('created_at')->orderBy('id')->first();
        if ($firstReservation && (int) $firstReservation->user_id !== $borrowerId) {
            throw ValidationException::withMessages(['borrower_id' => 'This copy is reserved for the next borrower in the queue.']);
        }
        if ($firstReservation) {
            DB::table('tagore_library_reservations')->where('id', $firstReservation->id)->update([
                'status' => 'fulfilled', 'fulfilled_at' => now(), 'updated_at' => now(),
            ]);
            $reservationId = (int) $firstReservation->id;
        }

        $loanId = DB::table('books_lending')->insertGetId([
            'user_id' => $borrowerId, 'book_code_no' => $legacyBookCode, 'book_id' => $book->id,
            'library_card_no' => $cardNo, 'issue_date' => today()->toDateString(),
            'due_date' => $dueDate, 'return_date' => null, 'issued_by' => $actorId,
            'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $updated = DB::table('books')->where('id', $book->id)->where('availability', '>', 0)->decrement('availability');
        abort_unless($updated === 1, 409, 'The last available copy was issued by another transaction. Retry the issue.');
        $this->event((int) $institution->id, (int) $book->id, $borrowerId, $actorId, 'issued', [
            'lending_id' => $loanId, 'library_card_no' => $cardNo, 'due_date' => $dueDate, 'reservation_id' => $reservationId,
        ]);

        return (int) $loanId;
    }

    private function notifyUser(int $userId, string $title, string $message, string $url): void
    {
        if (!DB::table('users')->where('id', $userId)->exists()) return;
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'type' => \App\Notifications\NewMessageNotification::class,
            'notifiable_type' => \App\Models\User::class,
            'notifiable_id' => $userId,
            'data' => json_encode(['data' => ['title' => $title, 'message' => $message, 'url' => $url]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'read_at' => null, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function event(int $institutionId, int $bookId, ?int $borrowerId, ?int $actorId, string $type, array $metadata = []): void
    {
        DB::table('tagore_library_circulation_events')->insert([
            'institution_id' => $institutionId, 'book_id' => $bookId, 'borrower_id' => $borrowerId,
            'actor_user_id' => $actorId, 'lending_id' => $metadata['lending_id'] ?? null,
            'reservation_id' => $metadata['reservation_id'] ?? null,
            'event_type' => $type, 'metadata_json' => json_encode($metadata, JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
    }

    private function visibleBorrowerIds(Request $request, $roles): array
    {
        $userId = (int) $request->user()->id;
        if ($roles->contains('PARENT')) {
            return DB::table('tagore_parent_students')->where('parent_user_id', $userId)->where('status', 'active')
                ->pluck('student_id')->map(fn ($id) => (int) $id)->push($userId)->unique()->values()->all();
        }

        return [$userId];
    }

    private function authorizeStaff($roles): void
    {
        $allowedRoles = self::STAFF;
        if (request()->routeIs('tagore.library.fines.pay', 'tagore.parity-workflows.library.fines.pay')) {
            $allowedRoles[] = 'CASHIER';
        }
        abort_unless($roles->intersect($allowedRoles)->isNotEmpty(), 403);
    }

    private function scope(Request $request): array
    {
        $userId = (int) $request->user()->id;
        $roles = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)->where('ur.status', 'active')->where('r.status', 'active')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->pluck('r.code')->unique()->values();

        $globalOwner = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)->whereNull('ur.institution_id')->where('ur.status', 'active')
            ->where('r.status', 'active')->where('r.code', 'OWNER')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))->exists();
        $globalAccounts = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)->whereNull('ur.institution_id')->where('ur.status', 'active')
            ->where('r.status', 'active')->where('r.code', 'ACCOUNTS')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))->exists();
        if ($globalOwner || $globalAccounts) {
            $ids = DB::table('tagore_institutions')->where('status', 'active')->whereNull('deleted_at')->pluck('id')->map(fn ($id) => (int) $id)->all();
            return [$roles, $ids];
        }

        $ids = DB::table('tagore_user_roles as ur')->join('tagore_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $userId)->where('ur.status', 'active')->where('r.status', 'active')
            ->whereNotNull('ur.institution_id')
            ->where(fn ($q) => $q->whereNull('ur.start_date')->orWhereDate('ur.start_date', '<=', today()))
            ->where(fn ($q) => $q->whereNull('ur.end_date')->orWhereDate('ur.end_date', '>=', today()))
            ->pluck('ur.institution_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        if ($roles->intersect(['STUDENT', 'PARENT'])->isNotEmpty()) {
            $schoolIds = DB::table('users')->where('id', $userId)->pluck('school_id')->filter();
            if ($roles->contains('PARENT')) {
                $childSchoolIds = DB::table('tagore_parent_students as ps')->join('users as u', 'u.id', '=', 'ps.student_id')
                    ->where('ps.parent_user_id', $userId)->where('ps.status', 'active')->pluck('u.school_id');
                $schoolIds = $schoolIds->merge($childSchoolIds);
            }
            $mapped = DB::table('tagore_institutions')->whereIn('school_id', $schoolIds)->where('status', 'active')
                ->whereNull('deleted_at')->pluck('id')->map(fn ($id) => (int) $id)->all();
            $ids = array_values(array_unique(array_merge($ids, $mapped)));
        }

        return [$roles, $ids];
    }
}
