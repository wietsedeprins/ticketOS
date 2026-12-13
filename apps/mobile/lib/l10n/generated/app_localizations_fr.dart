// ignore: unused_import
import 'package:intl/intl.dart' as intl;

import 'app_localizations.dart';

// ignore_for_file: type=lint

/// The translations for French (`fr`).
class AppLocalizationsFr extends AppLocalizations {
  AppLocalizationsFr([String locale = 'fr']) : super(locale);

  @override
  String get appTitle => 'TicketOS';

  @override
  String get systemStatusTitle => 'État du système';

  @override
  String get statusLoading => 'Vérification de la connexion…';

  @override
  String get statusOperational => 'L\'API est opérationnelle';

  @override
  String statusApiVersion(String version) {
    return 'Version de l\'API $version';
  }

  @override
  String get statusUnreachable =>
      'L\'API n\'est pas joignable. Vérifiez votre connexion.';

  @override
  String statusErrorWithReference(String reference) {
    return 'Une erreur s\'est produite. Référence : $reference';
  }

  @override
  String get retry => 'Réessayer';

  @override
  String get onlineModeNotice =>
      'Mode en ligne. Le scan hors ligne d\'urgence arrive au Sprint 4.';
}
