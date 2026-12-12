import '../../../core/api/api_client.dart';

class HealthStatus {
  const HealthStatus({required this.status, required this.apiVersion});

  factory HealthStatus.fromJson(Map<String, dynamic> json) => HealthStatus(
    status: json['status'] as String? ?? 'unknown',
    apiVersion: json['api_version'] as String? ?? 'unknown',
  );

  final String status;
  final String apiVersion;

  bool get isOk => status == 'ok';
}

abstract interface class HealthRepository {
  Future<HealthStatus> fetchHealth();
}

class ApiHealthRepository implements HealthRepository {
  const ApiHealthRepository(this._client);

  final ApiClient _client;

  @override
  Future<HealthStatus> fetchHealth() async =>
      HealthStatus.fromJson(await _client.getData('/health'));
}
