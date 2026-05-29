# LibrarySys — DEORIS Module Architecture

## Service Identity

| Key | Value |
|-----|--------|
| Service name | LibrarySys |
| Service key | `librarysys-service` |
| API prefix (web SPA) | `/library-sys/api` |
| API prefix (REST) | `/api/v1` |
| Portal URL | `PORTAL_URL` / `https://deoris.test` |
| Config | `config/librarysys.php` |

---

## Identity Model (DEORIS-only)

- **No local `users` table.** Accounts live in the DEORIS portal only.
- After iframe SSO (`module-bridge.js` on the portal), the UI calls `POST /library-sys/api/sso/session` to bind `sso_id`, `sso_role`, `sso_name`, and `sso_email` to this module session.
- Library records store `deoris_user_id`, `user_name`, and `user_email` (denormalized snapshot for audit/history).
- API routes require a valid portal session via `EnsurePortalSession` middleware.
- Requests forwarded through the DEORIS API gateway may use `X-Portal-User-*` headers from `X-Forwarded-By: deoris-portal`.

---

## Database (owned by LibrarySys)

### Tables
| Table | Purpose |
|-------|---------|
| `books` | Book catalog with availability tracking |
| `transactions` | Borrow/return/overdue/penalized records |
| `visits` | Library check-in/check-out log |
| `penalties` | Overdue fines and payment tracking |
| `inventory_logs` | Every inventory change (add/borrow/return/adjust) |
| `notifications` | Per-user notification inbox |
| `event_outbox` | Reliable event publishing (outbox pattern) |
| `activity_logs` | System-wide activity feed |
| `sessions` | Laravel session storage |
| `cache` | Laravel cache storage |
| `jobs` | Laravel queue jobs |

### Views
| View | Purpose |
|------|---------|
| `overdue_books_view` | All overdue transactions with days overdue + estimated fine |
| `inventory_availability_view` | Book stock status (in_stock / low_stock / out_of_stock) |
| `penalty_summary_view` | Per-user penalty totals (unpaid/paid/waived) |
| `borrowing_frequency_view` | Most-borrowed books analytics |

### Triggers
| Trigger | Purpose |
|---------|---------|
| `auto_decrement_available_on_borrow` | Decrements `available_copies` on INSERT with status=borrowed |
| `auto_increment_available_on_return` | Increments `available_copies` on UPDATE to status=returned |
| `log_inventory_on_book_insert` | Auto-logs inventory on new book creation |
| `log_inventory_on_book_update` | Auto-logs inventory changes on book update |

---

## REST API — `/api/v1/*`

All routes require portal session. Rate limited: 60 req/min.

### Books
```
GET    /api/v1/books
GET    /api/v1/books/categories
GET    /api/v1/books/{id}
POST   /api/v1/books
PUT    /api/v1/books/{id}
DELETE /api/v1/books/{id}
GET    /api/v1/catalog
GET    /api/v1/search?q=
```

### Transactions
```
GET    /api/v1/transactions
POST   /api/v1/transactions/borrow
POST   /api/v1/transactions/{id}/return
POST   /api/v1/transactions/{id}/renew
DELETE /api/v1/transactions/{id}
GET    /api/v1/borrow-history
```

### Penalties
```
GET    /api/v1/penalties
GET    /api/v1/penalties/summary
GET    /api/v1/penalties/{id}
POST   /api/v1/penalties/{id}/pay
POST   /api/v1/penalties/{id}/waive
```

### Inventory
```
GET    /api/v1/inventory
GET    /api/v1/inventory/logs
GET    /api/v1/inventory/analytics
```

### Notifications
```
GET    /api/v1/notifications
POST   /api/v1/notifications/{id}/read
POST   /api/v1/notifications/read-all
```

### Integrations
```
POST   /api/v1/clearcheck/validate   (ClearCheck clearance check)
GET    /api/v1/federated-search      (DEORIS federated search)
```

---

## Borrowing Workflow

1. Student/Librarian authenticates through DEORIS Portal (iframe SSO)
2. `POST /library-sys/api/sso/session` binds portal identity to session
3. Student searches book catalog
4. Borrow request submitted — system validates:
   - Book availability (`available_copies > 0`)
   - No unpaid penalties
   - No overdue books
   - Borrowing limit (max 3 active)
5. Transaction created, `available_copies` decremented
6. `BookBorrowed` event dispatched → outbox queued
7. Due date notification sent to user
8. Librarian processes return → `available_copies` incremented
9. `BookReturned` event dispatched → ClearCheck cache invalidated

### Transaction Statuses
`requested` → `borrowed` → `overdue` → `penalized` → `returned` | `lost`

---

## Event-Driven Communication

Events are written to `event_outbox` table first (outbox pattern), then published to DEORIS Event Hub by the `PublishPendingEvents` job every minute.

### Events Published
| Event | Trigger |
|-------|---------|
| `BookBorrowed` | Book successfully borrowed |
| `BookReturned` | Book returned by librarian |
| `PenaltyIssued` | Overdue penalty auto-issued |
| `InventoryUpdated` | Book added/updated/adjusted |
| `DueDateExceeded` | Overdue detection job runs |

Each event includes: `event_id`, `event_name`, `source_service`, `payload`, `schema_version`, `correlation_id`, `nonce`, `signature` (HMAC-SHA256).

---

## Queue Workers

| Queue | Job | Schedule |
|-------|-----|----------|
| `library` | `ProcessOverdueBooks` | Daily 00:05 |
| `notifications` | `SendDueDateAlerts` | Daily 08:00 |
| `events` | `PublishPendingEvents` | Every minute |

Run workers: `php artisan queue:work redis --queue=library,notifications,events,inventory`

---

## ClearCheck Integration

`POST /api/v1/clearcheck/validate` — called by ClearCheck to verify library clearance.

Returns:
```json
{
  "deoris_user_id": 1001,
  "cleared": false,
  "active_borrows": 1,
  "unpaid_penalties": 1,
  "total_penalty": 40.00,
  "source": "LibrarySys"
}
```

Responses are cached for 5 minutes. Cache is invalidated on book return or penalty payment.

---

## Roles & Permissions

| Action | Admin | Librarian | Student |
|--------|-------|-----------|---------|
| Add/edit books | ✅ | ✅ | ❌ |
| Delete books | ✅ | ❌ | ❌ |
| Manage visits | ✅ | ✅ | ❌ |
| Approve returns | ✅ | ✅ | ❌ |
| Borrow books | ✅ | ✅ | ✅ (own only) |
| View all transactions | ✅ | ✅ | ❌ |
| View own transactions | ✅ | ✅ | ✅ |
| Mark penalty paid | ✅ | ✅ | ❌ |
| Waive penalty | ✅ | ❌ | ❌ |
| View inventory | ✅ | ✅ | ❌ |
| View analytics | ✅ | ✅ | ❌ |

---

## Deployment

```bash
# 1. Install dependencies
composer install --no-dev --optimize-autoloader

# 2. Configure environment
cp .env.example .env
php artisan key:generate

# 3. Run migrations
php artisan migrate --seed

# 4. Start queue workers (via Supervisor)
supervisorctl reread && supervisorctl update && supervisorctl start all

# 5. Start scheduler (via Supervisor or cron)
# Add to crontab: * * * * * php /path/to/artisan schedule:run >> /dev/null 2>&1
```

See `supervisor/librarysys-worker.conf` for Supervisor configuration.
