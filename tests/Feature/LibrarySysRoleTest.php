<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\Book;
use App\Models\Penalty;
use App\Models\Transaction;
use App\Models\Visit;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class LibrarySysRoleTest extends TestCase
{
    use DatabaseTransactions;

    public function test_student_bootstrap_excludes_attendance_and_global_activity(): void
    {
        Visit::create([
            'deoris_user_id' => 1001,
            'user_name' => 'Student One',
            'user_email' => 'student@deoris.test',
            'visit_date' => now()->toDateString(),
            'time_in' => now(),
            'purpose' => 'Study',
        ]);
        ActivityLog::record('Internal circulation note', 'blue');

        $this->withPortalUser('student')
            ->getJson('/library-sys/api/bootstrap')
            ->assertOk()
            ->assertJsonPath('role', 'student')
            ->assertJsonPath('visits', [])
            ->assertJsonPath('activityLog', []);
    }

    public function test_librarian_can_add_books_and_record_visits(): void
    {
        $this->withPortalUser('librarian', 7, 'Librarian One', 'librarian@deoris.test')
            ->postJson('/library-sys/api/books', [
                'title' => 'Practical Cataloging',
                'author' => 'A. Librarian',
                'quantity' => 3,
            ])
            ->assertCreated()
            ->assertJsonPath('available_copies', 3);

        $this->withPortalUser('librarian', 7, 'Librarian One', 'librarian@deoris.test')
            ->postJson('/library-sys/api/visits/check-in', [
                'deoris_user_id' => 1001,
                'user_name' => 'Student One',
                'user_email' => 'student@deoris.test',
                'purpose' => 'Research',
            ])
            ->assertCreated()
            ->assertJsonPath('user_name', 'Student One');
    }

    public function test_sso_session_returns_fresh_csrf_token_after_binding_identity(): void
    {
        $this->postJson('/library-sys/api/sso/session', [
            'id' => 7,
            'name' => 'Librarian One',
            'email' => 'librarian@deoris.test',
            'role' => 'librarian',
        ])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonStructure(['csrfToken', 'user' => ['id', 'name', 'email', 'role']]);
    }

    public function test_student_can_borrow_only_for_self_and_cannot_check_in_students(): void
    {
        $book = Book::create([
            'title' => 'Student Borrowing',
            'author' => 'LibrarySys',
            'quantity' => 1,
            'available_copies' => 1,
        ]);

        $this->withPortalUser('student')
            ->postJson('/library-sys/api/transactions/borrow', [
                'deoris_user_id' => 1001,
                'user_name' => 'Student One',
                'user_email' => 'student@deoris.test',
                'book_id' => $book->id,
            ])
            ->assertCreated()
            ->assertJsonPath('deoris_user_id', 1001);

        $otherBook = Book::create([
            'title' => 'Not For Another Account',
            'author' => 'LibrarySys',
            'quantity' => 1,
            'available_copies' => 1,
        ]);

        $this->withPortalUser('student')
            ->postJson('/library-sys/api/transactions/borrow', [
                'deoris_user_id' => 2002,
                'user_name' => 'Other Student',
                'user_email' => 'other@deoris.test',
                'book_id' => $otherBook->id,
            ])
            ->assertForbidden();

        $this->withPortalUser('student')
            ->postJson('/library-sys/api/visits/check-in', [
                'deoris_user_id' => 1001,
                'user_name' => 'Student One',
                'user_email' => 'student@deoris.test',
            ])
            ->assertForbidden();
    }

    public function test_stock_moves_once_on_borrow_and_once_on_return_across_roles(): void
    {
        $book = Book::create([
            'title' => 'Accurate Stock',
            'author' => 'LibrarySys',
            'quantity' => 3,
            'available_copies' => 3,
        ]);

        $borrowResponse = $this->withPortalUser('student')
            ->postJson('/library-sys/api/transactions/borrow', [
                'deoris_user_id' => 1001,
                'user_name' => 'Student One',
                'user_email' => 'student@deoris.test',
                'book_id' => $book->id,
            ])
            ->assertCreated();

        $transactionId = $borrowResponse->json('id');
        $this->assertSame(2, $book->fresh()->available_copies);

        $this->withPortalUser('student')
            ->getJson('/library-sys/api/bootstrap')
            ->assertOk()
            ->assertJsonPath('books.0.available_copies', 2);

        $this->withPortalUser('librarian', 7, 'Librarian One', 'librarian@deoris.test')
            ->postJson("/library-sys/api/transactions/{$transactionId}/return")
            ->assertOk()
            ->assertJsonPath('status', Transaction::STATUS_RETURNED);

        $this->assertSame(3, $book->fresh()->available_copies);

        $this->withPortalUser('student')
            ->getJson('/library-sys/api/bootstrap')
            ->assertOk()
            ->assertJsonPath('books.0.available_copies', 3);
    }

    public function test_paying_penalty_does_not_return_book_or_restore_stock(): void
    {
        $book = Book::create([
            'title' => 'Penalized Still Out',
            'author' => 'LibrarySys',
            'quantity' => 1,
            'available_copies' => 0,
        ]);

        $transaction = Transaction::create([
            'deoris_user_id' => 1001,
            'user_name' => 'Student One',
            'user_email' => 'student@deoris.test',
            'book_id' => $book->id,
            'borrow_date' => now()->subDays(10)->toDateString(),
            'due_date' => now()->subDays(3)->toDateString(),
            'status' => Transaction::STATUS_PENALIZED,
        ]);

        $penalty = Penalty::create([
            'transaction_id' => $transaction->id,
            'deoris_user_id' => 1001,
            'user_name' => 'Student One',
            'user_email' => 'student@deoris.test',
            'amount' => 15,
            'reason' => 'Overdue',
            'status' => 'unpaid',
            'issued_date' => now()->toDateString(),
        ]);

        $this->withPortalUser('librarian', 7, 'Librarian One', 'librarian@deoris.test')
            ->postJson("/library-sys/api/penalties/{$penalty->id}/pay")
            ->assertOk()
            ->assertJsonPath('status', 'paid');

        $this->assertSame(Transaction::STATUS_PENALIZED, $transaction->fresh()->status);
        $this->assertSame(0, $book->fresh()->available_copies);

        $this->withPortalUser('librarian', 7, 'Librarian One', 'librarian@deoris.test')
            ->postJson("/library-sys/api/transactions/{$transaction->id}/return")
            ->assertOk()
            ->assertJsonPath('status', Transaction::STATUS_RETURNED);

        $this->assertSame(1, $book->fresh()->available_copies);
    }

    public function test_book_quantity_cannot_drop_below_active_borrowed_copies(): void
    {
        $book = Book::create([
            'title' => 'Copies On Loan',
            'author' => 'LibrarySys',
            'quantity' => 2,
            'available_copies' => 0,
        ]);

        Transaction::create([
            'deoris_user_id' => 1001,
            'user_name' => 'Student One',
            'user_email' => 'student@deoris.test',
            'book_id' => $book->id,
            'borrow_date' => now()->toDateString(),
            'due_date' => now()->addWeek()->toDateString(),
            'status' => Transaction::STATUS_BORROWED,
        ]);

        $this->withPortalUser('librarian', 7, 'Librarian One', 'librarian@deoris.test')
            ->putJson("/library-sys/api/books/{$book->id}", [
                'title' => $book->title,
                'author' => $book->author,
                'quantity' => 1,
            ])
            ->assertUnprocessable()
            ->assertJsonPath('message', 'Quantity cannot be less than 2 borrowed copies.');
    }

    private function withPortalUser(
        string $role,
        int $id = 1001,
        string $name = 'Student One',
        string $email = 'student@deoris.test',
    ): self {
        return $this->withHeaders([
            'X-Forwarded-By' => 'deoris-portal',
            'X-Portal-User-Id' => (string) $id,
            'X-Portal-User-Name' => $name,
            'X-Portal-User-Email' => $email,
            'X-Portal-User-Role' => $role,
            'Accept' => 'application/json',
        ]);
    }
}
