import 'package:material_ui/material_ui.dart';

import 'app/ticketos_app.dart';
import 'core/api/api_client.dart';
import 'core/config/app_config.dart';
import 'features/system_status/data/health_repository.dart';

void main() {
  final config = AppConfig.fromEnvironment();
  final client = ApiClient(
    baseUrl: config.apiBaseUrl,
    localeProvider: () =>
        WidgetsBinding.instance.platformDispatcher.locale.languageCode,
  );

  runApp(TicketOsApp(healthRepository: ApiHealthRepository(client)));
}
