// ignore: unused_import
import 'package:intl/intl.dart' as intl;

import 'app_localizations.dart';

// ignore_for_file: type=lint

/// The translations for English (`en`).
class AppLocalizationsEn extends AppLocalizations {
  AppLocalizationsEn([String locale = 'en']) : super(locale);

  @override
  String get appTitle => 'TicketOS';

  @override
  String get systemStatusTitle => 'System status';

  @override
  String get statusLoading => 'Checking connection…';

  @override
  String get statusOperational => 'API is operational';

  @override
  String statusApiVersion(String version) {
    return 'API version $version';
  }

  @override
  String get statusUnreachable =>
      'The API is not reachable. Check your connection.';

  @override
  String statusErrorWithReference(String reference) {
    return 'Something went wrong. Reference: $reference';
  }

  @override
  String get retry => 'Try again';

  @override
  String get onlineModeNotice =>
      'Online mode. Offline emergency scanning arrives in Sprint 4.';
}
