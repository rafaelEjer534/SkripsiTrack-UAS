import 'dart:convert';
import 'dart:typed_data';

import 'package:http/http.dart' as http;
import 'package:shared_preferences/shared_preferences.dart';


class ApiUploadAttachment {
  final String chapter;
  final String fileName;
  final Uint8List bytes;

  const ApiUploadAttachment({
    required this.chapter,
    required this.fileName,
    required this.bytes,
  });
}

class ApiService {
  // Override with --dart-define=API_BASE_URL=http://HOST:8000/api when needed.
  static const String baseUrl = String.fromEnvironment(
    'API_BASE_URL',
    defaultValue: 'http://127.0.0.1:8000/api',
  );

  static String? token;

  static Uri _uri(String endpoint) {
    final root = baseUrl.replaceFirst(RegExp(r'/+$'), '');
    final path = endpoint.replaceFirst(RegExp(r'^/+'), '');
    return Uri.parse('$root/$path');
  }

  static dynamic _decodeBody(String body) {
    if (body.trim().isEmpty) return <String, dynamic>{};
    try {
      return jsonDecode(body);
    } on FormatException {
      return <String, dynamic>{'message': 'Respons server bukan JSON yang valid.'};
    }
  }

  static String _message(dynamic data, String fallback) {
    if (data is Map && data['errors'] is Map) {
      final errors = data['errors'] as Map;
      for (final value in errors.values) {
        if (value is List && value.isNotEmpty) {
          final message = value.first.toString();
          switch (message) {
            case 'validation.mimes':
            case 'validation.extensions':
              return 'Format dokumen harus PDF atau DOCX yang valid.';
            case 'validation.file':
            case 'validation.uploaded':
              return 'File gagal diterima server. Periksa batas unggahan PHP atau pilih ulang dokumen.';
            case 'validation.max.file':
              return 'Ukuran setiap dokumen maksimal 10 MB.';
            default:
              return message;
          }
        }
      }
    }
    if (data is Map && data['message'] != null) {
      return data['message'].toString();
    }
    return fallback;
  }

  static Future<String?> getToken() async {
    if (token != null) return token;
    final prefs = await SharedPreferences.getInstance();
    token = prefs.getString('auth_token');
    return token;
  }

  static Future<Map<String, String>> authHeaders({bool json = true}) async {
    final savedToken = await getToken();
    return {
      'Accept': 'application/json',
      if (json) 'Content-Type': 'application/json',
      if (savedToken != null && savedToken.isNotEmpty)
        'Authorization': 'Bearer $savedToken',
    };
  }

  static Future<Map<String, dynamic>> login({
    required String identifier,
    required String password,
  }) async {
    try {
      final response = await http
          .post(
            _uri('login'),
            headers: const {
              'Accept': 'application/json',
              'Content-Type': 'application/json',
            },
            body: jsonEncode({
              'identifier': identifier.trim(),
              'password': password,
            }),
          )
          .timeout(const Duration(seconds: 20));
      final data = _decodeBody(response.body);

      if (response.statusCode >= 200 && response.statusCode < 300 && data is Map) {
        final user = data['user'];
        final newToken = data['token']?.toString();
        if (user is! Map || newToken == null || newToken.isEmpty) {
          return {'success': false, 'message': 'Respons login tidak berisi token atau data pengguna.'};
        }

        final prefs = await SharedPreferences.getInstance();
        token = newToken;
        await prefs.setString('auth_token', newToken);
        await prefs.setString('user_role', user['role']?.toString() ?? '');
        await prefs.setString('user_name', user['name']?.toString() ?? '');
        return {'success': true, 'data': data};
      }

      return {'success': false, 'message': _message(data, 'Login gagal (${response.statusCode}).')};
    } catch (error) {
      return {'success': false, 'message': _connectionMessage(error)};
    }
  }

  static String _connectionMessage(Object error) {
    final details = error.toString();
    if (details.contains('Failed to fetch') || details.contains('XMLHttpRequest')) {
      return 'Browser gagal mengambil API di $baseUrl. Pastikan Laravel aktif dan CORS_ALLOWED_ORIGINS pada .env backend mengizinkan alamat frontend (untuk lokal dapat memakai *), lalu jalankan php artisan optimize:clear.';
    }
    return 'Tidak dapat terhubung ke server Laravel di $baseUrl. Periksa alamat API, server, dan koneksi jaringan. ($details)';
  }

  static Future<Map<String, dynamic>> get(String endpoint) async {
    try {
      final response = await http
          .get(_uri(endpoint), headers: await authHeaders(json: false))
          .timeout(const Duration(seconds: 20));
      return _result(response.statusCode, _decodeBody(response.body), 'Gagal mengambil data.');
    } catch (error) {
      return {'success': false, 'message': _connectionMessage(error)};
    }
  }

  static Future<Map<String, dynamic>> post(
    String endpoint, {
    Map<String, dynamic>? body,
  }) async {
    try {
      final response = await http
          .post(
            _uri(endpoint),
            headers: await authHeaders(),
            body: jsonEncode(body ?? <String, dynamic>{}),
          )
          .timeout(const Duration(seconds: 30));
      return _result(response.statusCode, _decodeBody(response.body), 'Gagal menyimpan data.');
    } catch (error) {
      return {'success': false, 'message': _connectionMessage(error)};
    }
  }


  /// POST publik untuk alur lupa password sebelum pengguna login.
  static Future<Map<String, dynamic>> postPublic(
    String endpoint, {
    Map<String, dynamic>? body,
  }) async {
    try {
      final response = await http
          .post(
            _uri(endpoint),
            headers: const {
              'Accept': 'application/json',
              'Content-Type': 'application/json',
            },
            body: jsonEncode(body ?? <String, dynamic>{}),
          )
          .timeout(const Duration(seconds: 30));
      return _result(response.statusCode, _decodeBody(response.body), 'Permintaan gagal diproses.');
    } catch (error) {
      return {'success': false, 'message': _connectionMessage(error)};
    }
  }

  static Future<Map<String, dynamic>> requestPasswordReset(String identifier) {
    return postPublic('password/forgot', body: {'identifier': identifier.trim()});
  }

  static Future<Map<String, dynamic>> resetPassword({
    required String identifier,
    required String otp,
    required String password,
    required String confirmPassword,
  }) {
    return postPublic('password/reset', body: {
      'identifier': identifier.trim(),
      'otp': otp.trim(),
      'password': password,
      'password_confirmation': confirmPassword,
    });
  }

  static Future<Map<String, dynamic>> patch(
    String endpoint, {
    Map<String, dynamic>? body,
  }) async {
    try {
      final response = await http
          .patch(
            _uri(endpoint),
            headers: await authHeaders(),
            body: jsonEncode(body ?? <String, dynamic>{}),
          )
          .timeout(const Duration(seconds: 30));
      return _result(response.statusCode, _decodeBody(response.body), 'Gagal memperbarui data.');
    } catch (error) {
      return {'success': false, 'message': _connectionMessage(error)};
    }
  }

  static Future<Map<String, dynamic>> upload(
    String endpoint, {
    required String fileName,
    required Uint8List bytes,
    required Map<String, String> fields,
  }) async {
    try {
      final request = http.MultipartRequest('POST', _uri(endpoint));
      final headers = await authHeaders(json: false);
      request.headers.addAll(headers);
      request.fields.addAll(fields);
      request.files.add(http.MultipartFile.fromBytes('file', bytes, filename: fileName));

      final streamed = await request.send().timeout(const Duration(seconds: 60));
      final response = await http.Response.fromStream(streamed);
      return _result(response.statusCode, _decodeBody(response.body), 'Gagal mengunggah file.');
    } catch (error) {
      return {'success': false, 'message': _connectionMessage(error)};
    }
  }

  static Future<Map<String, dynamic>> uploadMany(
    String endpoint, {
    required Map<String, String> fields,
    required List<ApiUploadAttachment> attachments,
  }) async {
    try {
      final request = http.MultipartRequest('POST', _uri(endpoint));
      final headers = await authHeaders(json: false);
      request.headers.addAll(headers);
      request.fields.addAll(fields);

      for (var index = 0; index < attachments.length; index++) {
        final item = attachments[index];
        request.fields['bab[$index]'] = item.chapter;
        request.files.add(
          http.MultipartFile.fromBytes(
            'dokumen[$index]',
            item.bytes,
            filename: item.fileName,
          ),
        );
      }

      final streamed = await request.send().timeout(const Duration(seconds: 90));
      final response = await http.Response.fromStream(streamed);
      return _result(
        response.statusCode,
        _decodeBody(response.body),
        'Gagal mengirim pengajuan dan dokumen.',
      );
    } catch (error) {
      return {'success': false, 'message': _connectionMessage(error)};
    }
  }

  static Future<Map<String, dynamic>> download(String endpoint) async {
    try {
      final response = await http
          .get(_uri(endpoint), headers: await authHeaders(json: false))
          .timeout(const Duration(seconds: 60));
      if (response.statusCode >= 200 && response.statusCode < 300) {
        return {'success': true, 'bytes': response.bodyBytes};
      }
      return {'success': false, 'message': _message(_decodeBody(response.body), 'Gagal mengunduh file.')};
    } catch (error) {
      return {'success': false, 'message': _connectionMessage(error)};
    }
  }

  static Future<Map<String, dynamic>> _result(
    int statusCode,
    dynamic data,
    String fallback,
  ) async {
    if (statusCode >= 200 && statusCode < 300) {
      return {'success': true, 'data': data};
    }

    if (statusCode == 413) {
      return {
        'success': false,
        'message': 'Ukuran total unggahan melewati batas server. Naikkan upload_max_filesize dan post_max_size pada PHP, lalu mulai ulang server Laravel.',
      };
    }
    if (statusCode == 401) {
      return {'success': false, 'message': 'Sesi login telah berakhir. Silakan login kembali.'};
    }

    return {
      'success': false,
      'message': _message(data, '$fallback (HTTP $statusCode)'),
    };
  }

  static Future<void> clearSession() async {
    final prefs = await SharedPreferences.getInstance();
    await prefs.remove('auth_token');
    await prefs.remove('user_role');
    await prefs.remove('user_name');
    token = null;
  }

  static Future<void> logout() async {
    final savedToken = await getToken();
    try {
      if (savedToken != null) {
        await http
            .post(
              _uri('logout'),
              headers: {
                'Accept': 'application/json',
                'Authorization': 'Bearer $savedToken',
              },
            )
            .timeout(const Duration(seconds: 10));
      }
    } catch (_) {
      // Hapus sesi lokal meskipun server sedang tidak dapat dijangkau.
    }
    await clearSession();
  }
}
