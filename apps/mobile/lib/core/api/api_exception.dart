/// Failed API call. [code] is the backend's stable error code, or one of the
/// client-side codes `network_error` and `invalid_response`.
class ApiException implements Exception {
  const ApiException({
    required this.code,
    required this.message,
    required this.statusCode,
    this.correlationId,
    this.details = const {},
  });

  final String code;
  final String message;
  final int statusCode;
  final String? correlationId;
  final Map<String, dynamic> details;

  bool get isNetworkError => code == 'network_error';

  @override
  String toString() =>
      'ApiException($code, status: $statusCode, correlationId: $correlationId)';
}
