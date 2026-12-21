# mobile_programming

## Khusus Buat HERJAN

Pake API sendiri

untuk web, di cmd (jalankan: port = 5000 (agar API terbaca))

cd c:/(file_project)
flutter run -d chrome --web-port=5000

# AutoODGJ dengan MySQL XAMPP

## Isi paket
-  program Flutter
- `database/autoodgj_db_baru.sql` : database 
- `htdocs/autoodgj_api/` : API PHP penghubung aplikasi ke MySQL (`index.php`, `lib.php`, `config.php`, `.htaccess`)

## Pasang (sekali saja)
1. XAMPP Control Panel: klik **Config** di baris MySQL > `my.ini`. Di bagian `[mysqld]` ubah `max_allowed_packet=1M` menjadi `16M`. Tanpa ini, foto besar gagal disimpan.
2. Start **Apache** dan **MySQL** (kalau MySQL sudah menyala, Stop lalu Start lagi).
3. Buka http://localhost/phpmyadmin, lalu pilih **salah satu** file SQL:

| Keadaan | File | Catatan |
|---|---|---|
| Masukkan database | `autoodgj_db_baru.sql` | Tab **Import** > pilih file > Go. File ini **menghapus** database `autoodgj_db` lalu membuatnya baru. |


   - Upgrade: `id` diurutkan ulang menjadi 1, 2, 3, ... (relasi tetap tersambung), `googlelogin` menjadi boolean, dan tabel `api_tokens` serta `login_attempts` ditambahkan. Jika dijalankan dua kali, perintah pertama gagal dan database tidak berubah.
   - Setelah upgrade, aplikasi otomatis meminta login ulang.
4. Salin folder `autoodgj_api` ke `C:\xampp\htdocs\` (timpa yang lama, termasuk `.htaccess`).
5. Buka `C:\xampp\htdocs\autoodgj_api\config.php`. `GOOGLE_CLIENT_IDS` sudah berisi `GOOGLE_CLIENT_ID` dan `ANDROID_CLIENT_ID` dari `.env`. Jika Anda mengganti client ID di `.env`, ganti juga di sini.
6. Cek di browser:
   - http://localhost/autoodgj_api/brandlist harus menampilkan daftar merk.
   - http://localhost/autoodgj_api/users harus menjawab `Sesi tidak valid...` (401). Itu tandanya data user terlindungi.

## Isi data lewat phpMyAdmin
Data bisa dimasukkan langsung di phpMyAdmin: pilih database `autoodgj_db` > klik tabel > tab **Insert** > isi kolom > **Go**. Bisa juga lewat tab **SQL**, contohnya:

```sql
INSERT INTO users (name, email, phone, password, role)
VALUES ('Avianda Nadhif', 'aviandanadhif25@gmail.com', '081234567890', 'ganti-password-ini', 'admin');

INSERT INTO cars (name, brand_id, type_id, price, stock, description, image)
VALUES ('Civic Turbo',
  (SELECT id FROM brandlist WHERE brand_name = 'Honda'),
  (SELECT id FROM typelist WHERE type_name = 'Sedan'),
  600000000, 3, 'Unit baru', '');
```

- `id` semua tabel terisi otomatis (auto increment), jadi tidak perlu diisi.
- Password boleh ditulis teks biasa saat insert. Aplikasi mengubahnya menjadi hash saat akun itu login pertama kali.
- Merk dan jenis harus sudah ada sebelum mobil ditambahkan.
- `googlelogin` diisi 0 (false) atau 1 (true).
- Tabel `carts` dan `transactions` diisi oleh aplikasi.

## Akun admin
Akun dengan email `aviandanadhif25@gmail.com` otomatis menjadi admin karena ditulis langsung (hardcode) di kode program, apa pun isi kolom `role`.

## Password
- Password disimpan sebagai hash (bcrypt) oleh server. Hash tidak pernah dikirim ke aplikasi, jadi tidak terlihat oleh user maupun admin; hanya terbaca di phpMyAdmin sebagai teks acak.
- Admin atau pengguna bisa menggantinya lewat kolom **Password Baru** (kosongkan jika tidak diubah). Saat password diganti, login di perangkat lain otomatis keluar.
- Password lama yang masih teks biasa (misalnya hasil INSERT di phpMyAdmin) tetap bisa dipakai login, lalu otomatis di-hash saat pertama kali login berhasil.
- Akun yang dibuat lewat Google belum punya password. Jika dipakai login dengan email, muncul dialog yang mengarahkan untuk masuk dengan Google. Password bisa dibuat setelah itu di menu **Akun Saya**.

## Keamanan API
- **Login di server:** aplikasi login ke `POST /login` (email + password) atau `POST /login/google`. Server memeriksa password/token Google lalu memberi token acak. Token dikirim di setiap request, berlaku 30 hari, dan dicabut saat logout. Di database hanya hash token yang disimpan.
- **Hak akses:** tamu hanya boleh melihat katalog mobil, merk, dan jenis. User hanya boleh membaca dan mengubah akun, keranjang, dan transaksinya sendiri. Admin boleh mengelola mobil, merk, jenis, dan semua user. Pembeli tidak bisa mengubah `role`, email, atau harga mobil.
- **Tanpa hash di jawaban API:** kolom `password` tidak pernah ikut keluar, termasuk untuk admin.
- **Anti SQL injection:** semua nilai dikirim ke MySQL sebagai parameter (prepared statement), nama tabel dan kolom hanya dari daftar tetap di kode, id harus angka, dan isi berbentuk array/objek ditolak. Pesan galat database tidak ditampilkan ke pengguna.
- **Batas login gagal:** 5 kali salah dalam 10 menit untuk email dan IP yang sama, lalu diblokir sementara.
- **Login Google:** server memeriksa access token langsung ke Google dan memastikan token dibuat untuk client ID aplikasi ini. Server butuh internet. Jika muncul "Server tidak dapat menghubungi Google", periksa koneksi internet komputer atau isi `curl.cainfo` di `php.ini` dengan lokasi file `cacert.pem`.

## Jalankan aplikasi
File `.env` berisi `API_URL`, `GOOGLE_CLIENT_ID`, dan `ANDROID_CLIENT_ID`. Di folder `Mobile_Programming_II_v4` jalankan `flutter pub get`, lalu:

| Target | `API_URL` di `.env` | Perintah |
|---|---|---|
| Chrome | kosong | `flutter run -d chrome --web-port=5000` |
| Emulator Android | kosong | `flutter run` |
| HP asli | `http://IP-KOMPUTER/autoodgj_api/` | `flutter run` |

Untuk HP asli:
- HP dan komputer harus di WiFi yang sama.
- IP komputer dilihat dengan `ipconfig` (baris IPv4 Address).
- Izinkan Apache di Windows Firewall (jaringan Private).
- Tes dulu di browser HP: `http://IP-KOMPUTER/autoodgj_api/brandlist`.
- Setelah mengubah `.env`, hentikan aplikasi dan jalankan ulang (hot reload tidak cukup).

## Jika bermasalah
- Muncul "Koneksi Terputus": Apache belum menyala, atau `API_URL` salah.
- Muncul "Terjadi kesalahan pada server": MySQL belum menyala, atau SQL belum di-import. Detailnya ada di `C:\xampp\apache\logs\error.log`.
- Muncul "Sesi tidak valid" terus-menerus setelah login: header `Authorization` tidak sampai ke PHP. Pastikan file `.htaccess` ikut tersalin dan `AllowOverride All` aktif untuk `htdocs` (bawaan XAMPP sudah aktif).
- Muncul "Sesi berakhir, silakan login kembali": token habis (30 hari), akun login di tempat lain mengganti password, atau akun dihapus admin.

## Catatan dan batasan
- API memakai HTTP biasa. Di WiFi bersama, password yang diketik saat login bisa terbaca orang lain yang menyadap jaringan. Untuk dipasang di hosting, wajib pakai HTTPS.
- Saldo, pengeluaran, dan stok mobil masih dihitung di aplikasi (top-up bersifat simulasi), sehingga pembeli yang memakai alat khusus masih bisa mengisi saldonya sendiri lewat API. Untuk sistem sungguhan, perhitungan itu harus dipindah ke server.
- Katalog mobil sengaja terbuka untuk tamu.
