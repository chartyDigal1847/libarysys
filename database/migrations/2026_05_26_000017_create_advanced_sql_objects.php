<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // ── VIEW: overdue_books_view ──────────────────────────────────────────
        DB::statement("DROP VIEW IF EXISTS overdue_books_view");
        DB::statement("
            CREATE VIEW overdue_books_view AS
            SELECT
                t.id                                                    AS transaction_id,
                t.deoris_user_id,
                t.user_name,
                t.user_email,
                t.book_id,
                b.title                                                 AS book_title,
                b.author                                                AS book_author,
                t.borrow_date,
                t.due_date,
                DATEDIFF(CURDATE(), t.due_date)                         AS days_overdue,
                DATEDIFF(CURDATE(), t.due_date) * 5.00                  AS estimated_fine,
                t.status
            FROM transactions t
            JOIN books b ON b.id = t.book_id
            WHERE t.status IN ('overdue','penalized')
              AND t.deleted_at IS NULL
              AND b.deleted_at IS NULL
        ");

        // ── VIEW: inventory_availability_view ─────────────────────────────────
        DB::statement("DROP VIEW IF EXISTS inventory_availability_view");
        DB::statement("
            CREATE VIEW inventory_availability_view AS
            SELECT
                b.id,
                b.title,
                b.author,
                b.category,
                b.isbn,
                b.quantity,
                b.available_copies,
                b.quantity - b.available_copies                         AS borrowed_copies,
                CASE
                    WHEN b.available_copies = 0 THEN 'out_of_stock'
                    WHEN b.available_copies <= 2 THEN 'low_stock'
                    ELSE 'in_stock'
                END                                                     AS stock_status,
                COUNT(t.id)                                             AS total_borrows
            FROM books b
            LEFT JOIN transactions t ON t.book_id = b.id AND t.deleted_at IS NULL
            WHERE b.deleted_at IS NULL
            GROUP BY b.id, b.title, b.author, b.category, b.isbn, b.quantity, b.available_copies
        ");

        // ── VIEW: penalty_summary_view ────────────────────────────────────────
        DB::statement("DROP VIEW IF EXISTS penalty_summary_view");
        DB::statement("
            CREATE VIEW penalty_summary_view AS
            SELECT
                p.deoris_user_id,
                p.user_name,
                p.user_email,
                COUNT(p.id)                                                         AS total_penalties,
                SUM(CASE WHEN p.status = 'unpaid' THEN p.amount ELSE 0 END)        AS unpaid_amount,
                SUM(CASE WHEN p.status = 'paid'   THEN p.amount ELSE 0 END)        AS paid_amount,
                SUM(CASE WHEN p.status = 'waived' THEN p.amount ELSE 0 END)        AS waived_amount,
                COUNT(CASE WHEN p.status = 'unpaid' THEN 1 ELSE NULL END)          AS unpaid_count
            FROM penalties p
            WHERE p.deleted_at IS NULL
            GROUP BY p.deoris_user_id, p.user_name, p.user_email
        ");

        // ── VIEW: borrowing_frequency_view ────────────────────────────────────
        DB::statement("DROP VIEW IF EXISTS borrowing_frequency_view");
        DB::statement("
            CREATE VIEW borrowing_frequency_view AS
            SELECT
                b.id                    AS book_id,
                b.title,
                b.author,
                b.category,
                COUNT(t.id)             AS borrow_count,
                MAX(t.borrow_date)      AS last_borrowed
            FROM books b
            LEFT JOIN transactions t ON t.book_id = b.id AND t.deleted_at IS NULL
            WHERE b.deleted_at IS NULL
            GROUP BY b.id, b.title, b.author, b.category
            ORDER BY borrow_count DESC
        ");

        // Stock is updated in Laravel transactions; keep these triggers absent
        // so availability is not adjusted twice.
        DB::unprepared("DROP TRIGGER IF EXISTS auto_decrement_available_on_borrow");
        DB::unprepared("DROP TRIGGER IF EXISTS auto_increment_available_on_return");

        // Inventory logs are written by application code with the acting DEORIS
        // user, so database triggers would create duplicate, anonymous logs.
        DB::unprepared("DROP TRIGGER IF EXISTS log_inventory_on_book_insert");
        DB::unprepared("DROP TRIGGER IF EXISTS log_inventory_on_book_update");
    }

    public function down(): void
    {
        DB::statement("DROP VIEW IF EXISTS overdue_books_view");
        DB::statement("DROP VIEW IF EXISTS inventory_availability_view");
        DB::statement("DROP VIEW IF EXISTS penalty_summary_view");
        DB::statement("DROP VIEW IF EXISTS borrowing_frequency_view");
        DB::unprepared("DROP TRIGGER IF EXISTS auto_decrement_available_on_borrow");
        DB::unprepared("DROP TRIGGER IF EXISTS auto_increment_available_on_return");
        DB::unprepared("DROP TRIGGER IF EXISTS log_inventory_on_book_insert");
        DB::unprepared("DROP TRIGGER IF EXISTS log_inventory_on_book_update");
    }
};
