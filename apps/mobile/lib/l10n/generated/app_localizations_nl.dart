// ignore: unused_import
import 'package:intl/intl.dart' as intl;

import 'app_localizations.dart';

// ignore_for_file: type=lint

/// The translations for Dutch Flemish (`nl`).
class AppLocalizationsNl extends AppLocalizations {
  AppLocalizationsNl([String locale = 'nl']) : super(locale);

  @override
  String get appTitle => 'TicketOS';

  @override
  String get systemStatusTitle => 'Systeemstatus';

  @override
  String get statusLoading => 'Verbinding controleren…';

  @override
  String get statusOperational => 'API is operationeel';

  @override
  String statusApiVersion(String version) {
    return 'API-versie $version';
  }

  @override
  String get statusUnreachable =>
      'De API is niet bereikbaar. Controleer je verbinding.';

  @override
  String statusErrorWithReference(String reference) {
    return 'Er ging iets mis. Referentie: $reference';
  }

  @override
  String get retry => 'Opnieuw proberen';

  @override
  String get onlineModeNotice =>
      'Online modus. Offline noodscanning volgt in Sprint 4.';
}
