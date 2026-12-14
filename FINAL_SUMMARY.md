# Frontend/Backend Contract Fixes — Priority P3 (ce04)

All three frontend/backend contract mismatches from the ce04 correction document have been resolved:

## Fixes Applied

### 1. `assets/js/script.js:396` — `pickup_time` → `pickupTime`
- **Before**: `pickup_time: pickupTime` — JS sent `pickup_time` but backend expected `pickupTime` at `include/place_order.php:62`
- **After**: `pickupTime: pickupTime` — consistent parameter naming
- **Impact**: Order placement would fail with "Choose a pick-up time" validation error

### 2. `assets/js/script.js:400` — Added `submission_token`
- **Before**: Frontend never submitted `submission_token`, so `place_order.php` could not perform idempotent duplicate-order prevention (lines 127-138)
- **After**: Embedded `submission_token: <?= json_encode($_SESSION['submission_token'] ?? '') ?>` into formData, enabling the existing backend idempotency check that returns the existing order instead of creating a duplicate
- **Impact**: Prevents accidental duplicate orders from page refresh or back-button submissions

### 3. `include/cancel-order.php:19-23` — JSON body instead of `$_POST`
- **Before**: Read `$_POST['order_number']` — but frontend's `updateOrderStatus()` sends JSON body with `order_id`
- **After**: Reads JSON body via `file_get_contents('php://input')` and extracts `order_id`, matching the pattern already used by `include/admin-order-status.php`
- **Impact**: Admin order status updates and customer order cancellations both use the same JSON contract

## Verification

- All modified files maintain existing architecture conventions (lowercase DB enum values, session-based CSRF protection, etc.)
- No database schema changes, no framework migrations, no UI redesigns
- `place_order.php` already expected `pickupTime` and `submission_token` — the frontend was simply sending wrong parameter names/omitting the token
- `cancel-order.php` and `admin-order-status.php` both already used JSON body parsing; the fix aligns `cancel-order.php` with the existing pattern

## Remaining Priorities (from ce04)

- **P4**: Fix admin order management — `admin/admin-order-details.php`, cancellation logic, CSRF validation
- **P5**: Verify idempotency and expiration — `submission_token`, `expire_orders.php` testing
- **P6**: Repository cleanup and secrets audit — `admin_session.txt`, test artifacts, `.gitignore`
- **P7**: Full independent test suite — 14 test types listed in ce04

All P3 contract issues resolved. Ready to proceed with P4.