import 'dart:async';
import 'dart:convert';
import 'dart:io';

import 'package:http/http.dart' as http;

import 'api_exception.dart';

typedef TokenReader = Future<String?> Function();

/// Laravel API'ye (`/api/v1`) JSON istekleri gönderir. Hata durumunda [ApiException] fırlatır.
class ApiClient {
  ApiClient({
    required this.baseUrl,
    required this._readToken,
    http.Client? client,
    this.timeout = const Duration(seconds: 20),
  }) : _client = client ?? http.Client();

  final String baseUrl;
  final TokenReader _readToken;
  final http.Client _client;

  /// Kimlik doğrulamalı bir istek 401 dönerse çağrılır (oturum düşmüş veya iptal edilmiş).
  void Function()? onUnauthorized;

  final Duration timeout;

  Future<Map<String, dynamic>> get(String path, {Map<String, String>? query}) => _send('GET', path, query: query);

  Future<Map<String, dynamic>> post(String path, {Object? body, bool authenticated = true, String? token}) =>
      _send('POST', path, body: body, authenticated: authenticated, token: token);

  Future<Map<String, dynamic>> patch(String path, {Object? body}) => _send('PATCH', path, body: body);

  Future<Map<String, dynamic>> delete(String path, {Object? body}) => _send('DELETE', path, body: body);

  Future<Map<String, dynamic>> _send(
    String method,
    String path, {
    Map<String, String>? query,
    Object? body,
    bool authenticated = true,
    String? token,
  }) async {
    final uri = Uri.parse(
      '$baseUrl/api/v1$path',
    ).replace(queryParameters: query == null || query.isEmpty ? null : query);

    final bearer = token ?? (authenticated ? await _readToken() : null);

    final request = http.Request(method, uri)
      ..headers['Accept'] = 'application/json'
      ..headers['Content-Type'] = 'application/json';

    if (bearer != null && bearer.isNotEmpty) {
      request.headers['Authorization'] = 'Bearer $bearer';
    }

    if (body != null) {
      request.body = jsonEncode(body);
    }

    final http.Response response;

    try {
      // Süre sınırı yanıtın tamamı içindir: gövde yarıda kesilirse ekran sonsuza dek beklemez.
      response = await _client.send(request).then(http.Response.fromStream).timeout(timeout);
    } on TimeoutException {
      throw ApiException.network();
    } on IOException {
      // Bağlantı yok, sertifika geçersiz (HandshakeException) veya bağlantı yarıda koptu.
      throw ApiException.network();
    } on http.ClientException {
      throw ApiException.network();
    }

    final text = utf8.decode(response.bodyBytes, allowMalformed: true);
    Object? decoded;

    if (text.isNotEmpty) {
      try {
        decoded = jsonDecode(text);
      } on FormatException {
        decoded = null;
      }
    }

    if (response.statusCode >= 200 && response.statusCode < 300) {
      return decoded is Map<String, dynamic> ? decoded : <String, dynamic>{};
    }

    if (response.statusCode == 401 && authenticated && token == null) {
      onUnauthorized?.call();
    }

    throw ApiException.fromResponse(response.statusCode, decoded);
  }
}
