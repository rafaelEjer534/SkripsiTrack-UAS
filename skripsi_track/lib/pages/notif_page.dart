import 'package:flutter/material.dart';

import '../state/app_state.dart';
import '../utils/helpers.dart';

class NotifPage extends StatelessWidget {
  const NotifPage({super.key});

  @override
  Widget build(BuildContext context) => Live(
        (c) => Scaffold(
          appBar: AppBar(
            title: const Text('Notifikasi'),
            actions: [
              TextButton(
                onPressed: () async {
                  final result = await app.markAllNotificationsRead();
                  if (!c.mounted) return;
                  if (result['success'] != true) {
                    toast(c, result['message']?.toString() ?? 'Gagal memperbarui notifikasi.');
                  }
                },
                child: const Text('Tandai dibaca'),
              ),
            ],
          ),
          body: ListView(
            children: [
              ...app.myNotifs.map(
                (n) => ListTile(
                  leading: Icon(
                    n.read
                        ? Icons.notifications_none
                        : Icons.notifications_active,
                    color: n.read ? null : Theme.of(c).colorScheme.primary,
                  ),
                  title: Text(
                    n.judul,
                    style: TextStyle(
                      fontWeight: n.read ? null : FontWeight.bold,
                    ),
                  ),
                  subtitle: Text(
                    '${n.isi}\n${n.waktu}',
                  ),
                  isThreeLine: true,
                ),
              ),
            ],
          ),
        ),
      );
}
