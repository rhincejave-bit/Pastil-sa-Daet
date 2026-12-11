---
name: phase5_requirements
description: User requirements for Phase 5 frontend development - backend improvements needed
metadata:
  type: reference
---

# Phase 5 Preconditions — Backend Requirements

Per user feedback on PHASE4_TESTING_REPORT.md, the following backend improvements must be completed before proceeding to frontend development.

## 1. Server-Side Order Expiration

**Requirement:** Store authoritative expiration timestamp in database; implement server-side expiration independently of browser activity; scheduled mechanism for XAMPP; only Awaiting Confirmation orders; prevent expired from being confirmed/prepared; process exactly once; record in order history and audit log.

**Current State:** `place_order.php` has `$_SESSION['order_expires_at']` (24-hour session variable) and JavaScript polling that checks every 3 seconds. No database column for expiration exists yet.

**Required Changes:**
- Add `order_expires_at` column to `orders` table in migration `db/migration_20261211_identity_fraud.sql`
- Implement server-side expiration check in `place_order.php` before order creation
- Implement a cron/scheduled task mechanism for XAMPP to process expirations
- Ensure expiration only applies to `Awaiting Confirmation` status
- Prevent orders from being confirmed/prepared when expired
- Record expiration events in `admin_audit_log`
- Add verification queries to check expiration state

**Migration addition (order_thresholds pattern):**
```sql
-- Add order_expires_at column to orders
ALTER TABLE orders ADD COLUMN order_expires_at DATETIME NULL AFTER pickup_time;
```

**Expiration processing procedure** (for cron or manual run):
```sql
-- Mark expired orders (run periodically, e.g., via Windows Task Scheduler or cron)
UPDATE orders SET status = 'Expired' WHERE status = 'Awaiting Confirmation' 
  AND order_expires_at IS NOT NULL AND order_expires_at < NOW();
```

## 2. Robust Duplicate Order Prevention

**Requirement:** Unique submission token per checkout; store token with order; database uniqueness; prevent simultaneous duplicates; return existing order on retry; allow new tokens for new orders.

**Current State:** Session-based `$_SESSION['placed_orders']` + DB check within 1 minute. No unique token or database constraint.

**Required Changes:**
- Add `submission_token` column to `orders` table with UNIQUE constraint
- Generate token in `place_order.php` before order insertion
- Add DB-level UNIQUE constraint on `submission_token`
- Use INSERT ... ON DUPLICATE KEY to return existing order
- Token generation: `bin2hex(random_bytes(32))`
- Validate token before creating new order

**Migration addition:**
```sql
-- Add submission_token with UNIQUE constraint
ALTER TABLE orders ADD COLUMN submission_token VARCHAR(64) UNIQUE NULL AFTER order_expires_at;
```

**Idempotent insertion pattern:**
```php
$stmt = $pdo->prepare(
  'INSERT INTO orders (order_number, user_id, customer_name, customer_phone, service_type, pickup_time, total_amount, submission_token) 
   VALUES (?, ?, ?, ?, ?, ?, ?, ?)
   ON DUPLICATE KEY UPDATE order_number = VALUES(order_number)'
);
```

## 3. Order Status State Machine

**Requirement:** Every status transition enforced on backend; customers cannot mark as Preparing/Completed/No-Show; cannot change status through manipulated requests; admins follow valid transitions; transactions and locking for concurrent updates.

**Current State:** Status enum has 9 values. `place_order.php` sets `Awaiting Confirmation` by default. `include/admin-order-status.php` handles admin updates with validation.

**Required Changes:**
- Implement status transition validation on ALL endpoints
- Customers can only: cancel their own order, or maintain status
- Admin transitions must validate from→to transitions
- Use `FOR UPDATE` locking or transaction-level locking
- Document valid transition matrix

**Valid transition matrix (proposed):**
```
Awaiting Confirmation → Confirmed (admin)
Awaiting Confirmation → Expired (system/expiry or admin)
Awaiting Confirmation → Customer Cancelled (customer)
Confirmed → Preparing (admin)
Preparing → Ready for Pickup (admin)
Ready for Pickup → Completed (admin)
Any → Customer Cancelled (customer within window)
```

**Transition enforcement in `include/admin-order-status.php`:**
```php
// Validate transition from current status to new status
$validTransitions = [
    'Awaiting Confirmation' => ['Confirmed', 'Expired', 'Customer Cancelled'],
    'Confirmed' => ['Preparing'],
    'Preparing' => ['Ready for Pickup'],
    'Ready for Pickup' => ['Completed'],
    'Customer Cancelled' => [],
    'Expired' => [],
    'No-Show' => [],
];
```

## 4. Customer Ownership and Authorization

**Requirement:** Verify every endpoint individually; customers cannot access another customer's order information or modify another customer's orders; administrator actions require server-side authentication.

**Current State:** `place_order.php` has basic login check. `order-status.php` checks if order belongs to current user but still returns status even if not. No explicit admin authentication check in `admin-order-status.php` beyond CSRF.

**Required Changes:**
- `place_order.php`: Verify `$_SESSION['user_id']` matches order's `user_id`; fail 403 if mismatch
- `order-status.php`: If user logged in, only return orders belonging to that user; if admin, return all (with audit)
- `cancel-order.php`: New endpoint - verify customer owns order, check cancellation window, update status to `Customer Cancelled`
- `admin-order-status.php`: Add admin authentication check (verify `$_SESSION['admin_logged_in']` or `$_SESSION['username']`); verify admin is actually admin before allowing status changes

**Auth check pattern for admin-order-status.php:**
```php
// At the top, after session_start + auth require:
if (empty($_SESSION['admin_logged_in']) || $_SESSION['admin_role'] !== 'admin') {
    http_response_code(403);
    exit('Admin access required.');
}
```

## 5. Actual Testing Classification

**Requirement:** Distinguish: A) Static/code-level verification, B) PHP syntax verification, C) JavaScript syntax verification, D) Database migration execution, E) Actual backend integration testing, F) Security testing. Do not classify unexecuted tests as passed.

**Current State:** Phase 4 report has all categories but marks everything as "code-level verified" with no runtime execution.

**Required Changes:**
- Separate verified vs untested clearly
- Provide XAMPP testing procedure for each component
- List what requires PHP/MySQL vs what can be verified statically
- Prepare test scripts the user can run

**Testing categories documentation:**
```
A. Static/code-level verification ✅ (already done)
B. PHP syntax verification ✅ (node --check passes)
C. JavaScript syntax verification ✅ (node --check passes)
D. Database migration execution ❌ (no PHP/MySQL available)
E. Actual backend integration testing ❌ (requires XAMPP setup)
F. Security testing ❌ (requires runtime environment)
```

## 6. Credential Security

**Requirement:** SMTP credentials from environment variables; excluded from Git; previously exposed credentials identified for rotation; no credentials in documentation or source examples.

**Current State:** `config/mail.php` and `config/admin.php` are gitignored. No SMTP credentials in source. User personal data + bcrypt hashes ARE in pushed git history.

**Required Changes:**
- Verify no credentials in git history
- Ensure env var pattern is established
- Document any previously exposed credentials
- Prepare rotation recommendations if needed

**Environment variable pattern:**
```env
; .env file (gitignored)
SMTP_HOST=smtp.example.com
SMTP_USER=username
SMTP_PASS=password
```

## 7. Final Deliverable — Updated PHASE4_TESTING_REPORT.md

**Required Updates:**
- Document all remaining vulnerabilities from requirements 1-6
- List all corrections made
- List all modified files
- Document actual test results (PHP syntax only)
- Document untested functionality with reasons
- Provide manual XAMPP testing instructions
- List production deployment requirements
- Do NOT mark project production-ready
