import 'package:dio/dio.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter_dotenv/flutter_dotenv.dart';
import 'session.dart';
import 'user_info.dart';

/// Alamat API PHP di XAMPP. API_URL di file .env dipakai jika diisi (HP asli).
/// Jika kosong: emulator Android memakai 10.0.2.2, Chrome/desktop memakai localhost.
String _resolveBaseUrl() {
  final custom = (dotenv.env['API_URL'] ?? '').trim();
  if (custom.isNotEmpty) return custom.endsWith('/') ? custom : '$custom/';
  final isAndroid = !kIsWeb && defaultTargetPlatform == TargetPlatform.android;
  final host = isAndroid ? '10.0.2.2' : 'localhost';
  return 'http://$host/autoodgj_api/';
}

/// Thrown when the device cannot reach the XAMPP server (offline / timeout).
class NetworkException implements Exception {
  final String message;
  const NetworkException([this.message = 'Tidak dapat terkoneksi ke jaringan.']);
  @override
  String toString() => message;
}

/// Galat dari server (status 4xx/5xx). [toString] berisi pesan yang siap ditampilkan.
class ApiException implements Exception {
  final String message;
  final int? statusCode;

  /// Kode khusus dari server, misalnya `google_no_password`.
  final String? code;
  const ApiException(this.message, {this.statusCode, this.code});
  @override
  String toString() => message;
}

final Dio dio = _createDio();

Dio _createDio() {
  final client = Dio(BaseOptions(
    baseUrl: _resolveBaseUrl(),
    connectTimeout: const Duration(seconds: 10),
    receiveTimeout: const Duration(seconds: 10),
  ));
  client.interceptors.add(InterceptorsWrapper(
    // Setiap request membawa token login (jika ada).
    onRequest: (options, handler) async {
      final token = await UserInfo().getToken();
      if (token != null && token.isNotEmpty) {
        options.headers['Authorization'] = 'Bearer $token';
      }
      handler.next(options);
    },
    // Token ditolak server: sesi dihapus dan pengguna kembali ke halaman awal.
    onError: (error, handler) async {
      final isAuthRequest = error.requestOptions.path.startsWith('login') ||
          error.requestOptions.path.startsWith('register');
      if (error.response?.statusCode == 401 && !isAuthRequest) {
        final token = await UserInfo().getToken();
        if (token != null && token.isNotEmpty) {
          await UserInfo().logout();
          onSessionExpired?.call();
        }
      }
      handler.next(error);
    },
  ));
  return client;
}

/// Client HTTP berbasis Dio untuk menangani komunikasi REST API PHP (MySQL XAMPP).
class ApiClient {
  /// Membersihkan leading slash pada path endpoint agar konsisten.
  String _formatPath(String path) {
    return path.startsWith('/') ? path.substring(1) : path;
  }

  /// Mengubah jawaban galat server ({"message": "...", "code": "..."}) menjadi [ApiException].
  ApiException _toApiException(DioException e, String fallback) {
    final data = e.response?.data;
    if (data is Map && data['message'] != null) {
      return ApiException(
        data['message'].toString(),
        statusCode: e.response?.statusCode,
        code: data['code']?.toString(),
      );
    }
    final text = data is String && data.isNotEmpty ? data : (e.message ?? fallback);
    return ApiException(text, statusCode: e.response?.statusCode);
  }

  /// Memeriksa apakah galat Dio berasal dari masalah jaringan.
  bool _isNetworkError(DioException e) {
    return e.type == DioExceptionType.connectionError ||
        e.type == DioExceptionType.connectionTimeout ||
        e.type == DioExceptionType.receiveTimeout ||
        e.type == DioExceptionType.sendTimeout;
  }

  /// Mengirim HTTP GET request ke endpoint [path].
  Future<Response> get(String path) async {
    try {
      final formattedPath = _formatPath(path);
      final response = await dio.get(formattedPath);
      return response;
    } on DioException catch (e) {
      if (_isNetworkError(e)) throw const NetworkException();
      throw _toApiException(e, 'Error GET request');
    } catch (e) {
      if (e is NetworkException || e is ApiException) rethrow;
      throw Exception(e.toString());
    }
  }

  /// Mengirim HTTP POST request ke endpoint [path] membawa payload [data].
  Future<Response> post(String path, dynamic data) async {
    try {
      final formattedPath = _formatPath(path);
      final payload = (data is Map<String, dynamic>)
          ? <String, dynamic>{'id': data['id'] ?? '', ...data}
          : data;
      final response = await dio.post(formattedPath, data: payload);
      return response;
    } on DioException catch (e) {
      if (_isNetworkError(e)) throw const NetworkException();
      throw _toApiException(e, 'Error POST request');
    } catch (e) {
      if (e is NetworkException || e is ApiException) rethrow;
      throw Exception(e.toString());
    }
  }

  /// Mengirim HTTP PUT request ke endpoint [path] memperbarui data dengan payload [data].
  Future<Response> put(String path, dynamic data) async {
    try {
      final formattedPath = _formatPath(path);
      final payload = (data is Map<String, dynamic>)
          ? <String, dynamic>{'id': data['id'] ?? '', ...data}
          : data;
      final response = await dio.put(formattedPath, data: payload);
      return response;
    } on DioException catch (e) {
      if (_isNetworkError(e)) throw const NetworkException();
      throw _toApiException(e, 'Error PUT request');
    } catch (e) {
      if (e is NetworkException || e is ApiException) rethrow;
      throw Exception(e.toString());
    }
  }

  /// Mengirim HTTP DELETE request ke endpoint [path].
  Future<Response> delete(String path) async {
    try {
      final formattedPath = _formatPath(path);
      final response = await dio.delete(formattedPath);
      return response;
    } on DioException catch (e) {
      if (_isNetworkError(e)) throw const NetworkException();
      throw _toApiException(e, 'Error DELETE request');
    } catch (e) {
      if (e is NetworkException || e is ApiException) rethrow;
      throw Exception(e.toString());
    }
  }
}
  