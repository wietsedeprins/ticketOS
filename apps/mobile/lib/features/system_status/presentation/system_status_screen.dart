import 'package:material_ui/material_ui.dart';

import '../../../core/api/api_exception.dart';
import '../../../l10n/generated/app_localizations.dart';
import '../data/health_repository.dart';

class SystemStatusScreen extends StatefulWidget {
  const SystemStatusScreen({super.key, required this.repository});

  final HealthRepository repository;

  @override
  State<SystemStatusScreen> createState() => _SystemStatusScreenState();
}

class _SystemStatusScreenState extends State<SystemStatusScreen> {
  late Future<HealthStatus> _health;

  @override
  void initState() {
    super.initState();
    _health = widget.repository.fetchHealth();
  }

  void _retry() {
    final next = widget.repository.fetchHealth();
    setState(() {
      _health = next;
    });
  }

  @override
  Widget build(BuildContext context) {
    final l10n = AppLocalizations.of(context);

    return Scaffold(
      appBar: AppBar(title: Text(l10n.systemStatusTitle)),
      body: Padding(
        padding: const EdgeInsets.all(24),
        child: FutureBuilder<HealthStatus>(
          future: _health,
          builder: (context, snapshot) {
            if (snapshot.connectionState != ConnectionState.done) {
              return Row(
                children: [
                  const SizedBox(
                    width: 20,
                    height: 20,
                    child: CircularProgressIndicator(strokeWidth: 2),
                  ),
                  const SizedBox(width: 12),
                  Text(l10n.statusLoading, key: const Key('status-loading')),
                ],
              );
            }

            if (snapshot.hasError) {
              final error = snapshot.error;
              final reference = error is ApiException && !error.isNetworkError
                  ? error.correlationId
                  : null;
              return Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    reference == null
                        ? l10n.statusUnreachable
                        : l10n.statusErrorWithReference(reference),
                    key: const Key('status-error'),
                    style: TextStyle(
                      color: Theme.of(context).colorScheme.error,
                    ),
                  ),
                  const SizedBox(height: 12),
                  FilledButton(onPressed: _retry, child: Text(l10n.retry)),
                ],
              );
            }

            final health = snapshot.requireData;
            return Column(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(
                  l10n.statusOperational,
                  key: const Key('status-ok'),
                  style: Theme.of(context).textTheme.titleMedium,
                ),
                const SizedBox(height: 4),
                Text(l10n.statusApiVersion(health.apiVersion)),
                const SizedBox(height: 24),
                Text(
                  l10n.onlineModeNotice,
                  style: Theme.of(context).textTheme.bodySmall,
                ),
              ],
            );
          },
        ),
      ),
    );
  }
}
