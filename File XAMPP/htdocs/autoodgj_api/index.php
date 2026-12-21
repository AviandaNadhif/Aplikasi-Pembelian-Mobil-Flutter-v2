<?php
/**
 * REST API AutoODGJ.
 *
 * Tanpa login:
 *   POST /register                       daftar akun baru
 *   POST /login          {email, password}      -> {token, user}
 *   POST /login/google   {accessToken, name, photoUrl} -> {token, user}
 *   GET  /cars, /brandlist, /typelist    katalog (boleh dilihat tamu)
 * Dengan login (header "Authorization: Bearer <token>"):
 *   POST /logout
 *   GET/POST/PUT/DELETE /users, /cars, /carts, /transactions, /brandlist, /typelist
 *   dengan aturan hak akses di bagian "authorize" di bawah.
 * Kolom password tidak pernah dikirim keluar.
 */
ini_set('display_errors', '0');
require __DIR__ . '/config.php';
require __DIR__ . '/lib.php';

// Diperlukan agar Flutter Web (port 5000) boleh mengakses API ini.
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept, Authorization');
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

/** Daftar kolom yang dikenal tiap tabel. Nama kolom di SQL hanya boleh berasal dari sini. */
const COLUMNS = [
    'users' => ['id', 'name', 'email', 'phone', 'password', 'balance', 'spent', 'profileImage', 'role', 'googlelogin'],
    'cars' => ['id', 'name', 'brand_id', 'type_id', 'price', 'stock', 'description', 'image'],
    'carts' => ['id', 'userId', 'carId', 'name', 'brand', 'price', 'qty', 'totalPrice', 'image'],
    'transactions' => ['id', 'userId', 'resi', 'buyerName', 'buyerEmail', 'totalItem', 'totalPrice', 'date', 'itemsDetails'],
];

/** Kolom angka: harus bilangan bulat >= 0. */
const NUMBER_COLUMNS = ['balance', 'spent', 'price', 'stock', 'qty', 'totalPrice', 'totalItem', 'brand_id', 'type_id'];

const OPTION_TABLES = [
    'brandlist' => 'brand_name',
    'typelist' => 'type_name',
];

// ------------------------------------------------------------------- baca --

/** Kolom users yang boleh keluar. password sengaja tidak ada. */
const USER_SELECT = 'x.id, x.name, x.email, x.phone, x.balance, x.spent, x.profileImage, x.role, x.googlelogin';

/**
 * SELECT per resource. Bentuk hasilnya sama dengan JSON yang dipakai aplikasi.
 * $owner: jika diisi, hanya baris milik user itu yang keluar (carts dan transactions).
 */
function selectRows(string $resource, ?string $id = null, ?int $owner = null): array
{
    switch ($resource) {
        case 'cars':
            $sql = 'SELECT x.id, x.name, x.price, b.brand_name AS brand, t.type_name AS type,
                           x.image, x.description, x.stock
                    FROM cars x
                    JOIN brandlist b ON b.id = x.brand_id
                    JOIN typelist t ON t.id = x.type_id';
            $order = 'x.id';
            break;
        case 'transactions':
            $sql = "SELECT x.id, x.userId, x.resi, x.buyerName, x.buyerEmail, x.totalItem, x.totalPrice,
                           DATE_FORMAT(x.date, '%Y-%m-%d %H:%i') AS date, x.itemsDetails
                    FROM transactions x";
            $order = 'x.date, x.id';
            break;
        case 'users':
            $sql = 'SELECT ' . USER_SELECT . ' FROM users x';
            $order = 'x.id';
            break;
        default: // carts
            $sql = 'SELECT x.* FROM carts x';
            $order = 'x.id';
    }

    $where = [];
    $params = [];
    if ($id !== null) {
        $where[] = 'x.id = ?';
        $params[] = $id;
    }
    if ($owner !== null) {
        $where[] = 'x.userId = ?';
        $params[] = $owner;
    }
    $rows = run($sql . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . " ORDER BY $order", $params)->fetchAll();

    if ($resource === 'users') {
        foreach ($rows as &$row) {
            $row['googlelogin'] = (bool) $row['googlelogin'];
        }
        unset($row);
    }
    return $rows;
}

function findOne(string $resource, string $id, ?int $owner = null): array
{
    $rows = selectRows($resource, $id, $owner);
    if (!$rows) {
        fail('Data tidak ditemukan', 404);
    }
    return $rows[0];
}

/** Baris milik pengguna saja untuk non-admin; admin boleh semua. */
function ownerScope(string $resource, array $me): ?int
{
    return in_array($resource, ['carts', 'transactions'], true) && !isAdmin($me) ? (int) $me['id'] : null;
}

// ----------------------------------------------------------------- tulis --

/** Mengambil id merk/jenis berdasarkan nama. Dibuat otomatis jika belum ada. */
function optionId(string $table, string $name): int
{
    $column = OPTION_TABLES[$table];
    $name = trim($name);
    if ($name === '') {
        fail('Merk dan jenis mobil wajib diisi', 400);
    }
    $id = run("SELECT id FROM $table WHERE $column = ?", [$name])->fetchColumn();
    if ($id !== false) {
        return (int) $id;
    }
    run("INSERT INTO $table ($column) VALUES (?)", [$name]);
    return (int) db()->lastInsertId();
}

/** Isi body sebagai teks; array/objek dianggap kosong supaya tidak menimbulkan galat. */
function bodyString(array $body, string $key): string
{
    $v = $body[$key] ?? '';
    return is_string($v) ? $v : (is_int($v) ? (string) $v : '');
}

function validEmail(string $email): bool
{
    return strlen($email) <= 150 && filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/** Peran akhir sebuah akun: email admin bawaan selalu admin. */
function roleFor(string $email, string $wanted = 'user'): string
{
    return strtolower(trim($email)) === ADMIN_EMAIL ? 'admin' : $wanted;
}

/** Menyaring kiriman aplikasi menjadi kolom tabel sesuai hak akses $me. $current = baris lama (PUT) atau null (POST). */
function toColumns(string $resource, array $body, array $me, ?array $current): array
{
    foreach ($body as $value) {
        if (is_array($value) || is_object($value)) {
            fail('Format data tidak valid', 400);
        }
    }
    $admin = isAdmin($me);

    if ($resource === 'cars') {
        if (!$admin) {
            // Pembeli hanya boleh mengurangi stok saat checkout.
            $body = array_intersect_key($body, ['stock' => 1]);
        } else {
            if (isset($body['brand'])) {
                $body['brand_id'] = optionId('brandlist', (string) $body['brand']);
            }
            if (isset($body['type'])) {
                $body['type_id'] = optionId('typelist', (string) $body['type']);
            }
        }
    }

    $data = [];
    foreach (COLUMNS[$resource] as $column) {
        if ($column !== 'id' && array_key_exists($column, $body) && $body[$column] !== null) {
            $data[$column] = $body[$column];
        }
    }

    foreach (NUMBER_COLUMNS as $column) {
        if (array_key_exists($column, $data)) {
            $v = $data[$column];
            if (!(is_int($v) && $v >= 0) && !(is_string($v) && ctype_digit($v))) {
                fail("Kolom $column harus berupa angka bulat (0 atau lebih)", 400);
            }
            $data[$column] = (int) $v;
        }
    }

    switch ($resource) {
        case 'users':
            // googlelogin hanya diatur server saat login Google.
            unset($data['googlelogin']);
            if (!$admin) {
                $data = array_intersect_key($data, array_flip(['name', 'phone', 'password', 'balance', 'spent', 'profileImage']));
            }
            if (array_key_exists('password', $data)) {
                $password = (string) $data['password'];
                if ($password === '') {
                    unset($data['password']); // kosong = tidak diubah
                } elseif (strlen($password) < 5) {
                    fail('Password minimal 5 karakter', 400);
                } else {
                    $data['password'] = hashPassword($password);
                }
            }
            if (isset($data['email'])) {
                $data['email'] = trim((string) $data['email']);
                if (!validEmail($data['email'])) {
                    fail('Format email tidak valid', 400);
                }
            }
            if (isset($data['role']) && !in_array($data['role'], ['user', 'admin'], true)) {
                unset($data['role']);
            }
            if ($current === null) {
                if (trim((string) ($data['name'] ?? '')) === '' || !isset($data['email'])) {
                    fail('Nama dan email wajib diisi', 400);
                }
                if (!isset($data['password'])) {
                    fail('Password wajib diisi', 400);
                }
            }
            $email = $data['email'] ?? $current['email'] ?? '';
            $role = roleFor($email, $data['role'] ?? $current['role'] ?? 'user');
            if ($current === null || isset($data['role']) || $role !== $current['role']) {
                $data['role'] = $role;
            }
            break;

        case 'carts':
            // Milik siapa dan mobil mana ditentukan saat dibuat, tidak bisa dipindah.
            unset($data['userId'], $data['carId']);
            if ($current === null) {
                $carId = $body['carId'] ?? '';
                if (!(is_int($carId) && $carId > 0) && !(is_string($carId) && ctype_digit($carId) && (int) $carId > 0)) {
                    fail('carId tidak valid', 400);
                }
                $data['carId'] = (int) $carId;
                $data['userId'] = (int) $me['id']; // keranjang selalu milik pemilik token
            }
            break;

        case 'transactions':
            unset($data['userId']);
            if ($current === null) {
                $data['userId'] = (int) $me['id'];
            }
            break;
    }
    return $data;
}

function handleOptions(string $table, string $method, array $body, ?array $me): void
{
    $column = OPTION_TABLES[$table];
    if ($method === 'GET') {
        respond(run("SELECT id, $column AS name FROM $table ORDER BY id")->fetchAll());
    }
    if (!isAdmin($me)) {
        fail('Hanya admin yang boleh mengubah data ini', 403);
    }
    if ($method === 'POST') {
        $name = trim(bodyString($body, 'name'));
        if ($name === '') {
            fail('Nama wajib diisi', 400);
        }
        respond(['id' => optionId($table, $name), 'name' => $name], 201);
    }
    if ($method === 'DELETE') {
        $name = is_string($_GET['name'] ?? null) ? $_GET['name'] : '';
        run("DELETE FROM $table WHERE $column = ?", [$name]);
        respond(['name' => $name]);
    }
    fail('Metode tidak didukung', 405);
}

// ------------------------------------------------------- login & daftar --

/** Menyiapkan jawaban login: token baru + data user (tanpa password). */
function loginResult(int $userId): void
{
    respond(['token' => issueToken($userId), 'user' => findOne('users', (string) $userId)]);
}

function handleRegister(array $body): void
{
    $name = trim(bodyString($body, 'name'));
    $email = trim(bodyString($body, 'email'));
    $phone = trim(bodyString($body, 'phone'));
    $password = bodyString($body, 'password');
    foreach ($body as $value) {
        if (is_array($value)) {
            fail('Format data tidak valid', 400);
        }
    }
    if ($name === '' || $email === '') {
        fail('Nama dan email wajib diisi', 400);
    }
    if (!validEmail($email)) {
        fail('Format email tidak valid', 400);
    }
    if (strlen($password) < 5) {
        fail('Password minimal 5 karakter', 400);
    }
    if ($phone !== '' && !preg_match('/^[0-9]{10,20}$/', $phone)) {
        fail('Nomor telepon harus 10-20 digit angka', 400);
    }
    if (run('SELECT 1 FROM users WHERE email = ?', [$email])->fetchColumn() !== false) {
        fail('Email sudah terdaftar!', 409);
    }
    run(
        'INSERT INTO users (name, email, phone, password, role, googlelogin) VALUES (?, ?, ?, ?, ?, 0)',
        [$name, $email, $phone, hashPassword($password), roleFor($email)]
    );
    respond(findOne('users', (string) db()->lastInsertId()), 201);
}

function handleLogin(array $body): void
{
    $email = strtolower(trim(bodyString($body, 'email')));
    $password = bodyString($body, 'password');
    if ($email === '' || $password === '') {
        fail('Email dan password wajib diisi', 400);
    }
    if (tooManyFailures($email)) {
        fail('Terlalu banyak percobaan login. Coba lagi dalam beberapa menit.', 429);
    }
    $user = run('SELECT * FROM users WHERE email = ?', [$email])->fetch();

    // Akun Google yang belum punya password tidak bisa dimasuki lewat email.
    if ($user && (int) $user['googlelogin'] === 1 && $user['password'] === '') {
        fail(
            'Akun ini terdaftar menggunakan Google dan belum memiliki password. '
            . 'Silakan masuk dengan tombol Google, lalu buat password di menu Akun Saya.',
            403,
            'google_no_password'
        );
    }

    if ($user === false) {
        password_verify($password, DUMMY_HASH); // waktu proses sama, email tidak bisa ditebak
        $ok = false;
    } else {
        $ok = passwordMatches($password, $user['password']);
    }
    if (!$ok) {
        recordFailure($email);
        fail('Email atau password salah', 401);
    }

    clearFailures($email);
    if (password_needs_rehash($user['password'], PASSWORD_DEFAULT)) {
        run('UPDATE users SET password = ? WHERE id = ?', [hashPassword($password), $user['id']]); // hash data lama
    }
    if (roleFor($user['email'], $user['role']) !== $user['role']) {
        run("UPDATE users SET role = 'admin' WHERE id = ?", [$user['id']]);
    }
    loginResult((int) $user['id']);
}

function handleGoogleLogin(array $body): void
{
    $accessToken = bodyString($body, 'accessToken');
    if ($accessToken === '' || strlen($accessToken) > 2048) {
        fail('Token Google wajib diisi', 400);
    }
    $email = verifyGoogleAccessToken($accessToken);
    $user = run('SELECT * FROM users WHERE email = ?', [$email])->fetch();

    $photo = trim(bodyString($body, 'photoUrl'));
    if (!preg_match('#^https://[^\s]{1,480}$#', $photo)) {
        $photo = '';
    }
    if ($user === false) {
        $name = trim(bodyString($body, 'name'));
        $name = $name === '' ? explode('@', $email)[0] : $name;
        run(
            "INSERT INTO users (name, email, phone, password, profileImage, role, googlelogin) VALUES (?, ?, '', '', ?, ?, 1)",
            [mb_substr($name, 0, 100), $email, $photo, roleFor($email)]
        );
        $userId = (int) db()->lastInsertId();
    } else {
        $userId = (int) $user['id'];
        run(
            "UPDATE users SET googlelogin = 1, role = ?, profileImage = IF(profileImage IS NULL OR profileImage = '', ?, profileImage) WHERE id = ?",
            [roleFor($email, $user['role']), $photo, $userId]
        );
    }
    loginResult($userId);
}

// ----------------------------------------------------------------- utama --

try {
    $path = $_GET['_path'] ?? ($_SERVER['PATH_INFO'] ?? '');
    $segments = array_values(array_filter(explode('/', $path), 'strlen'));
    $resource = $segments[0] ?? '';
    $id = $segments[1] ?? null;
    $method = $_SERVER['REQUEST_METHOD'];

    $body = [];
    if ($method === 'POST' || $method === 'PUT') {
        $raw = trim((string) file_get_contents('php://input'));
        $body = $raw === '' ? [] : json_decode($raw, true); // POST tanpa isi (misal logout) dibolehkan
        if (!is_array($body)) {
            fail('Body harus berupa JSON', 400);
        }
    }

    // --- endpoint tanpa login
    if ($resource === 'register' && $method === 'POST') {
        handleRegister($body);
    }
    if ($resource === 'login' && $method === 'POST') {
        if ($id !== null && $id !== 'google') {
            fail('Endpoint tidak ditemukan', 404);
        }
        $id === 'google' ? handleGoogleLogin($body) : handleLogin($body);
    }

    // --- katalog boleh dilihat tamu (hanya GET)
    $isCatalog = in_array($resource, ['cars', 'brandlist', 'typelist'], true);
    $me = ($isCatalog && $method === 'GET') ? currentUser() : requireUser();

    if ($resource === 'logout' && $method === 'POST') {
        run('DELETE FROM api_tokens WHERE token_hash = ?', [hash('sha256', (string) bearerToken())]);
        respond(['message' => 'Berhasil logout']);
    }

    if (isset(OPTION_TABLES[$resource])) {
        handleOptions($resource, $method, $body, $me);
    }
    if (!isset(COLUMNS[$resource])) {
        fail('Endpoint tidak ditemukan', 404);
    }

    // Tanpa ini MySQL menganggap "1abc" sama dengan id 1.
    if ($id !== null && !ctype_digit($id)) {
        fail('Data tidak ditemukan', 404);
    }

    // --- hak akses
    $admin = isAdmin($me);
    $adminOnly = match ($resource) {
        'users' => $id === null || $method === 'DELETE',
        'cars' => $method === 'POST' || $method === 'DELETE',
        'transactions' => $method === 'PUT' || $method === 'DELETE',
        default => false,
    };
    if ($adminOnly && !$admin) {
        fail('Hanya admin yang boleh melakukan ini', 403);
    }
    if ($resource === 'users' && !$admin && $id !== null && (int) $id !== (int) $me['id']) {
        fail('Anda hanya boleh mengakses akun sendiri', 403);
    }
    $owner = $me === null ? null : ownerScope($resource, $me);

    if ($method === 'GET') {
        respond($id === null ? selectRows($resource, null, $owner) : findOne($resource, $id, $owner));
    }

    if ($method === 'POST' && $id === null) {
        $data = toColumns($resource, $body, $me, null);
        $names = '`' . implode('`, `', array_keys($data)) . '`';
        $marks = implode(', ', array_fill(0, count($data), '?'));
        run("INSERT INTO `$resource` ($names) VALUES ($marks)", array_values($data));
        respond(findOne($resource, (string) db()->lastInsertId()), 201);
    }

    if ($method === 'PUT' && $id !== null) {
        $current = findOne($resource, $id, $owner);
        $data = toColumns($resource, $body, $me, $current);
        if ($resource === 'cars' && !$admin && (!isset($data['stock']) || $data['stock'] > (int) $current['stock'])) {
            fail('Pembeli hanya boleh mengurangi stok', 403);
        }
        if ($data) {
            $set = implode(', ', array_map(fn ($c) => "`$c` = ?", array_keys($data)));
            run("UPDATE `$resource` SET $set WHERE id = ?", [...array_values($data), $id]);
            if ($resource === 'users' && isset($data['password'])) {
                // Password diganti: semua sesi lain milik akun ini ditutup.
                run('DELETE FROM api_tokens WHERE user_id = ? AND token_hash <> ?', [$id, hash('sha256', (string) bearerToken())]);
            }
        }
        respond(findOne($resource, $id));
    }

    if ($method === 'DELETE' && $id !== null) {
        $row = findOne($resource, $id, $owner);
        run("DELETE FROM `$resource` WHERE id = ?", [$id]);
        respond($row);
    }

    fail('Metode tidak didukung', 405);
} catch (PDOException $e) {
    $code = $e->errorInfo[1] ?? 0;
    $known = [
        1062 => ['Data sudah ada (email, resi, atau nama tidak boleh kembar)', 409],
        1451 => ['Data masih dipakai, tidak bisa dihapus', 409],
        1452 => ['Data yang dirujuk tidak ditemukan', 422],
        1406 => ['Data terlalu panjang', 400],
        1264 => ['Format data tidak sesuai', 400],
        1292 => ['Format data tidak sesuai', 400],
        1366 => ['Format data tidak sesuai', 400],
    ];
    if (isset($known[$code])) {
        fail($known[$code][0], $known[$code][1]);
    }
    error_log('AutoODGJ API: ' . $e->getMessage()); // detail hanya di log server
    fail('Terjadi kesalahan pada server', 500);
} catch (Throwable $e) {
    error_log('AutoODGJ API: ' . $e->getMessage());
    fail('Terjadi kesalahan pada server', 500);
}
