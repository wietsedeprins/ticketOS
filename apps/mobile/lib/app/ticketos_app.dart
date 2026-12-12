import 'package:material_ui/material_ui.dart';

import '../features/system_status/data/health_repository.dart';
import '../features/system_status/presentation/system_status_screen.dart';
import '../l10n/generated/app_localizations.dart';

class TicketOsApp extends StatelessWidget {
  const TicketOsApp({super.key, required this.healthRepository, this.locale});

  final HealthRepository healthRepository;

  /// Forces a locale (tests); null follows the device language.
  final Locale? locale;

  @override
  Widget build(BuildContext context) {
    return MaterialApp(
      onGenerateTitle: (context) => AppLocalizations.of(context).appTitle,
      theme: ThemeData(
        colorScheme: ColorScheme.fromSeed(seedColor: const Color(0xFF2747C8)),
      ),
      locale: locale,
      supportedLocales: AppLocalizations.supportedLocales,
      localizationsDelegates: [
        AppLocalizations.delegate,
        // Material + Cupertino + Widgets localizations for nl/fr/en.
        ...GlobalMaterialLocalizations.delegates,
      ],
      home: SystemStatusScreen(repository: healthRepository),
    );
  }
}
