/// Build-time configuration, injected with `--dart-define`:
///
///   flutter run --dart-define=TICKETOS_API_BASE_URL=http://10.0.2.2:8080/api/v1
///
/// Android emulators reach the host machine via 10.0.2.2, iOS simulators
/// via localhost.
class AppConfig {
  const AppConfig({required this.apiBaseUrl});

  factory AppConfig.fromEnvironment() => AppConfig(
    apiBaseUrl: Uri.parse(
      const String.fromEnvironment(
        'TICKETOS_API_BASE_URL',
        defaultValue: 'http://localhost:8080/api/v1',
      ),
    ),
  );

  final Uri apiBaseUrl;
}
