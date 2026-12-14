# Final Report — Pastil sa Daet Email & Phone Verification (ce04)

Date: 2026-12-14
Scope: ce04 "CRITICAL FIX — Pastil sa Daet Email and Phone Verification Not Working" + "ADDITIONAL REQUIREMENT — USE CLAUDE CODE PLUGINS AND DEVELOPMENT TOOLS".

Legend: **TESTED** = proven by an automated end-to-end run against the live app on this machine. **IMPLEMENTED** = code exists, lint-clean, but not separately exercised end-to-end. **BLOCKED** = cannot be tested until the operator supplies real credentials.

---

## 1. Root cause of the missing verification email

There was no single bug — three real defects were found and fixed:

1. **No local SMTP target.** PHP `mail()` on XAMPP does not deliver anywhere by default. The mailer now uses real SMTP from `.env` (SMTP_HOST/SMTP_PORT/SMTP_USERNAME/SMTP_PASSWORD), and local testing runs against **Mailpit** (localhost:1025, inbox at localhost:8025). This is why the user never received anything during local testing.
2. **Registration reported success regardless of delivery.** `include/customer-auth.php` now only returns `email_sent: true` when the SMTP send actually returns true; on failure the account is still created but the response says the email could **not** be sent (never a false success), and the reason goes only to the PHP error log.
3. **Verification flow gaps** (token validation, resend cooldown, unverified-order block) — fixed as described in §3/§5 below.

## 2. Does SMTP actually work? — TESTED

Yes, against Mailpit on this machine. Evidence from the re-run E2E suite today (`e2e_test.php`):

- `POST register` → response `success:1, email_sent:1`; DB row: `email_verified=0`, `verification_token` = sha256 (64 hex chars), `email_verification_sent_at` set.
- Mailpit API query found the message: From `dev@pastil.local`, Subject "Verify your Pastil sa Daet account", body contains the verification link with a 64-char token.
- Opening the link (fresh session) → `success:1 "Email verified. You are now logged in."`; DB `email_verified=1`, token cleared to NULL.
- Token reuse / invalid / malformed tokens → `400 "Invalid or already verified token."`
- Immediate resend → allowed once, then `429 "Please wait 60 seconds..."`. Resend for an unknown address → generic `200` (no account enumeration), `mailDelta=0` (no email sent).
- Resent token stored hashed, length 64.

Real outbound email (Gmail etc.) is **BLOCKED** on this dev machine by design: it requires real SMTP credentials in `.env` (see §9). The SMTP client code path exercised by Mailpit is the same code path used for production SMTP.

## 3. Files created / modified

**Created:**
- `include/verification/SmsProviderInterface.php` — provider contract (provider-independent SMS architecture).
- `include/verification/SmsService.php` — facade; providers: `none` (refuses all sends), `log` (dev-only, writes to PHP error log), `twilio`, `semaphore` (PH). Returns false on any send failure; app never pretends an SMS went out.
- `include/verification/PhoneVerificationService.php` — OTP service: 6 random digits (CSPRNG), stored **only as sha256 hash**, 10-minute expiry, single-use, 60 s resend cooldown, 5 sends/hour, 5 verify attempts per window; all clock math in SQL (`NOW() ± INTERVAL`) to avoid PHP/MySQL timezone skew; PH mobile normalization (09…, +639…, 639… → 09XXXXXXXXX).
- `costumer/verify-phone.html` — OTP entry UI in the existing design; shows masked number; when no SMS provider is configured it says phone verification is unavailable and never offers to send a code.
- `costumer/verify-email.html`, `costumer/verify-email-required.html` — verification pages (existing pattern, phone step wired after email verification).
- `db/migrate_phone_verification.sql` — idempotent MariaDB migration (columns below).
- `.env.example` — configuration template incl. `REQUIRE_PHONE_VERIFICATION`.
- `FINAL_REPORT_VERIFICATION.md` — this file.

**Modified:**
- `include/customer-auth.php` — registration sends the verification email through the SMTP mailer and reports failure honestly; added phone-status / request-phone-otp / verify-phone-otp endpoints (session + CSRF protected).
- `include/mailer.php` — SMTP client (implicit TLS 465 + STARTTLS 587/25), `.env` loading.
- `include/auth-user.php` — **was missing its `<?php` opening tag** (found in this review): the file is the customer-page auth gate; without the tag its PHP code would print as text and enforce nothing. Fixed; `php -l` clean.
- `include/place_order.php` — server-side `email_verified` check from DB (never trusts the frontend), plus the new admin-configurable phone gate (§5).
- `include/auth.php` — admin gate (cookie flags, session regeneration).
- `include/cancel-order.php`, `admin/admin-order-details.php`, `assets/js/script.js`, `costumer/account-created.html` — integration with the verification flow.

**DB changes (`users` table)** — adapt to existing schema, no duplicates created:
`phone_verified` (default 0), `phone_verification_token_hash` (sha256), `phone_verification_expires_at`, `phone_verification_sent_at`, `phone_verification_send_count`, `phone_verification_attempts`, `phone_verified_at`. Applied via `db/migrate_phone_verification.sql` (idempotent; already applied on this machine).

## 4. Phone verification — TESTED (flow), BLOCKED (real SMS delivery)

Automated suite `phone_otp_test2.php`: **35 passed, 0 failed**, re-confirmed today against the live app. Proven:

- Register → `phone_verified=0`, no OTP hash in DB.
- OTP endpoints require a signed-in session (401 otherwise, ×4 checks).
- Request OTP → sha256 hash (len 64) + expiry stored; OTP captured from the log provider by E.164 number.
- Resend within 60 s → `429` cooldown.
- Wrong OTP → rejected, attempts counter incremented.
- Correct OTP → `phone_verified=1`, hash cleared, `phone_verified_at` set, attempts reset.
- OTP reuse after success → rejected; further OTP requests refused once verified.
- Expired OTP → rejected, account still unverified; new OTP after expiry works.
- Brute force: 5 wrong attempts → even the correct OTP is rejected ("Too many incorrect attempts"), hash cleared, account still unverified.

**Real SMS delivery is BLOCKED**: no Twilio/Semaphore credentials exist on this machine. Dev used `SMS_PROVIDER=log` (OTPs written to the PHP error log) — that is a development stand-in, **not** a claim that SMS delivery works. ce04 constraint honored: nothing simulated a successful phone verification in the product; the log provider is explicit, documented, dev-only.

## 5. Admin-configurable phone policy — TESTED

New: `REQUIRE_PHONE_VERIFICATION=1` in `.env` (documented in `.env.example`, default `0`) makes `include/place_order.php` reject orders (`403`) from customers whose `phone_verified` is 0, checked server-side from the DB. E2E test (16/16 passing):

- Flag OFF + unverified phone → order placed (HTTP 200, row in DB).
- Flag ON + unverified phone → `403`, message mentions phone, **no order row created**.
- Flag ON + verified phone → order placed.
- Flag OFF restored → order placed.

## 6. Security tests performed

- **Unverified email order attempt** → `403` from `place_order.php` (server-side DB check; TESTED in earlier phase, still in place).
- **Modified frontend verification flags** → impossible: `place_order.php` reads `email_verified`/`phone_verified` from the `users` table, never from the request payload.
- **Another account's token/OTP** → tokens are looked up by user + hash; the OTP suite proves single-use and per-account handling; reuse and foreign/expired/malformed values are rejected.
- **Repeated verification** → reuse rejected (`400`); verified accounts refuse further OTP requests.
- **Direct API bypass** → OTP endpoints require session (401) and CSRF (403 on mismatch); order endpoints require login + CSRF + server-side verification checks.
- **Ownership** → `load_order()` returns orders only to their owner or the placing session; `myorders.php` is scoped by `user_id`; `cancel-order.php` checks ownership + status whitelist + CSRF.
- **No enumeration** → resend for unknown email returns the same generic 200 with no email sent.
- **Latent auth-bypass defect fixed**: `include/auth-user.php` had no `<?php` tag (code would print as text instead of enforcing auth if ever included). Fixed. No file currently includes it, so no customer data was ever exposed.

**Known cosmetic issues (not security holes), flagged for a future pass:**
- `cancel-order.php` writes audit-log rows with `user_type='admin'` even for customer-initiated cancellations.
- Order expiry timestamps are computed with PHP `date()` while verification math is SQL-side; the comparison is `strtotime`-based and consistent, but a single-clock (SQL) approach would be cleaner.

## 7. SMS credentials still needed? — YES, for production

To send real SMS, set in `.env`:
- `SMS_PROVIDER=twilio` + `TWILIO_ACCOUNT_SID`, `TWILIO_AUTH_TOKEN`, `TWILIO_FROM_NUMBER`; or
- `SMS_PROVIDER=semaphore` + `SEMAPHORE_API_KEY`, `SEMAPHORE_SENDER_NAME` (PH provider).

Until then, phone verification must stay in dev mode (`SMS_PROVIDER=log`) or `none`.

## 8. Remaining configuration steps for production

1. Copy `.env.example` → `.env`; set real SMTP credentials (e.g. Gmail app password), `MAIL_FROM`.
2. Remove or set `MAIL_DEV_MODE` unset/0 — never in production (it logs verification links to the error log instead of sending).
3. Set a real SMS provider + keys, and set `REQUIRE_PHONE_VERIFICATION=1` if phone verification should gate ordering.
4. Ensure `.env` is **not** web-accessible (it lives outside `htdocs`-served routing only by convention here — move it above the document root or deny access in Apache config).
5. Run `db/migrate_phone_verification.sql` on the production DB (idempotent).

## 9. Confirmation of ce04 safety constraints

- `email_verified` is **never** set at registration (TESTED: DB shows 0 after register).
- `phone_verified` is set **only** after correct OTP validation (TESTED: wrong/expired/brute-forced paths all leave it 0).
- No hardcoded tokens/OTPs — CSPRNG-generated, hashed at rest.
- Tokens/OTPs/credentials never appear in customer-facing responses or frontend HTML; the log provider is the only place OTPs are written and it is dev-only.
- Registration never claims "email sent" when the mailer fails (`email_sent` mirrors the real send result).
- Frontend verification flags are never trusted; everything is checked server-side from the DB.

## 10. Tools used (per ce04 additional requirement)

- **Mailpit** (local SMTP tester, :1025/:8025) — captured and verified real SMTP delivery of verification emails; used as evidence source in §2.
- **php -l** — syntax lint on every created/modified file (all clean).
- **PHP CLI E2E harnesses** (curl-based, own scripts): `e2e_test.php` (email flow), `phone_otp_test2.php` (35-check OTP suite), phone-gate test (16 checks) — all run against the live Apache/PHP app and MariaDB.
- **mysql via PDO CLI** — schema inspection, test-data setup/teardown, migration validation (idempotent re-run safe).
- **git** — change tracking.
- Plugins/skills: Superpowers process skills, session task tracking. No third-party plugin was given credentials; no production data or credentials were exposed to any tool; all testing used the local dev DB (`pastil_db`) and throwaway test accounts, deleted after the runs.

**Implemented vs tested vs blocked, in one line:** the email and phone verification flows are implemented and TESTED end-to-end on this machine (via Mailpit and the dev log SMS provider); real outbound email and real SMS delivery are BLOCKED pending production SMTP and SMS credentials; no verification flag is ever set automatically.
