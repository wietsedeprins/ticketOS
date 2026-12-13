import 'dart:convert';

import 'package:flutter_test/flutter_test.dart';
import 'package:http/http.dart' as http;
import 'package:http/testing.dart';
import 'package:ticketos_mobile/core/api/api_client.dart';
import 'package:ticketos_mobile/core/api/api_exception.dart';

ApiClient _client(MockClient mock) => ApiClient(
  baseUrl: Uri.parse('http://api.test/api/v1'),
  httpClient: mock,
  localeProvider: () => 'nl',
  correlationIdGenerator: () => 'mobile-correlation-1',
);

void main() {
  test('sends correlation id and locale, returns data', () async {
    late http.Request captured;
    final mock = MockClient((request) async {
      captured = request;
      return http.Response(
        jsonEncode({
          'data': {'status': 'ok', 'api_version': 'v1'},
          'meta': {'correlation_id': 'mobile-correlation-1'},
        }),
        200,
      );
    });

    final data = await _client(mock).getData('/health');

    expect(data['status'], 'ok');
    expect(captured.url.toString(), 'http://api.test/api/v1/health');
    expect(captured.headers['X-Correlation-ID'], 'mobile-correlation-1');
    expect(captured.headers['Accept-Language'], 'nl');
  });

  test('maps error envelope to ApiException', () async {
    final mock = MockClient(
      (_) async => http.Response(
        jsonEncode({
          'error': {
            'code': 'forbidden',
            'message': 'Not allowed',
            'details': <String, dynamic>{},
            'correlation_id': 'srv-7',
          },
        }),
        403,
      ),
    );

    await expectLater(
      _client(mock).getData('/x'),
      throwsA(
        isA<ApiException>()
            .having((e) => e.code, 'code', 'forbidden')
            .having((e) => e.statusCode, 'statusCode', 403)
            .having((e) => e.correlationId, 'correlationId', 'srv-7'),
      ),
    );
  });

  test('maps transport failures to network_error', () async {
    final mock = MockClient((_) async => throw http.ClientException('offline'));

    await expectLater(
      _client(mock).getData('/x'),
      throwsA(
        isA<ApiException>().having(
          (e) => e.isNetworkError,
          'isNetworkError',
          true,
        ),
      ),
    );
  });

  test('maps non-JSON responses to invalid_response', () async {
    final mock = MockClient(
      (_) async => http.Response('<html>502</html>', 502),
    );

    await expectLater(
      _client(mock).getData('/x'),
      throwsA(
        isA<ApiException>().having((e) => e.code, 'code', 'invalid_response'),
      ),
    );
  });

  test('generated correlation ids are UUID v4 and unique', () {
    final a = generateCorrelationId();
    final b = generateCorrelationId();
    expect(
      a,
      matches(
        RegExp(
          r'^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$',
        ),
      ),
    );
    expect(a, isNot(b));
  });
}
