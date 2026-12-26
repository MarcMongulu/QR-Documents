import 'dart:convert';
import 'dart:io';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import 'package:http/http.dart' as http;

class Api {
  static const _store = FlutterSecureStorage();
  static String server = 'https://qrdocuments.lxi.be';
  static String? token;
  static const limit = Duration(seconds: 20);

  static Uri url(String file, [Map<String, String>? query]) =>
      Uri.parse('$server/backend/api/$file').replace(queryParameters: query);
  static Map<String, String> get headers => {'X-Auth-Token': token ?? ''};

  static Future<void> load() async {
    server = await _store.read(key: 'serveur_en_ligne') ?? server;
    token = await _store.read(key: 'token');
  }

  static Map<String, dynamic> _decode(http.Response r) {
    final data = jsonDecode(r.body) as Map<String, dynamic>;
    if (r.statusCode >= 400) throw Exception(data['error']);
    return data;
  }

  static Future<void> login(String host, String email, String password) async {
    server = host.trim().replaceAll(RegExp(r'/+$'), '');
    final data = _decode(await http.post(url('login.php'),
        body: {'email': email.trim(), 'password': password}).timeout(limit));
    token = data['token'];
    await _store.write(key: 'serveur_en_ligne', value: server);
    await _store.write(key: 'token', value: token);
  }

  static Future<void> logout() async {
    try {
      await http.post(url('logout.php'), headers: headers).timeout(limit);
    } finally {
      token = null;
      await _store.delete(key: 'token');
    }
  }

  static Future<Map<String, dynamic>> documents(
          String q, String type, int page) async =>
      _decode(await http
          .get(url('documents.php', {'q': q, 'type': type, 'page': '$page'}),
              headers: headers)
          .timeout(limit));

  static Future<Map<String, dynamic>> view(String view, [int id = 0]) async =>
      _decode(await http
          .get(url('mobile.php', {'view': view, 'id': '$id'}), headers: headers)
          .timeout(limit));

  static Future<Map<String, dynamic>> act(String action, int id,
          [String name = '']) async =>
      _decode(await http.post(url('mobile.php'),
          headers: headers,
          body: {'action': action, 'id': '$id', 'name': name}).timeout(limit));

  static Future<void> download(int id, File target) async {
    final r = await http
        .get(url('file.php', {'id': '$id'}), headers: headers)
        .timeout(const Duration(seconds: 60));
    if (r.statusCode != 200) _decode(r);
    await target.writeAsBytes(r.bodyBytes);
  }

  static Future<void> upload(String path, String name, [int folder = 0]) async {
    final request = http.MultipartRequest('POST', url('upload.php'))
      ..headers.addAll(headers)
      ..fields['folder_id'] = '$folder'
      ..files.add(
          await http.MultipartFile.fromPath('document', path, filename: name));
    _decode(await http.Response.fromStream(
        await request.send().timeout(const Duration(seconds: 90))));
  }
}
