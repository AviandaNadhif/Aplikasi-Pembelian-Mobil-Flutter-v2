import 'package:flutter/material.dart';

/// Kunci global untuk berpindah halaman dan menampilkan pesan dari luar widget
/// (dipakai saat sesi login berakhir di tengah penggunaan aplikasi).
final GlobalKey<NavigatorState> navigatorKey = GlobalKey<NavigatorState>();
final GlobalKey<ScaffoldMessengerState> scaffoldMessengerKey = GlobalKey<ScaffoldMessengerState>();

/// Dipanggil ApiClient ketika server menjawab 401 (token tidak valid / kedaluwarsa).
/// Diisi di main.dart.
void Function()? onSessionExpired;
