import 'package:flutter/material.dart';

import '../models/models.dart';
import '../state/app_state.dart';
import '../utils/helpers.dart';
import 'dokumen_page.dart';
import 'jadwal_page.dart';
import 'progress_page.dart';

class MahasiswaPage extends StatelessWidget {
  const MahasiswaPage({super.key});

  @override
  Widget build(BuildContext c) {
    final readyStudents = app.list.where((student) => student.siap).toList();
    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Text('Mahasiswa Bimbingan', style: Theme.of(c).textTheme.titleLarge),
        const SizedBox(height: 8),
        Card(
          child: Padding(
            padding: const EdgeInsets.all(14),
            child: Row(
              children: [
                CircleAvatar(
                  backgroundColor: Theme.of(c).colorScheme.primaryContainer,
                  child: Icon(Icons.lock_open_outlined, color: Theme.of(c).colorScheme.primary),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text('${readyStudents.length} mahasiswa siap sidang', style: const TextStyle(fontWeight: FontWeight.bold)),
                      Text(
                        readyStudents.isEmpty
                            ? 'Belum ada mahasiswa yang menyelesaikan seluruh persyaratan.'
                            : readyStudents.map((student) => student.nama).join(', '),
                        style: Theme.of(c).textTheme.bodySmall,
                      ),
                    ],
                  ),
                ),
              ],
            ),
          ),
        ),
        const SizedBox(height: 8),
        ...app.list.map(
          (m) => Card(
            child: ListTile(
              leading: CircleAvatar(child: Text(m.nama.isNotEmpty ? m.nama[0] : '?')),
              title: Text(m.nama),
              subtitle: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text('${m.nim}\n${m.judul}', maxLines: 2, overflow: TextOverflow.ellipsis),
                  const SizedBox(height: 4),
                  LinearProgressIndicator(value: m.progressPersyaratanSidang),
                  const SizedBox(height: 4),
                  Text(
                    m.siap ? 'Siap mengajukan sidang' : 'Persyaratan sidang: ${(m.progressPersyaratanSidang * 100).round()}%',
                    style: TextStyle(
                      color: m.siap ? Colors.green.shade700 : Theme.of(c).colorScheme.onSurfaceVariant,
                      fontWeight: m.siap ? FontWeight.w600 : FontWeight.normal,
                    ),
                  ),
                ],
              ),
              isThreeLine: true,
              trailing: m.sidang == 'layak'
                  ? const Icon(Icons.event_available, color: Colors.green)
                  : m.siap
                      ? const Icon(Icons.lock_open_outlined, color: Colors.green)
                      : Text('${(m.progressPersyaratanSidang * 100).round()}%'),
              onTap: () => Navigator.push(c, MaterialPageRoute(builder: (_) => DetailMhsPage(m))),
            ),
          ),
        ),
      ],
    );
  }
}

class DetailMhsPage extends StatelessWidget {
  final Mhs m;

  const DetailMhsPage(this.m, {super.key});

  @override
  Widget build(BuildContext context) => Live((c) {
        final current = app.list.firstWhere(
          (student) => student.id == m.id,
          orElse: () => m,
        );
        final studentSchedules = app.jadwal.where(
          (schedule) => current.id != null
              ? schedule.mahasiswaId == current.id
              : schedule.mhs == current.nama,
        );

        return Scaffold(
          appBar: AppBar(title: Text(current.nama)),
          body: ListView(
            padding: const EdgeInsets.all(16),
            children: [
              Text(current.nim, style: Theme.of(c).textTheme.labelLarge),
              Text(current.judul, style: Theme.of(c).textTheme.titleMedium),
              const SizedBox(height: 12),
              progressBody(c, current, true),
              head(c, 'Dokumen'),
              ...current.docs.map((d) => docTile(c, d)),
              head(c, 'Riwayat bimbingan'),
              ...studentSchedules.map((j) => jTile(c, j)),
            ],
          ),
        );
      });
}
