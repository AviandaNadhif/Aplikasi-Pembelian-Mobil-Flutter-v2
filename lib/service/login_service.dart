import '../helpers/api_client.dart';
import '../helpers/user_info.dart';

/// Dilempar saat email dipakai login tetapi akun itu dibuat lewat Google dan belum punya password.
class GoogleNoPasswordException implements Exception {
  final String message;
  const GoogleNoPasswordException(this.message);
  @override
  String toString() => message;
}

/// Layanan otentikasi: login email + password, simpan sesi, dan logout.
/// Pemeriksaan password dilakukan di server; aplikasi tidak pernah menerima password/hash.
class LoginService {
  /// Login ke server. `true` jika berhasil, `false` jika email atau password salah.
  /// Melempar [GoogleNoPasswordException] untuk akun Google yang belum punya password.
  Future<bool> login(String email, String password) async {
    try {
      final response = await ApiClient().post('login', {
        'email': email.trim(),
        'password': password,
      });
      await saveSession(response.data);
      return true;
    } on ApiException catch (e) {
      if (e.code == 'google_no_password') throw GoogleNoPasswordException(e.message);
      if (e.statusCode == 401) return false;
      rethrow;
    }
  }

  /// Menyimpan jawaban login server ({token, user}) ke penyimpanan lokal.
  static Future<void> saveSession(dynamic data) async {
    final user = Map<String, dynamic>.from(data['user'] as Map);
    final info = UserInfo();
    await info.setToken(data['token'].toString());
    await info.setUserID(user['id'].toString());
    await info.setUsername(user['name']?.toString() ?? '');
    await info.setEmail(user['email']?.toString() ?? '');
    await info.setRole(user['role']?.toString() ?? 'user');
  }

  /// Logout: token dicabut di server (jika bisa dihubungi), lalu sesi lokal dihapus.
  Future<void> logout() async {
    try {
      if ((await UserInfo().getToken())?.isNotEmpty ?? false) {
        await ApiClient().post('logout', null);
      }
    } catch (_) {
      // Server tidak terjangkau: tetap keluar di perangkat ini.
    }
    await UserInfo().logout();
  }
}
