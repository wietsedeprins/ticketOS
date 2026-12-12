# TicketOS mobile app (Flutter)

One app for all roles (visitor, scanner, event staff, supervisor, event
manager, organizer, platform admin); navigation becomes capability-driven
from Sprint 1. Sprint 0 delivers the skeleton: feature-first structure,
API client with correlation IDs and error mapping, NL/FR/EN localization and
a live system-status screen.

```
lib/
  app/                 MaterialApp, theming, localization wiring
  core/api/            ApiClient (JSON, correlation ID, error envelope)
  core/config/         build-time config (--dart-define)
  core/auth/           roles (capability-driven navigation from Sprint 1)
  features/<feature>/  data/ (repositories) + presentation/ (widgets)
  l10n/                ARB files; generated/ is produced by gen-l10n
```

Commands (Flutter 3.50.x stable, Dart 3.14):

```bash
flutter pub get
dart format --set-exit-if-changed lib test
flutter analyze
flutter test
flutter run --dart-define=TICKETOS_API_BASE_URL=http://10.0.2.2:8080/api/v1   # Android emulator
flutter run --dart-define=TICKETOS_API_BASE_URL=http://localhost:8080/api/v1  # iOS simulator
```

Offline emergency scanning (signed manifests, SQLite, scan queue) is out of
scope until Sprint 4.
