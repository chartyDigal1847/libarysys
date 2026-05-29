<?php

namespace Database\Seeders;

use App\Models\ActivityLog;
use App\Models\Book;
use App\Models\Notification;
use App\Models\Penalty;
use App\Models\Transaction;
use App\Models\Visit;
use Carbon\Carbon;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // ── Books ─────────────────────────────────────────────────────────────
        $book1 = Book::create([
            'title'          => 'The Great Gatsby',
            'author'         => 'F. Scott Fitzgerald',
            'isbn'           => '978-0-7432-7356-5',
            'category'       => 'Fiction',
            'publisher'      => 'Scribner',
            'year_published' => 1925,
            'description'    => 'A novel set in the Jazz Age on Long Island.',
            'quantity'       => 5,
            'available_copies' => 4,
        ]);

        $book2 = Book::create([
            'title'          => 'To Kill a Mockingbird',
            'author'         => 'Harper Lee',
            'isbn'           => '978-0-06-112008-4',
            'category'       => 'Fiction',
            'publisher'      => 'J. B. Lippincott & Co.',
            'year_published' => 1960,
            'description'    => 'A story of racial injustice and childhood innocence.',
            'quantity'       => 3,
            'available_copies' => 2,
        ]);

        $book3 = Book::create([
            'title'          => '1984',
            'author'         => 'George Orwell',
            'isbn'           => '978-0-451-52493-2',
            'category'       => 'Dystopian Fiction',
            'publisher'      => 'Secker & Warburg',
            'year_published' => 1949,
            'description'    => 'A dystopian novel about totalitarianism and surveillance.',
            'quantity'       => 4,
            'available_copies' => 3,
        ]);

        $book4 = Book::create([
            'title'          => 'Introduction to Algorithms',
            'author'         => 'Thomas H. Cormen',
            'isbn'           => '978-0-262-03384-8',
            'category'       => 'Computer Science',
            'publisher'      => 'MIT Press',
            'year_published' => 2009,
            'description'    => 'Comprehensive textbook on algorithms and data structures.',
            'quantity'       => 2,
            'available_copies' => 2,
        ]);

        $book5 = Book::create([
            'title'          => 'Clean Code',
            'author'         => 'Robert C. Martin',
            'isbn'           => '978-0-13-235088-4',
            'category'       => 'Computer Science',
            'publisher'      => 'Prentice Hall',
            'year_published' => 2008,
            'description'    => 'A handbook of agile software craftsmanship.',
            'quantity'       => 3,
            'available_copies' => 3,
        ]);

        // ── Visits ────────────────────────────────────────────────────────────
        Visit::create([
            'deoris_user_id' => 1001,
            'user_name'      => 'Student One',
            'user_email'     => 'student@deoris.test',
            'visit_date'     => Carbon::today(),
            'time_in'        => Carbon::now()->subHours(2),
            'time_out'       => Carbon::now()->subHours(1),
            'purpose'        => 'Studying',
        ]);

        Visit::create([
            'deoris_user_id' => 1002,
            'user_name'      => 'Jane Smith',
            'user_email'     => 'jane@deoris.test',
            'visit_date'     => Carbon::today(),
            'time_in'        => Carbon::now()->subHours(1),
            'purpose'        => 'Research',
        ]);

        Visit::create([
            'deoris_user_id' => 1003,
            'user_name'      => 'John Doe',
            'user_email'     => 'john@deoris.test',
            'visit_date'     => Carbon::yesterday(),
            'time_in'        => Carbon::yesterday()->setTime(9, 0),
            'time_out'       => Carbon::yesterday()->setTime(11, 30),
            'purpose'        => 'Book borrowing',
        ]);

        // ── Transactions ──────────────────────────────────────────────────────
        // Active borrow
        $tx1 = Transaction::create([
            'deoris_user_id' => 1001,
            'user_name'      => 'Student One',
            'user_email'     => 'student@deoris.test',
            'book_id'        => $book1->id,
            'borrow_date'    => Carbon::today()->subDays(3),
            'due_date'       => Carbon::today()->addDays(4),
            'status'         => 'borrowed',
        ]);

        // Returned
        Transaction::create([
            'deoris_user_id' => 1001,
            'user_name'      => 'Student One',
            'user_email'     => 'student@deoris.test',
            'book_id'        => $book2->id,
            'borrow_date'    => Carbon::today()->subDays(10),
            'due_date'       => Carbon::today()->subDays(3),
            'return_date'    => Carbon::today()->subDays(3),
            'status'         => 'returned',
        ]);

        // Overdue + penalized
        $tx3 = Transaction::create([
            'deoris_user_id' => 1002,
            'user_name'      => 'Jane Smith',
            'user_email'     => 'jane@deoris.test',
            'book_id'        => $book3->id,
            'borrow_date'    => Carbon::today()->subDays(15),
            'due_date'       => Carbon::today()->subDays(8),
            'status'         => 'penalized',
            'penalty_amount' => 40.00,
        ]);

        // Active borrow for Jane
        Transaction::create([
            'deoris_user_id' => 1002,
            'user_name'      => 'Jane Smith',
            'user_email'     => 'jane@deoris.test',
            'book_id'        => $book2->id,
            'borrow_date'    => Carbon::today()->subDays(5),
            'due_date'       => Carbon::today()->addDays(2),
            'status'         => 'borrowed',
        ]);

        // ── Penalties ─────────────────────────────────────────────────────────
        Penalty::create([
            'transaction_id' => $tx3->id,
            'deoris_user_id' => 1002,
            'user_name'      => 'Jane Smith',
            'user_email'     => 'jane@deoris.test',
            'amount'         => 40.00,
            'reason'         => 'overdue',
            'status'         => 'unpaid',
            'issued_date'    => Carbon::today()->subDays(8),
        ]);

        // ── Notifications ─────────────────────────────────────────────────────
        Notification::send(1001, 'book_borrowed', 'Book Borrowed',
            'You have borrowed "The Great Gatsby". Due date: ' . Carbon::today()->addDays(4)->format('M d, Y') . '.',
            ['transaction_id' => $tx1->id]);

        Notification::send(1002, 'overdue_alert', 'Book Overdue',
            'Your borrowed book "1984" was due on ' . Carbon::today()->subDays(8)->format('M d, Y') . ' and is now overdue.',
            ['transaction_id' => $tx3->id]);

        Notification::send(1002, 'penalty_issued', 'Penalty Issued',
            'A penalty of ₱40.00 has been issued for the overdue book "1984".',
            ['transaction_id' => $tx3->id]);

        // ── Activity Log ──────────────────────────────────────────────────────
        ActivityLog::record('System seeded with sample data', 'blue');
        ActivityLog::record('Book added: "The Great Gatsby"', 'green');
        ActivityLog::record('Book added: "To Kill a Mockingbird"', 'green');
        ActivityLog::record('Book added: "1984"', 'green');
        ActivityLog::record('Book added: "Introduction to Algorithms"', 'green');
        ActivityLog::record('Book added: "Clean Code"', 'green');
        ActivityLog::record('Borrowed: "The Great Gatsby" by Student One', 'blue');
        ActivityLog::record('Returned: "To Kill a Mockingbird" by Student One', 'green');
        ActivityLog::record('Overdue penalty ₱40.00 issued to Jane Smith for "1984"', 'red');
    }
}
