import 'package:dio/dio.dart';
import '../helpers/api_client.dart';

/// Layanan daftar jenis mobil (tabel typelist).
class TypelistService {
  /// Mengambil seluruh nama jenis.
  Future<List<String>> listData() async {
    final Response response = await ApiClient().get('typelist');
    final List data = response.data as List;
    return data.map((json) => json['name'].toString()).toList();
  }

  /// Menambah jenis baru.
  Future<void> simpan(String name) async {
    await ApiClient().post('typelist', <String, dynamic>{'name': name});
  }

  /// Menghapus jenis. Ditolak server jika masih dipakai mobil.
  Future<void> hapus(String name) async {
    await ApiClient().delete('typelist?name=${Uri.encodeQueryComponent(name)}');
  }
}
