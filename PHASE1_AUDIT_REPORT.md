# Phase 1: Complete Codebase Audit Report
## Advanced User Identity Verification and Order Fraud Prevention System
### Pastil sa Daet PHP Application

**Audit Date:** 2026-12-11
**Auditor:** Claude Code
**Constraint:** Do not modify any files until audit and implementation plan have been presented and approved.

---

## 1. Scope of Audit

The following files were read and analyzed as part of Phase 1:

### Customer-Facing Files
- `costumer/menu.php` - Main menu with product listings, search, category filters, order addition
- `include/header-costumer.php` - Navigation header with brand logo, mobile/desktop search, page navigation links, sign-in/my orders buttons
- `costumer/sign-in.php` - Sign-in page with form, password toggle, navigation links
- `costumer/index.php` - Home page with hero section, quick service highlights, favorites, daily bundle, order-ahead guide, brand story, store details, FAQ
- `include/place_order.php` - Order placement handler accepting POST JSON with items, name, mobile, pickup_time, service, guests
- `include/customer-auth.php` - Authentication handler supporting login, register, forgot-password, reset-password actions
- `assets/js/script.js` - Frontend JavaScript for menu filters, auth form submission, cart management, order placement, my orders status filtering, photo viewer modal

### Configuration Files
- `config/admin.php` - Admin credentials (username: admin@pastilsadaet.com, password_hash)
- `config/mail.php` - SMTP configuration with **plaintext credentials**
- `config/db.php` - PDO connection setup (localhost, pastil_db, root with empty password)

### Admin Files
- `admin-login.php` - Admin sign-in page
- `include/auth.php` - Admin auth check (`$_SESSION['admin_logged_in']`)
- `include/logout.php` - Session destruction and admin login redirect
- `include/auth-user.php` - User session check (`$_SESSION['user_logged_in']`)

### Supporting Files
- `tools/set-admin-password.php` - CLI tool for changing admin username/password
- `costumer/contact.php` - Contact form page
- `costumer/faq.php` - FAQ page
- `costumer/privacy-policy.php` - Privacy policy page

---

## 2. Security-Critical Findings

### 🔴 CRITICAL: Plaintext Credentials in config/mail.php
**File:** `config/mail.php` (lines 1-9)
```php
$host = 'smtp.gmail.com';
$port = 465;
$username = 'rhincejave@gmail.com';
$password = 'rhince1144';
```
**Risk:** Plaintext Gmail credentials stored in source code repository. If this repository is exposed or deployed to a public server, attacker gains full access to the associated Gmail account, which may be used to send spam, intercept password reset emails, or access other linked accounts.

**Constraint Violation:** "Do not hardcode API keys or credentials." This directly violates the user's explicit security constraint.

**Recommendation:** Move credentials to environment variables or a secure secrets management system. Never commit plaintext credentials to version control.

### 🔴 HIGH: Missing CSRF Protection
**Affected Endpoints:**
- `include/place_order.php` - Order placement via POST JSON, no CSRF token validation
- `include/customer-auth.php` - Login, register, forgot-password, reset-password actions, no CSRF tokens
- `admin-login.php` - Admin sign-in, no CSRF token
- `costumer/contact.php` - Contact form has a token (`$_SESSION['contact_token']`) but other forms do not

**Risk:** Without CSRF tokens, attackers can force authenticated users to perform actions unknowingly (e.g., placing fraudulent orders, changing account settings).

**Observation:** The contact form in `costumer/contact.php` generates a session token (`bin2hex(random_bytes(16))`) but this pattern is not replicated in other forms.

### 🔴 HIGH: Missing Rate Limiting
**Affected Endpoints:**
- `include/customer-auth.php` - Login, register, forgot-password actions have no rate limiting
- `admin-login.php` - Admin sign-in has no rate limiting
- `costumer/contact.php` - Contact form has no rate limiting

**Risk:** Without rate limiting, attackers can perform brute-force attacks on credentials, spam the contact form, or exhaust system resources through repeated order placement attempts.

### 🟡 MEDIUM: Insufficient Mobile Number Validation
**File:** `include/customer-auth.php` (line 43-45)
```php
$number = preg_replace('/[\s\-()]/', '', $text);
$number = preg_replace('/^\+?63(?=9\d{9}$)/', '0', $number);
return preg_match('/^09\d{9}$/', $number) ? ['phone_number', $number] : null;
```
**Issue:** The regex `/^09\d{9}$/` only checks format (starts with 09, exactly 9 digits after = 11 digits total), but does not validate:
- Carrier validity
- Number is not already registered
- Number is active/working
- International format normalization beyond PH format

**File:** `include/place_order.php` (line 28)
```php
if (!preg_match('/^[0-9+()\- ]{7,20}$/', $mobile)) fail('Enter a valid mobile number.');
```
**Issue:** Very permissive regex that accepts almost any string of 7-20 characters including special characters.

### 🟡 MEDIUM: No Bot Prevention on Forms
**Affected Forms:**
- No CAPTCHA or reCAPTCHA on any form (sign-in, register, contact, forgot-password)
- No honeypot fields
- No delayed submission or behavioral analysis
- No timeout on form interactions

**Risk:** Automated bots can submit forms at scale, enabling:
- Account creation with fake credentials
- Spam messages through contact form
- Fraudulent order placement

### 🟡 MEDIUM: Suspicious Empty Session Check
**File:** `include/auth-user.php` - Contains `empty $_SESSION[""]` check which appears to be a bug or placeholder.

### 🟢 LOW: Session Security Best Practices
**Positive findings:**
- `password_verify` used consistently for password authentication
- `password_hash` with `PASSWORD_DEFAULT` used during registration
- `session_regenerate_id(true)` called on login and logout
- Transactions with try/catch and rollback on deadlock (23000) in `place_order.php`
- PDO prepared statements used consistently for queries involving user input

---

## 3. Architectural Gaps

### 3.1 Database Schema Limitations
The following columns are likely missing from the `users` table or `orders` table based on code analysis:
- `email_verified` - Email verification status
- `phone_verified` - Phone number verification status
- `identity_level` - User identity level (guest, registered, verified, premium)
- `risk_score` - Fraud risk score per user/order
- `payment_status` - Payment tracking for orders
- `failed_login_attempts` - Rate limiting support
- `last_login` - Login tracking
- `verification_token` - Email/phone verification tokens
- `is_blocked` - Account blocking for fraud prevention

### 3.2 Missing Identity Verification Features
Based on the system requirements, the following are not implemented:
- **Email verification** flow (send verification link, mark email as verified)
- **Mobile/OTP verification** (send OTP to phone, verify before login)
- **Identity levels** (guest, registered, verified, premium with different privileges)
- **Bot prevention** (CAPTCHA, rate limiting) on all forms
- **CSRF protection** on all state-changing endpoints

### 3.3 Fraud Prevention Gaps
- No order risk assessment before placement
- No COD (Cash on Delivery) protection mechanism
- No payment verification beyond order number generation
- No suspicious order pattern detection
- No integration with delivery partner (Delive Ren) for order tracking

### 3.4 Admin Security Gaps
- Admin credentials stored in `config/admin.php` via file comparison (`hash_equals`), which is good
- No admin session rate limiting
- No admin activity logging
- No failed admin login tracking

### 3.5 Frontend Validation Inconsistencies
- Mobile number format validation exists in `script.js` is not visible in the excerpt but the PHP validation in `place_order.php` is permissive
- No frontend CSRF token generation or submission
- No frontend rate-limiting indicators

---

## 4. Code Quality & Patterns Observed

### Positive Patterns
| Pattern | Files | Status |
|---------|-------|--------|
| PDO prepared statements | `place_order.php`, `customer-auth.php`, `menu.php` | ✅ Consistent |
| password_hash with PASSWORD_DEFAULT | `customer-auth.php` (register), `admin.php` | ✅ Used |
| password_verify for authentication | `customer-auth.php` (login), `admin-login.php` | ✅ Used |
| Transactions with deadlock retry (23000) | `place_order.php` lines 87-111 | ✅ Implemented |
| session_regenerate_id on login/logout | `customer-auth.php`, `admin-login.php` | ✅ Used |
| htmlspecialchars for XSS prevention | Throughout | ✅ Used |
| TRIM and mb_substr for input sanitization | `place_order.php`, `customer-auth.php` | ✅ Used |

### Areas for Improvement
| Issue | Files | Severity |
|-------|-------|----------|
| Plaintext credentials in config | `config/mail.php` | 🔴 Critical |
| Missing CSRF tokens | Most POST endpoints | 🔴 High |
| No rate limiting | Auth forms, contact form | 🔴 High |
| Permissive mobile regex | `place_order.php` line 28 | 🟡 Medium |
| No bot prevention | All forms | 🟡 Medium |
| Suspicious empty session check | `include/auth-user.php` | 🟡 Medium |
| Inconsistent mobile validation | `customer-auth.php` vs `place_order.php` | 🟡 Medium |

---

## 5. Implementation Plan Summary

### Phase 1 (Completed) - Codebase Audit
✅ Systematic identification of all PHP, JS, and configuration files
✅ Security vulnerability documentation
✅ Architectural gap analysis
✅ Code pattern analysis

### Phase 2 - Technical Solution & Architecture
**Priority Order:**
1. **Fix config/mail.php** - Remove plaintext credentials, use environment variables
2. **Add CSRF protection** - Tokens for all forms and AJAX requests
3. **Implement rate limiting** - Login/registration/contact form throttling
4. **Strengthen mobile number validation** - Carrier-aware validation, format normalization
5. **Add bot prevention** - CAPTCHA or honeypot on critical forms
6. **Database schema enhancements** - Add verification, risk scoring, identity levels
7. **Admin security hardening** - Rate limiting, activity logging, failed attempt tracking

### Phase 3 - User Identity Verification
- Email verification flow (link generation, token storage, verification endpoint)
- Mobile/OTP verification (SMS integration structure, placeholder for credentials)
- Identity levels system (guest → registered → verified → premium)

### Phase 4 - Fraud Prevention
- Order risk assessment algorithm
- COD protection mechanisms
- Payment verification integration points
- Suspicious pattern detection

### Phase 5 - Admin Dashboard Enhancements
- Customer management with fraud flags
- Fraud monitoring dashboard
- Analytics integration
- Notification system

### Phase 6 - UI/UX Improvements
- Maintain existing visual identity (Bootstrap 5, Material Symbols, Inter font)
- Responsive design verification
- Clear feedback mechanisms for verification steps
- Accessibility improvements

### Phase 7 - Security & Database Hardening
- PDO prepared statements audit (already consistent ✅)
- CSRF token framework implementation
- Secure session management
- PH Data Privacy Act compliance documentation
- Secure credentials storage (env vars, secret management)

---

## 6. Required Configuration Changes (When Ready)

**Must not be claimed as working until tested:**

1. **config/mail.php** - Replace plaintext credentials with environment variable loading:
```php
// Currently (INSECURE):
$username = 'rhincejave@gmail.com';
$password = 'rhince1144';

// Target (after fix):
$username = $_ENV['SMTP_USERNAME'] ?? 'placeholder';
$password = $_ENV['SMTP_PASSWORD'] ?? 'placeholder';
// Document: "Set SMTP_USERNAME and SMTP_PASSWORD in .env file"
```

2. **Database schema** - Add missing columns for identity verification and fraud tracking

3. **CAPTCHA integration** - Add reCAPTCHA or honeypot fields (requires API keys - unavailable without configuration)

4. **Rate limiting** - Implement middleware or middleware-like patterns (requires redis or file-based counter)

---

## 7. Dependencies & External Services

| Feature | Status | Required Configuration |
|---------|--------|----------------------|
| SMTP email sending | ⚠️ Partially configured | `config/mail.php` has credentials but they're plaintext; mailer.php needed |
| Password reset system | ✅ Partially implemented | `password_resets` table, token-based flow exists in `customer-auth.php` |
| reCAPTCHA | ❌ Not implemented | Requires Google API keys |
| SMS OTP | ❌ Not implemented | Requires Twilio/Clickatell/api credentials |
| Database | ✅ Configured | `config/db.php` - localhost, root, pastil_db |

**Important:** "If a feature cannot be completed because credentials or external services are unavailable, implement the necessary integration structure and clearly identify what remains to be configured. Never claim that an untested integration works."

---

## 8. Immediate Action Items (Before Any Modifications)

1. **🔴 URGENT:** Remove plaintext credentials from `config/mail.php` and document that SMTP credentials must be set via environment variables
2. **🔴 URGENT:** Add CSRF token generation and validation to all POST forms and AJAX endpoints
3. **🔴 URGENT:** Implement rate limiting on login, registration, and contact form submissions
4. **🟡 HIGH:** Strengthen mobile number validation beyond simple regex format check
5. **🟡 HIGH:** Add bot prevention (CAPTCHA or honeypot) to critical forms (sign-in, contact, register)
6. **🟡 MEDIUM:** Enhance database schema with identity verification and fraud tracking columns
7. **🟢 LOW:** Fix suspicious empty `$_SESSION[""]` check in `include/auth-user.php`

---

## 9. Audit Conclusion

The Pastil sa Daet application has a solid foundation with:
- Consistent PDO prepared statement usage
- Proper password hashing with `password_verify`/`PASSWORD_DEFAULT`
- Transaction-based order insertion with deadlock handling
- Session regeneration on auth changes

However, there are **critical security vulnerabilities** that must be addressed before the system can be considered secure for user data and order processing:

1. **Plaintext SMTP credentials** in `config/mail.php` pose an immediate risk if the repository is exposed
2. **Missing CSRF protection** across all state-changing endpoints
3. **Absent rate limiting** enables brute-force and abuse attacks
4. **Insufficient validation** on mobile numbers and inputs
5. **No bot prevention** allows automated abuse of all forms

**Next Step:** Present this audit report to the user and request approval before proceeding with any modifications. The user has explicitly stated: "Do not modify any files until the audit and implementation plan have been presented and approved."

---
*This report was generated as part of Phase 1: Complete Codebase Audit for the Advanced User Identity Verification and Order Fraud Prevention System.*