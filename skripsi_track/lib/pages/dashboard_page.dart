import 'package:flutter/material.dart';

import '../state/app_state.dart';
import '../utils/helpers.dart';
import 'dokumen_page.dart';
import 'jadwal_page.dart';
import 'mahasiswa_page.dart';
import 'progress_page.dart';

class Dashboard extends StatelessWidget {
  const Dashboard({super.key});

  @override
  Widget build(BuildContext c) {
    final m = app.me;
    final jMine = app.jadwal.where((j) => j.mahasiswaId == m.id).toList();
    final now = DateTime.now();
    final next = jMine
        .where((j) => j.status == 'Disetujui' && (j.startsAt?.isAfter(now) ?? false))
        .toList()
      ..sort((a, b) => (a.startsAt ?? DateTime(9999)).compareTo(b.startsAt ?? DateTime(9999)));

    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        Text(
          isDosen
              ? 'Halo, ${app.userName} 👋'
              : 'Halo, ${m.nama.split(' ').first} 👋',
          style: Theme.of(c).textTheme.headlineSmall,
        ),
        const SizedBox(height: 12),
        if (!isDosen) ...[
          Card(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: Row(
                children: [
                  SizedBox(
                    width: 72,
                    height: 72,
                    child: Stack(
                      alignment: Alignment.center,
                      children: [
                        SizedBox(
                          width: 72,
                          height: 72,
                          child: CircularProgressIndicator(
                            value: m.progress,
                            strokeWidth: 8,
                          ),
                        ),
                        Text(
                          '${(m.progress * 100).round()}%',
                          style: const TextStyle(fontWeight: FontWeight.bold),
                        ),
                      ],
                    ),
                  ),
                  const SizedBox(width: 16),
                  Expanded(child: Text(m.judul)),
                ],
              ),
            ),
          ),
          sidangCard(c, m),
          Row(
            children: [
              stat(Icons.event, '${next.length}', 'Jadwal mendatang'),
              stat(
                Icons.task_alt,
                '${m.docs.where((d) => d.st == 'Disetujui').length}',
                'Dokumen disetujui',
              ),
              stat(
                Icons.forum,
                '${jMine.where((j) => j.status == 'Selesai').length}',
                'Bimbingan selesai',
              ),
            ],
          ),
          head(c, 'Jadwal terdekat'),
          if (next.isEmpty)
            const Text('Belum ada jadwal.')
          else
            ...next.take(1).map((j) => jTile(c, j)),
        ] else ...[
          Row(
            children: [
              stat(Icons.groups, '${app.list.length}', 'Mahasiswa'),
              stat(
                Icons.event_note,
                '${app.jadwal.where((j) => j.status == 'Diajukan').length}',
                'Pengajuan jadwal',
              ),
              stat(
                Icons.pending_actions,
                '${app.allDocs.where((d) => d.st == 'Menunggu').length}',
                'Dokumen direview',
              ),
            ],
          ),
          head(c, 'Perlu perhatian'),
          ...app.allDocs
              .where((d) => d.st == 'Menunggu')
              .map((d) => docTile(c, d, review: true)),
          ...app.jadwal
              .where((j) => j.status == 'Diajukan')
              .map((j) => jTile(c, j)),
          head(c, 'Pengajuan sidang menunggu persetujuan'),
          ...app.list
              .where((x) => x.sidang == 'menunggu_persetujuan')
              .map(
                (x) => ListTile(
                  leading: const Icon(Icons.assignment_outlined),
                  title: Text(x.nama),
                  subtitle: const Text('Perlu dijadwalkan oleh dosen'),
                  trailing: const Icon(Icons.chevron_right),
                  onTap: () => Navigator.push(
                    c,
                    MaterialPageRoute(builder: (_) => DetailMhsPage(x)),
                  ),
                ),
              ),
          head(c, 'Mahasiswa siap mengajukan sidang'),
          ...app.list
              .where((x) => x.siap && x.sidang == 'belum')
              .map(
                (x) => ListTile(
                  leading: const Icon(Icons.verified, color: Colors.green),
                  title: Text(x.nama),
                  subtitle: const Text('Semua syarat terpenuhi, menunggu pengajuan mahasiswa'),
                  onTap: () => Navigator.push(
                    c,
                    MaterialPageRoute(builder: (_) => DetailMhsPage(x)),
                  ),
                ),
              ),
        ],
        head(c, 'Aktivitas sesi ini'),
        ...app.logs.take(5).map(
              (l) => ListTile(
                dense: true,
                leading: Icon(l.icon),
                title: Text(l.teks),
                subtitle: Text(l.waktu),
              ),
            ),
      ],
    );
  }
}
