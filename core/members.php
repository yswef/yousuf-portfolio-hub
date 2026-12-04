<?php
declare(strict_types=1);
/**
 * Unified member accounts (v2.7.0) — ONE login for the hub and every hosted site.
 *
 * - tables members / member_sessions (created idempotently; migrate_all() core v5 creates them too);
 * - a long-lived opaque cookie (ysid_m) whose SHA-256 hash is stored in member_sessions — no PHP session is
 *   needed, so the same account works on /<lang>/…, /s/<slug>/… and inside the PHP site kit;
 * - registration: setting members_registration = open (default) | closed;
 * - verification without SMTP (owner's choice): a 6-digit code is shown on screen right after registration
 *   and has to be typed once — setting members_verify = 1 (default) | 0;
 * - status: pending (registered, code not entered yet) → active → disabled (owner action).
 *
 * Every function is defensive: a missing table or a database hiccup never breaks a public page.
 */

const MEMBER_COOKIE = 'ysid_m';
const MEMBER_SESSION_DAYS = 30;
const MEMBER_CODE_TTL = 1800;          // seconds a verification code stays valid

function members_schema(array $T): array {
    return [
        "CREATE TABLE IF NOT EXISTS members (id {$T['id']}, email VARCHAR(190) NOT NULL UNIQUE, pass_hash VARCHAR(255) NOT NULL, display_name VARCHAR(150) NULL,
            status VARCHAR(20) DEFAULT 'pending', verified INT DEFAULT 0, verify_hash VARCHAR(64) NULL, verify_expires INT NULL,
            sync_data {$T['big']} NULL, created INT, updated INT, last_login INT NULL)" . $T['tail'],
        "CREATE TABLE IF NOT EXISTS member_sessions (id {$T['id']}, member_id INT NOT NULL, token_hash VARCHAR(64) NOT NULL UNIQUE, ip_hash VARCHAR(40) NULL,
            created INT, last_seen INT, expires INT, revoked INT DEFAULT 0)" . $T['tail'],
        "CREATE INDEX idx_ms_member ON member_sessions (member_id)",
    ];
}
/** Idempotent: public requests must never fail on a missing table. */
function members_ensure_schema(): void {
    static $done = false;
    if ($done) return;
    $done = true;
    try {
        if (table_exists('members') && table_exists('member_sessions')) return;
        foreach (members_schema(schema_types()) as $sql) {
            try { db()->exec($sql); }
            catch (Throwable $e) { if (!preg_match('/already exists|duplicate/i', $e->getMessage())) error_log('[members] schema: ' . $e->getMessage()); }
        }
    } catch (Throwable $e) { error_log('[members] ensure schema: ' . $e->getMessage()); }
}

/* ------------------------------------------------------------------ settings + validation */

function member_registration_open(): bool { return setting('members_registration', 'open') !== 'closed'; }
function member_verify_required(): bool { return setting('members_verify', '1') !== '0'; }
function member_email_clean(string $email): string { return strtolower(trim($email)); }
function member_email_ok(string $email): bool { return $email !== '' && mb_strlen($email) <= 190 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false; }
function member_pass_ok(string $pass): bool { return strlen($pass) >= 8 && strlen($pass) <= 200; }
/** Rate-limit helper that never throws when the table is missing. */
function member_rate(string $bucket, int $limit, int $window): bool {
    try { return rate_hit($bucket, $limit, $window); } catch (Throwable $e) { return true; }
}
function member_count(): int { try { members_ensure_schema(); return (int)val('SELECT COUNT(*) FROM members'); } catch (Throwable $e) { return 0; } }

/* ------------------------------------------------------------------ registration + verification */

function member_code_set(int $memberId): string {
    $code = str_pad((string)random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    upd('members', ['verify_hash' => hash('sha256', $code), 'verify_expires' => time() + MEMBER_CODE_TTL, 'updated' => time()], 'id=?', [$memberId]);
    return $code;
}
/** Creates an account. Returns ['ok'=>true,'member_id'=>..,'code'=>..,'verified'=>bool] or ['ok'=>false,'error'=>code]. */
function member_register(string $email, string $pass, string $name): array {
    members_ensure_schema();
    if (!member_registration_open()) return ['ok' => false, 'error' => 'closed'];
    $email = member_email_clean($email); $name = mb_substr(trim($name), 0, 150);
    if (!member_email_ok($email)) return ['ok' => false, 'error' => 'invalid_email'];
    if (!member_pass_ok($pass)) return ['ok' => false, 'error' => 'weak_password'];
    if (!member_rate('member_reg:' . hmac(client_ip()), 8, 3600)) return ['ok' => false, 'error' => 'too_many'];
    $need = member_verify_required();
    try {
        if (row('SELECT id FROM members WHERE email=?', [$email])) return ['ok' => false, 'error' => 'email_exists'];
        $now = time();
        $id = ins('members', ['email' => $email, 'pass_hash' => password_hash($pass, PASSWORD_DEFAULT), 'display_name' => $name !== '' ? $name : explode('@', $email)[0],
            'status' => $need ? 'pending' : 'active', 'verified' => $need ? 0 : 1, 'sync_data' => '{}', 'created' => $now, 'updated' => $now]);
        return ['ok' => true, 'member_id' => $id, 'code' => $need ? member_code_set($id) : '', 'verified' => !$need];
    } catch (Throwable $e) {
        error_log('[members] register: ' . $e->getMessage());
        try { if (row('SELECT id FROM members WHERE email=?', [$email])) return ['ok' => false, 'error' => 'email_exists']; } catch (Throwable $e2) {}
        return ['ok' => false, 'error' => 'db'];
    }
}
/** Checks the 6-digit code shown after registration. */
function member_verify_code(int $memberId, string $code): array {
    members_ensure_schema();
    try {
        $m = row('SELECT id, verified, verify_hash, verify_expires FROM members WHERE id=?', [$memberId]);
        if (!$m) return ['ok' => false, 'error' => 'invalid_code'];
        if ((int)$m['verified'] === 1) return ['ok' => true, 'already' => true];
        if (!member_rate('member_verify:' . $memberId, 8, 900)) return ['ok' => false, 'error' => 'too_many'];
        $code = trim($code);
        if (!preg_match('/^\d{6}$/', $code)) return ['ok' => false, 'error' => 'invalid_code'];
        if (!$m['verify_hash'] || (int)$m['verify_expires'] < time()) return ['ok' => false, 'error' => 'expired'];
        if (!hash_equals((string)$m['verify_hash'], hash('sha256', $code))) return ['ok' => false, 'error' => 'invalid_code'];
        upd('members', ['verified' => 1, 'status' => 'active', 'verify_hash' => null, 'verify_expires' => null, 'updated' => time()], 'id=?', [$memberId]);
        member_current(true);
        return ['ok' => true];
    } catch (Throwable $e) { error_log('[members] verify: ' . $e->getMessage()); return ['ok' => false, 'error' => 'db']; }
}
/** Issues a fresh code (shown on screen — there is no mail server). */
function member_resend_code(int $memberId): array {
    members_ensure_schema();
    try {
        $m = row('SELECT id, verified FROM members WHERE id=?', [$memberId]);
        if (!$m) return ['ok' => false, 'error' => 'invalid_code'];
        if ((int)$m['verified'] === 1) return ['ok' => true, 'already' => true];
        if (!member_rate('member_resend:' . $memberId, 5, 1800)) return ['ok' => false, 'error' => 'too_many'];
        return ['ok' => true, 'code' => member_code_set($memberId)];
    } catch (Throwable $e) { error_log('[members] resend: ' . $e->getMessage()); return ['ok' => false, 'error' => 'db']; }
}

/* ------------------------------------------------------------------ login + sessions */

function member_cookie_path(): string { return (base() ?: '') . '/'; }
function member_cookie_set(string $token, int $expires): void {
    if (!headers_sent()) setcookie(MEMBER_COOKIE, $token, ['expires' => $expires, 'path' => member_cookie_path(), 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
    $_COOKIE[MEMBER_COOKIE] = $token;       // so member_current() sees it in the same request
}
/** Starts a signed-in session for the member and returns the plain token (only its hash is stored). */
function member_session_create(int $memberId): string {
    $tok = 'ms_' . bin2hex(random_bytes(24));
    $now = time();
    ins('member_sessions', ['member_id' => $memberId, 'token_hash' => hash('sha256', $tok), 'ip_hash' => hmac(client_ip()), 'created' => $now, 'last_seen' => $now,
        'expires' => $now + 86400 * MEMBER_SESSION_DAYS, 'revoked' => 0]);
    if (random_int(1, 50) === 1) q('DELETE FROM member_sessions WHERE expires<?', [$now]);
    member_cookie_set($tok, $now + 86400 * MEMBER_SESSION_DAYS);
    member_current(true);
    return $tok;
}
/** Returns ['ok'=>true,'member_id'=>..,'verified'=>bool] or ['ok'=>false,'error'=>code]. Unverified accounts get a session too (they still need the code). */
function member_login(string $email, string $pass): array {
    members_ensure_schema();
    if (!member_rate('member_login:' . hmac(client_ip()), 12, 900)) return ['ok' => false, 'error' => 'too_many'];
    $email = member_email_clean($email);
    try {
        $m = $email !== '' ? row('SELECT * FROM members WHERE email=?', [$email]) : null;
        if (!$m) { password_verify($pass, '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi'); return ['ok' => false, 'error' => 'invalid_credentials']; }   // same work for unknown e-mails
        if (!password_verify($pass, (string)$m['pass_hash'])) return ['ok' => false, 'error' => 'invalid_credentials'];
        if ((string)$m['status'] === 'disabled') return ['ok' => false, 'error' => 'disabled'];
        $verified = (int)$m['verified'] === 1;
        member_session_create((int)$m['id']);
        upd('members', ['last_login' => time()], 'id=?', [(int)$m['id']]);
        return ['ok' => true, 'member_id' => (int)$m['id'], 'verified' => $verified];
    } catch (Throwable $e) { error_log('[members] login: ' . $e->getMessage()); return ['ok' => false, 'error' => 'db']; }
}
/** The signed-in member row (without pass_hash / verify_hash) or null. */
function member_current(bool $reload = false): ?array {
    static $m = false;
    if ($m !== false && !$reload) return $m;
    $m = null;
    $tok = (string)($_COOKIE[MEMBER_COOKIE] ?? '');
    if ($tok !== '' && preg_match('/^ms_[a-f0-9]{48}$/', $tok)) {
        members_ensure_schema();
        try {
            $r = row('SELECT m.*, s.id AS session_id, s.last_seen AS session_seen FROM member_sessions s JOIN members m ON m.id = s.member_id
                      WHERE s.token_hash=? AND s.revoked=0 AND s.expires>?', [hash('sha256', $tok), time()]);
            if ($r && (string)$r['status'] !== 'disabled') {
                if (time() - (int)$r['session_seen'] > 120) upd('member_sessions', ['last_seen' => time()], 'id=?', [(int)$r['session_id']]);
                unset($r['pass_hash'], $r['verify_hash']);
                $m = $r;
            }
        } catch (Throwable $e) { error_log('[members] session: ' . $e->getMessage()); }
    }
    return $m;
}
/** True only for a verified, active account — this is what "members-only" content checks. */
function member_signed_in(): bool {
    $m = member_current();
    return $m !== null && (int)($m['verified'] ?? 0) === 1 && (string)$m['status'] === 'active';
}
function member_logout(): void {
    $tok = (string)($_COOKIE[MEMBER_COOKIE] ?? '');
    if ($tok !== '' && preg_match('/^ms_[a-f0-9]{48}$/', $tok)) {
        try { members_ensure_schema(); upd('member_sessions', ['revoked' => 1], 'token_hash=?', [hash('sha256', $tok)]); } catch (Throwable $e) {}
    }
    if (!headers_sent()) setcookie(MEMBER_COOKIE, '', ['expires' => time() - 3600, 'path' => member_cookie_path(), 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
    unset($_COOKIE[MEMBER_COOKIE]);
    member_current(true);
}
function member_logout_all(int $memberId): void { try { members_ensure_schema(); upd('member_sessions', ['revoked' => 1], 'member_id=?', [$memberId]); } catch (Throwable $e) {} }

/* ------------------------------------------------------------------ links (same-site return paths only) */

/** Only a path on this site may be used as a return target (no //evil.example, no backslashes, no CR/LF). */
function member_safe_next(string $next, string $fallback = ''): string {
    $next = trim($next);
    if ($next === '' || $next[0] !== '/' || str_starts_with($next, '//') || preg_match('/[\\\\\r\n]/', $next)) return $fallback;
    return $next;
}
function member_login_url(string $next = ''): string { $u = url(DEFAULT_LANG . '/login'); $n = member_safe_next($next); return $n !== '' ? $u . '?next=' . rawurlencode($n) : $u; }
function member_register_url(string $next = ''): string { $u = url(DEFAULT_LANG . '/register'); $n = member_safe_next($next); return $n !== '' ? $u . '?next=' . rawurlencode($n) : $u; }
function member_verify_url(): string { return url(DEFAULT_LANG . '/verify'); }
function member_account_url(): string { return url(DEFAULT_LANG . '/account'); }

/* ------------------------------------------------------------------ profile + sync data */

function member_update_profile(int $memberId, string $name): bool {
    try { upd('members', ['display_name' => mb_substr(trim($name), 0, 150), 'updated' => time()], 'id=?', [$memberId]); member_current(true); return true; }
    catch (Throwable $e) { error_log('[members] profile: ' . $e->getMessage()); return false; }
}
function member_change_password(int $memberId, string $current, string $new): array {
    if (!member_pass_ok($new)) return ['ok' => false, 'error' => 'weak_password'];
    try {
        $m = row('SELECT pass_hash FROM members WHERE id=?', [$memberId]);
        if (!$m || !password_verify($current, (string)$m['pass_hash'])) return ['ok' => false, 'error' => 'invalid_credentials'];
        upd('members', ['pass_hash' => password_hash($new, PASSWORD_DEFAULT), 'updated' => time()], 'id=?', [$memberId]);
        member_logout_all($memberId); member_session_create($memberId);       // other devices are signed out, this one stays
        return ['ok' => true];
    } catch (Throwable $e) { error_log('[members] password: ' . $e->getMessage()); return ['ok' => false, 'error' => 'db']; }
}
/** Everything the account keeps in sync across devices: ['sites' => ['<slug>' => ['<key>' => value]]]. */
function member_sync_all(int $memberId): array {
    try { $j = json_decode((string)(val('SELECT sync_data FROM members WHERE id=?', [$memberId]) ?? '{}'), true); return is_array($j) ? $j : []; }
    catch (Throwable $e) { return []; }
}
/** $mutator receives the whole array by reference and edits it; nothing is written when it throws or the result is too big. */
function member_sync_write(int $memberId, callable $mutator): bool {
    try {
        $all = member_sync_all($memberId);
        $mutator($all);
        $json = json_encode($all, JSON_UNESCAPED_UNICODE);
        if ($json === false || strlen($json) > 200000) return false;
        upd('members', ['sync_data' => $json, 'updated' => time()], 'id=?', [$memberId]);
        member_current(true);
        return true;
    } catch (Throwable $e) { error_log('[members] sync: ' . $e->getMessage()); return false; }
}

/* ------------------------------------------------------------------ control-panel helpers */

/** Owner/manager creates a verified account by hand (no code needed). */
function member_admin_create(string $email, string $pass, string $name): array {
    members_ensure_schema();
    $email = member_email_clean($email); $name = mb_substr(trim($name), 0, 150);
    if (!member_email_ok($email)) return ['ok' => false, 'error' => 'invalid_email'];
    if (!member_pass_ok($pass)) return ['ok' => false, 'error' => 'weak_password'];
    try {
        if (row('SELECT id FROM members WHERE email=?', [$email])) return ['ok' => false, 'error' => 'email_exists'];
        $now = time();
        $id = ins('members', ['email' => $email, 'pass_hash' => password_hash($pass, PASSWORD_DEFAULT), 'display_name' => $name !== '' ? $name : explode('@', $email)[0],
            'status' => 'active', 'verified' => 1, 'sync_data' => '{}', 'created' => $now, 'updated' => $now]);
        return ['ok' => true, 'member_id' => $id];
    } catch (Throwable $e) { error_log('[members] admin create: ' . $e->getMessage()); return ['ok' => false, 'error' => 'db']; }
}
function member_admin_save(int $memberId, string $email, string $name, string $status, int $verified): array {
    members_ensure_schema();
    $email = member_email_clean($email); $name = mb_substr(trim($name), 0, 150);
    if (!member_email_ok($email)) return ['ok' => false, 'error' => 'invalid_email'];
    if (!in_array($status, ['pending', 'active', 'disabled'], true)) $status = 'active';
    try {
        if (row('SELECT id FROM members WHERE email=? AND id<>?', [$email, $memberId])) return ['ok' => false, 'error' => 'email_exists'];
        if ($verified === 1 && $status === 'pending') $status = 'active';
        if ($verified === 0 && $status === 'active') $status = 'pending';
        upd('members', ['email' => $email, 'display_name' => $name, 'status' => $status, 'verified' => $verified ? 1 : 0,
            'verify_hash' => null, 'verify_expires' => null, 'updated' => time()], 'id=?', [$memberId]);
        if ($status === 'disabled') member_logout_all($memberId);
        member_current(true);
        return ['ok' => true];
    } catch (Throwable $e) { error_log('[members] admin save: ' . $e->getMessage()); return ['ok' => false, 'error' => 'db']; }
}
function member_admin_password(int $memberId, string $new): array {
    members_ensure_schema();
    if (!member_pass_ok($new)) return ['ok' => false, 'error' => 'weak_password'];
    try { upd('members', ['pass_hash' => password_hash($new, PASSWORD_DEFAULT), 'updated' => time()], 'id=?', [$memberId]); member_logout_all($memberId); return ['ok' => true]; }
    catch (Throwable $e) { error_log('[members] admin password: ' . $e->getMessage()); return ['ok' => false, 'error' => 'db']; }
}
function member_admin_delete(int $memberId): void {
    members_ensure_schema();
    q('DELETE FROM member_sessions WHERE member_id=?', [$memberId]);
    q('DELETE FROM members WHERE id=?', [$memberId]);
    member_current(true);
}
