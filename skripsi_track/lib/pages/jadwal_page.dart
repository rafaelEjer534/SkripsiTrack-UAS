import 'package:flutter/material.dart';

import '../models/models.dart';
import '../state/app_state.dart';
import '../utils/helpers.dart';
import 'detail_bimbingan_page.dart';

String _jam(TimeOfDay time) =>
    '${time.hour.toString().padLeft(2, '0')}:${time.minute.toString().padLeft(2, '0')}';

Widget jTile(BuildContext c, Jadwal j) => Card(
      child: ListTile(
        leading: const Icon(Icons.calendar_today),
        title: Text(j.nomorAntrean == '-' ? j.topik : '${j.topik} • Antrean ${j.nomorAntrean}'),
        subtitle: Text(
          '${isDosen ? '${j.mhs}\n' : ''}'
          '${j.tgl} • ${j.jam}${j.jamSelesai.isNotEmpty ? '–${j.jamSelesai}' : ''} • ${j.tempat}',
        ),
        isThreeLine: isDosen,
        trailing: chip(j.status),
        onTap: () => Navigator.push(
          c,
          MaterialPageRoute(builder: (_) => DetailBimbingan(j)),
        ),
      ),
    );

class JadwalPage extends StatelessWidget {
  const JadwalPage({super.key});

  @override
  Widget build(BuildContext c) {
    final items = (isDosen
        ? app.jadwal
        : app.jadwal.where((j) => j.mahasiswaId == app.me.id).toList())
        .toList();
    if (isDosen) {
      // Letakkan pengajuan yang lebih dahulu masuk di atas agar aturan antrean FIFO
      // tidak membuat dosen tanpa sengaja mencoba menyetujui permintaan yang lebih baru.
      items.sort((a, b) {
        final aPending = a.status == 'Diajukan';
        final bPending = b.status == 'Diajukan';
        if (aPending != bPending) return aPending ? -1 : 1;
        if (aPending && bPending) {
          final submittedCompare = a.waktuAjukan.compareTo(b.waktuAjukan);
          if (submittedCompare != 0) return submittedCompare;
          return (a.id ?? 0).compareTo(b.id ?? 0);
        }
        final aDate = a.tanggalWaktu ?? DateTime(1970);
        final bDate = b.tanggalWaktu ?? DateTime(1970);
        return bDate.compareTo(aDate);
      });
    }

    return Scaffold(
      floatingActionButton: isDosen
          ? null
          : FloatingActionButton.extended(
              onPressed: () => ajukan(c),
              icon: const Icon(Icons.add),
              label: const Text('Ajukan'),
            ),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Text('Jadwal Bimbingan', style: Theme.of(c).textTheme.titleLarge),
          const SizedBox(height: 8),
          if (items.isEmpty)
            const Padding(
              padding: EdgeInsets.all(24),
              child: Center(child: Text('Belum ada jadwal bimbingan.')),
            )
          else
            ...items.map(
              (j) => Column(
                children: [
                  jTile(c, j),
                  if (isDosen && j.status == 'Diajukan' && j.id != null)
                    Row(
                      mainAxisAlignment: MainAxisAlignment.end,
                      children: [
                        TextButton(
                          onPressed: app.updatingScheduleIds.contains(j.id)
                              ? null
                              : () => keputusan(c, j, 'Ditolak'),
                          child: const Text('Tolak'),
                        ),
                        FilledButton(
                          onPressed: app.updatingScheduleIds.contains(j.id)
                              ? null
                              : () => keputusan(c, j, 'Disetujui'),
                          child: app.updatingScheduleIds.contains(j.id)
                              ? const SizedBox.square(dimension: 16, child: CircularProgressIndicator(strokeWidth: 2))
                              : const Text('Setujui'),
                        ),
                      ],
                    ),
                ],
              ),
            ),
          const SizedBox(height: 80),
        ],
      ),
    );
  }

  Future<void> keputusan(BuildContext c, Jadwal j, String statusLabel) async {
    if (j.id == null) {
      toast(c, 'ID jadwal tidak tersedia. Muat ulang data.');
      return;
    }

    String alasan = '';
    if (statusLabel == 'Ditolak') {
      final controller = TextEditingController();
      final result = await showDialog<String>(
        context: c,
        builder: (ctx) => AlertDialog(
          title: const Text('Alasan penolakan'),
          content: TextField(
            controller: controller,
            autofocus: true,
            maxLines: 3,
            decoration: const InputDecoration(
              labelText: 'Alasan',
              border: OutlineInputBorder(),
            ),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Batal')),
            FilledButton(
              onPressed: () => Navigator.pop(ctx, controller.text.trim()),
              child: const Text('Kirim penolakan'),
            ),
          ],
        ),
      );
      controller.dispose();
      if (result == null) return;
      alasan = result;
      if (alasan.isEmpty) {
        toast(c, 'Alasan penolakan wajib diisi.');
        return;
      }
    }

    final result = await app.updateJadwalStatus(
      j.id!,
      statusLabel == 'Disetujui' ? 'disetujui' : 'ditolak',
      alasan: alasan,
    );
    if (!c.mounted) return;
    toast(c, result['success'] == true
        ? 'Status jadwal berhasil diperbarui.'
        : result['message']?.toString() ?? 'Gagal memperbarui jadwal.');
  }

  Future<void> ajukan(BuildContext c) async {
    final topic = TextEditingController();
    final location = TextEditingController(text: 'Ruang Dosen');
    DateTime? date;
    TimeOfDay? start;
    TimeOfDay? end;

    await showDialog<void>(
      context: c,
      builder: (_) => StatefulBuilder(
        builder: (ctx, set) => AlertDialog(
          title: const Text('Ajukan Bimbingan'),
          content: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                TextField(
                  controller: topic,
                  decoration: const InputDecoration(labelText: 'Topik bimbingan'),
                ),
                const SizedBox(height: 8),
                TextField(
                  controller: location,
                  decoration: const InputDecoration(labelText: 'Tempat / lokasi'),
                ),
                ListTile(
                  contentPadding: EdgeInsets.zero,
                  leading: const Icon(Icons.event),
                  title: Text(date == null ? 'Pilih tanggal' : fmtD(date!)),
                  onTap: () async {
                    final selected = await showDatePicker(
                      context: ctx,
                      firstDate: DateTime.now(),
                      lastDate: DateTime.now().add(const Duration(days: 365)),
                      initialDate: DateTime.now(),
                    );
                    if (selected != null) set(() => date = selected);
                  },
                ),
                ListTile(
                  contentPadding: EdgeInsets.zero,
                  leading: const Icon(Icons.schedule),
                  title: Text(start == null ? 'Pilih jam mulai' : _jam(start!)),
                  onTap: () async {
                    final selected = await showTimePicker(
                      context: ctx,
                      initialTime: TimeOfDay.now(),
                    );
                    if (selected != null) set(() => start = selected);
                  },
                ),
                ListTile(
                  contentPadding: EdgeInsets.zero,
                  leading: const Icon(Icons.timer_outlined),
                  title: Text(end == null ? 'Pilih jam selesai' : _jam(end!)),
                  onTap: () async {
                    final selected = await showTimePicker(
                      context: ctx,
                      initialTime: start == null
                          ? const TimeOfDay(hour: 11, minute: 0)
                          : TimeOfDay(hour: (start!.hour + 1) % 24, minute: start!.minute),
                    );
                    if (selected != null) set(() => end = selected);
                  },
                ),
              ],
            ),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx), child: const Text('Batal')),
            FilledButton(
              onPressed: () async {
                if (topic.text.trim().isEmpty || date == null || start == null || end == null) {
                  toast(ctx, 'Lengkapi topik, tanggal, jam mulai, dan jam selesai.');
                  return;
                }
                if (end!.hour * 60 + end!.minute <= start!.hour * 60 + start!.minute) {
                  toast(ctx, 'Jam selesai harus setelah jam mulai.');
                  return;
                }

                final result = await app.ajukanJadwal(
                  tanggal: date!,
                  jamMulai: _jam(start!),
                  jamSelesai: _jam(end!),
                  lokasi: location.text.trim(),
                  topik: topic.text.trim(),
                );
                if (!ctx.mounted) return;
                if (result['success'] == true) {
                  Navigator.pop(ctx);
                  toast(c, 'Pengajuan jadwal berhasil dikirim ke dosen.');
                } else {
                  toast(ctx, result['message']?.toString() ?? 'Pengajuan gagal dikirim.');
                }
              },
              child: const Text('Ajukan'),
            ),
          ],
        ),
      ),
    );
    topic.dispose();
    location.dispose();
  }
}
