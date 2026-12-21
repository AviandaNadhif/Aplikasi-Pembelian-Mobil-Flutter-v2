import 'package:flutter/foundation.dart' show kIsWeb;
import 'package:flutter_dotenv/flutter_dotenv.dart';
import 'package:google_sign_in/google_sign_in.dart';
import '../helpers/api_client.dart';
import 'login_service.dart';

/// Layanan integrasi Google Sign-In & penyesuaian/sinkronisasi akun ke Database REST API.
class GoogleAuthService {
  // Client ID dari file .env
  static final String _webClientId = dotenv.env['GOOGLE_CLIENT_ID'] ?? '';
  static final String _androidClientId = dotenv.env['ANDROID_CLIENT_ID'] ?? '';

  final GoogleSignIn _googleSignIn = GoogleSignIn(
    clientId: kIsWeb
        ? (_webClientId.isNotEmpty ? _webClientId : null)
        : (_androidClientId.isNotEmpty ? _androidClientId : null),
    serverClientId: _webClientId.isNotEmpty ? _webClientId : null,
    scopes: [
      'email',
      'https://www.googleapis.com/auth/userinfo.profile',
    ],
  );

  /// Akun pengguna Google yang sedang login (jika ada).
  GoogleSignInAccount? get currentUser => _googleSignIn.currentUser;

  /// Memeriksa apakah saat ini sudah ada pengguna Google yang login.
  Future<bool> isSignedIn() async {
    return await _googleSignIn.isSignedIn();
  }

  /// Menjalankan dialog login Google Sign-In langsung.
  Future<GoogleSignInAccount?> signIn() async {
    await _googleSignIn.signOut();
    return await _googleSignIn.signIn();
  }

  /// Melakukan proses logout / disconnect dari Google Sign-In.
  Future<void> signOut() async {
    await _googleSignIn.signOut();
  }

  /// Mengambil OAuth Access Token dari akun Google yang sedang aktif.
  Future<String?> getAccessToken() async {
    final account = _googleSignIn.currentUser ?? await _googleSignIn.signInSilently();
    if (account == null) return null;
    final auth = await account.authentication;
    return auth.accessToken;
  }

  /// Login dengan Google. Access token dikirim ke server; server memeriksanya ke Google,
  /// membuat akun bila belum ada, lalu memberi token login aplikasi.
  Future<bool> signInAndSyncDb() async {
    try {
      await _googleSignIn.signOut(); // Memaksa dialog pemilih akun Google (Account Chooser) selalu muncul
      final GoogleSignInAccount? googleUser = await _googleSignIn.signIn();
      if (googleUser == null) return false; // User membatalkan login

      final auth = await googleUser.authentication;
      final accessToken = auth.accessToken;
      if (accessToken == null || accessToken.isEmpty) {
        throw Exception('Google tidak memberikan token akses');
      }

      final response = await ApiClient().post('login/google', {
        'accessToken': accessToken,
        'name': googleUser.displayName ?? googleUser.email.split('@').first,
        'photoUrl': googleUser.photoUrl ?? '',
      });
      await LoginService.saveSession(response.data);
      return true;
    } catch (e) {
      if (e is NetworkException ||
          e.toString().contains('NetworkException') ||
          e.toString().contains('SocketException') ||
          e.toString().contains('Failed host lookup')) {
        throw const NetworkException();
      }
      throw Exception('Gagal Login/Sync Google: $e');
    }
  }
}
