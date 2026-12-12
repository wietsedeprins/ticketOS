import 'dart:async';
import 'dart:convert';
import 'dart:math';

import 'package:http/http.dart' as http;

import 'api_exception.dart';

/// JSON client for the TicketOS REST API (`/api/v1`).
///
/// Sends an `X-Correlation-ID` with every request and maps the backend's
/// error envelope to [ApiException]. Access tokens (Sprint 1) will be read
/// from platform secure storage, never from shared preferences.
class ApiClient {
  ApiClient({
    required this.baseUrl,
    http.Client? httpClient,
    this.localeProvider,
    String Function()? correlationIdGenerator,
    this.timeout = const Duration(seconds: 15),
  }) : _http = httpClient ?? http.Client(),
       _correlationIdGenerator =
           correlationIdGenerator ?? generateCorrelationId;

  final Uri baseUrl;
  final http.Client _http;
  final String Function()? localeProvider;
  final String Function() _correlationIdGenerator;
  final Duration timeout;

  /// Returns the decoded `data` member of a success envelope.
  Future<Map<String, dynamic>> getData(String path) async {
    final correlationId = _correlationIdGenerator();
    final uri = baseUrl.replace(path: '${baseUrl.path}$path');
    final locale = localeProvider?.call();
    final headers = <String, String>{
      'Accept': 'application/json',
      'X-Correlation-ID': correlationId,
      'Accept-Language': ?locale,
    };

    final http.Response response;
    try {
      response = await _http.get(uri, headers: headers).timeout(timeout);
    } on Exception {
      throw ApiException(
        code: 'network_error',
        message: 'The server could not be reached.',
        statusCode: 0,
        correlationId: correlationId,
      );
    }

    final responseCorrelationId =
        response.headers['x-correlation-id'] ?? correlationId;
    final Object? body;
    try {
      body = jsonDecode(utf8.decode(response.bodyBytes));
    } on FormatException {
      throw ApiException(
        code: 'invalid_response',
        message: 'The server returned an invalid response.',
        statusCode: response.statusCode,
        correlationId: responseCorrelationId,
      );
    }

    if (body is Map<String, dynamic>) {
      final error = body['error'];
      if (error is Map<String, dynamic> && error['code'] is String) {
        throw ApiException(
          code: error['code'] as String,
          message: (error['message'] as String?) ?? '',
          statusCode: response.statusCode,
          correlationId:
              (error['correlation_id'] as String?) ?? responseCorrelationId,
          details: (error['details'] is Map<String, dynamic>)
              ? error['details'] as Map<String, dynamic>
              : const {},
        );
      }
      final data = body['data'];
      if (data is Map<String, dynamic>) {
        return data;
      }
    }

    throw ApiException(
      code: 'invalid_response',
      message: 'The server returned an invalid response.',
      statusCode: response.statusCode,
      correlationId: responseCorrelationId,
    );
  }

  void close() => _http.close();
}

/// Random RFC 4122 version 4 UUID from a cryptographically secure source.
String generateCorrelationId() {
  final random = Random.secure();
  final bytes = List<int>.generate(16, (_) => random.nextInt(256));
  bytes[6] = (bytes[6] & 0x0f) | 0x40;
  bytes[8] = (bytes[8] & 0x3f) | 0x80;
  final hex = bytes.map((b) => b.toRadixString(16).padLeft(2, '0')).join();
  return '${hex.substring(0, 8)}-${hex.substring(8, 12)}-${hex.substring(12, 16)}-'
      '${hex.substring(16, 20)}-${hex.substring(20)}';
}
