import 'package:flutter_test/flutter_test.dart';
import 'package:material_ui/material_ui.dart';
import 'package:ticketos_mobile/app/ticketos_app.dart';
import 'package:ticketos_mobile/core/api/api_exception.dart';
import 'package:ticketos_mobile/features/system_status/data/health_repository.dart';

class _FakeRepository implements HealthRepository {
  _FakeRepository(this._responses);

  final List<Future<HealthStatus> Function()> _responses;
  int calls = 0;

  @override
  Future<HealthStatus> fetchHealth() => _responses[calls++]();
}

void main() {
  testWidgets('shows operational status in Dutch', (tester) async {
    final repo = _FakeRepository([
      () async => const HealthStatus(status: 'ok', apiVersion: 'v1'),
    ]);

    await tester.pumpWidget(
      TicketOsApp(healthRepository: repo, locale: const Locale('nl')),
    );
    await tester.pumpAndSettle();

    expect(find.text('Systeemstatus'), findsOneWidget);
    expect(find.byKey(const Key('status-ok')), findsOneWidget);
    expect(find.text('API-versie v1'), findsOneWidget);
  });

  testWidgets('shows error with reference and recovers after retry', (
    tester,
  ) async {
    final repo = _FakeRepository([
      () async => throw const ApiException(
        code: 'internal_error',
        message: 'x',
        statusCode: 500,
        correlationId: 'srv-99',
      ),
      () async => const HealthStatus(status: 'ok', apiVersion: 'v1'),
    ]);

    await tester.pumpWidget(
      TicketOsApp(healthRepository: repo, locale: const Locale('en')),
    );
    await tester.pumpAndSettle();

    expect(
      find.text('Something went wrong. Reference: srv-99'),
      findsOneWidget,
    );

    await tester.tap(find.text('Try again'));
    await tester.pumpAndSettle();

    expect(find.byKey(const Key('status-ok')), findsOneWidget);
    expect(repo.calls, 2);
  });

  testWidgets('network failure shows unreachable message in French', (
    tester,
  ) async {
    final repo = _FakeRepository([
      () async => throw const ApiException(
        code: 'network_error',
        message: 'x',
        statusCode: 0,
      ),
    ]);

    await tester.pumpWidget(
      TicketOsApp(healthRepository: repo, locale: const Locale('fr')),
    );
    await tester.pumpAndSettle();

    expect(
      find.text("L'API n'est pas joignable. Vérifiez votre connexion."),
      findsOneWidget,
    );
  });
}
