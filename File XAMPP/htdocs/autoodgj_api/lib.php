<?php
// Fungsi bersama: respons JSON, query, token login, password, verifikasi Google.

function respond($data, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

/** Respons galat. Bentuknya selalu {"message": "...", "code": "..."} (code opsional). */
function fail(string $message, int $status, ?string $code = null): void
{
    $data = ['message' => $message];
    if ($code !== null) {
        $data['code'] = $code;
    }
    respond($data, $status);
}

/** Semua query memakai prepared statement; nilai TIDAK PERNAH disambung ke teks SQL. */
function run(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

// ---------------------------------------------------------------- password --

const DUMMY_HASH = '$2y$10$jM28iWcLexsUpkP1mLPB6.nMKSXYB2WkLgym9HlmbV/JRfJkAkFIW';

function hashPassword(string $plain): string
{
    return password_hash($plain, PASSWORD_DEFAULT);
}

/** Cocok dengan hash baru, hash PBKDF2 dari versi aplikasi sebelumnya, atau teks biasa (data lama). */
function passwordMatches(string $plain, string $stored): bool
{
    if ($stored === '') {
        return false;
    }
    if (str_starts_with($stored, 'pbkdf2_sha256$')) {
        $p = explode('$', $stored);
        $salt = count($p) === 4 ? base64_decode($p[2], true) : false;
        if ($salt === false || (int) $p[1] < 1) {
            return false;
        }
        $calc = hash_pbkdf2('sha256', $plain, $salt, (int) $p[1], 32, true);
        return hash_equals($calc, (string) base64_decode($p[3], true));
    }
    if (password_get_info($stored)['algo'] !== null) {
        return password_verify($plain, $stored);
    }
    return hash_equals($stored, $plain);
}

// ------------------------------------------------------------------- token --

function bearerToken(): ?string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($header === '' && function_exists('getallheaders')) {
        foreach (getallheaders() as $name => $value) {
            if (strcasecmp($name, 'Authorization') === 0) {
                $header = $value;
            }
        }
    }
    return preg_match('/^Bearer ([0-9a-f]{64})$/', $header, $m) ? $m[1] : null;
}

/** Pengguna pemilik token pada request ini, atau null. Hasilnya berisi kolom password (jangan dikirim keluar). */
function currentUser(): ?array
{
    static $cache = false;
    if ($cache !== false) {
        return $cache;
    }
    $cache = null;
    $token = bearerToken();
    if ($token !== null) {
        $row = run(
            'SELECT u.* FROM api_tokens t JOIN users u ON u.id = t.user_id
             WHERE t.token_hash = ? AND t.expires_at > NOW()',
            [hash('sha256', $token)]
        )->fetch();
        $cache = $row ?: null;
    }
    return $cache;
}

function requireUser(): array
{
    $user = currentUser();
    if ($user === null) {
        fail('Sesi tidak valid atau sudah berakhir. Silakan login kembali.', 401);
    }
    return $user;
}

function isAdmin(?array $user): bool
{
    return $user !== null && $user['role'] === 'admin';
}

/** Membuat token baru. Yang disimpan di database hanya hash-nya. */
function issueToken(int $userId): string
{
    run('DELETE FROM api_tokens WHERE expires_at < NOW()');
    $token = bin2hex(random_bytes(32));
    run(
        'INSERT INTO api_tokens (user_id, token_hash, expires_at)
         VALUES (?, ?, DATE_ADD(NOW(), INTERVAL ' . (int) TOKEN_TTL_DAYS . ' DAY))',
        [$userId, hash('sha256', $token)]
    );
    return $token;
}

// ---------------------------------------------- pembatasan login berulang --

function clientIp(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? '0'), 0, 45);
}

function tooManyFailures(string $email): bool
{
    $count = run(
        'SELECT COUNT(*) FROM login_attempts
         WHERE email = ? AND ip = ? AND created_at > DATE_SUB(NOW(), INTERVAL ' . (int) LOGIN_WINDOW_MIN . ' MINUTE)',
        [$email, clientIp()]
    )->fetchColumn();
    return (int) $count >= LOGIN_MAX_FAILS;
}

function recordFailure(string $email): void
{
    run('DELETE FROM login_attempts WHERE created_at < DATE_SUB(NOW(), INTERVAL 1 DAY)');
    run('INSERT INTO login_attempts (email, ip) VALUES (?, ?)', [$email, clientIp()]);
}

function clearFailures(string $email): void
{
    run('DELETE FROM login_attempts WHERE email = ? AND ip = ?', [$email, clientIp()]);
}

// ------------------------------------------------------------------ Google --

function httpGetJson(string $url): ?array
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 8, CURLOPT_CONNECTTIMEOUT => 5]);
        $raw = curl_exec($ch);
        curl_close($ch);
    } else {
        $raw = @file_get_contents($url, false, stream_context_create(['http' => ['timeout' => 8, 'ignore_errors' => true]]));
    }
    if ($raw === false || $raw === null || $raw === '') {
        return null;
    }
    $data = json_decode((string) $raw, true);
    return is_array($data) ? $data : [];
}

/**
 * Memeriksa access token Google ke Google sendiri, memastikan token itu dibuat untuk
 * aplikasi ini (client ID ada di GOOGLE_CLIENT_IDS), lalu mengembalikan email yang terverifikasi.
 */
function verifyGoogleAccessToken(string $accessToken): string
{
    if (GOOGLE_CLIENT_IDS === []) {
        fail('GOOGLE_CLIENT_IDS di config.php belum diisi, login Google belum bisa dipakai.', 500);
    }
    $info = httpGetJson(GOOGLE_TOKENINFO_URL . '?access_token=' . rawurlencode($accessToken));
    if ($info === null) {
        fail('Server tidak dapat menghubungi Google. Periksa koneksi internet server (dan curl.cainfo di php.ini).', 502);
    }
    $audience = (string) ($info['aud'] ?? '');
    $authorizedParty = (string) ($info['azp'] ?? '');
    $audienceOk = in_array($audience, GOOGLE_CLIENT_IDS, true) || in_array($authorizedParty, GOOGLE_CLIENT_IDS, true);
    $email = strtolower(trim((string) ($info['email'] ?? '')));
    $verified = ($info['email_verified'] ?? '') === 'true' || ($info['email_verified'] ?? false) === true;
    if (!$audienceOk || !$verified || $email === '' || (int) ($info['expires_in'] ?? 0) <= 0) {
        fail('Token Google tidak valid.', 401);
    }
    return $email;
}
