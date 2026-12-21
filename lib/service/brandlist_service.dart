import 'package:dio/dio.dart';
import '../helpers/api_client.dart';

/// Layanan daftar merk mobil (tabel brandlist).
class BrandlistService {
  /// Mengambil seluruh nama merk.
  Future<List<String>> listData() async {
    final Response response = await ApiClient().get('brandlist');
    final List data = response.data as List;
    return data.map((json) => json['name'].toString()).toList();
  }

  /// Menambah merk baru.
  Future<void> simpan(String name) async {
    await ApiClient().post('brandlist', <String, dynamic>{'name': name});
  }

  /// Menghapus merk. Ditolak server jika masih dipakai mobil.
  Future<void> hapus(String name) async {
    await ApiClient().delete('brandlist?name=${Uri.encodeQueryComponent(name)}');
  }
}
