<?php
// ---------------------------------------------------------------------------
// Pengaturan API AutoODGJ. Nilai di bawah adalah bawaan XAMPP.
// ---------------------------------------------------------------------------

// Akun dengan email ini selalu berperan admin (sama dengan aturan di aplikasi).
const ADMIN_EMAIL = 'aviandanadhif25@gmail.com';

// Lama token login berlaku (hari). Setelah itu pengguna harus login lagi.
const TOKEN_TTL_DAYS = 30;

// Batas login gagal per email + alamat IP dalam rentang waktu (menit).
const LOGIN_MAX_FAILS = 5;
const LOGIN_WINDOW_MIN = 10;

// Client ID Google yang boleh dipakai login. Isi dengan GOOGLE_CLIENT_ID dan
// ANDROID_CLIENT_ID dari file .env aplikasi. Jika kosong, login Google ditolak.
defined('GOOGLE_CLIENT_IDS') || define('GOOGLE_CLIENT_IDS', [
    '1094727646887-sje30658autetnijrts2d086h7dla9cg.apps.googleusercontent.com',
    '1094727646887-76vosn3rtvtogep4gkhocpcqiv7lcnu3.apps.googleusercontent.com'
]);
defined('GOOGLE_TOKENINFO_URL') || define('GOOGLE_TOKENINFO_URL', 'https://oauth2.googleapis.com/tokeninfo');

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $pdo = new PDO(
            'mysql:host=127.0.0.1;port=3306;dbname=autoodgj_db;charset=utf8mb4',
            'root',
            '',
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    }
    return $pdo;
}
