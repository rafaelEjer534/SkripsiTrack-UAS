import 'package:flutter/material.dart';
import '../models/models.dart';
import '../state/app_state.dart';
import '../utils/helpers.dart';

String _timeText(TimeOfDay value) =>
    '${value.hour.toString().padLeft(2, '0')}:${value.minute.toString().padLeft(2, '0')}';

String _dateText(DateTime value) =>
    '${value.year.toString().padLeft(4, '0')}-${value.month.toString().padLeft(2, '0')}-${value.day.toString().padLeft(2, '0')}';

Widget sidangCard(BuildContext c, Mhs m) {
  if (m.sidang == 'layak') {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const ListTile(
              contentPadding: EdgeInsets.zero,
              leading: Icon(Icons.verified_outlined, color: Colors.green),
              title: Text('Pengajuan sidang disetujui'),
              subtitle: Text(
                'Dosen telah menyetujui dan menjadwalkan sidang. Persetujuan ini bukan berarti mahasiswa sudah lulus sidang akhir.',
              ),
            ),
            if (m.infoSidang?.isNotEmpty == true)
              Text('Informasi sidang: ${m.infoSidang}'),
          ],
        ),
      ),
    );
  }

  if (!isDosen && app.submittingSidang) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(16),
        child: Row(
          children: [
            const SizedBox.square(
              dimension: 24,
              child: CircularProgressIndicator(strokeWidth: 2.5),
            ),
            const SizedBox(width: 14),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    'Mengirim pengajuan sidang...',
                    style: Theme.of(c).textTheme.titleMedium?.copyWith(
                          fontWeight: FontWeight.w700,
                        ),
                  ),
                  const SizedBox(height: 4),
                  const Text('Form pengajuan sudah ditutup. Mohon tunggu konfirmasi dari server.'),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  final sidangMessage = switch (m.sidang) {
    'menunggu_persetujuan' => 'Pengajuan sidang Anda sudah terkirim dan sekarang menunggu persetujuan dosen pembimbing. Anda tidak perlu mengirim pengajuan lagi.',
    'ditolak' => 'Pengajuan sidang ditolak. ${m.infoSidang ?? ''}'.trim(),
    'diajukan_ke_admin' => 'Pengajuan sidang sudah diteruskan ke admin kampus.',
    _ => null,
  };

  if (sidangMessage != null) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            ListTile(
              contentPadding: EdgeInsets.zero,
              leading: Icon(
                m.sidang == 'ditolak' ? Icons.info_outline : Icons.assignment_outlined,
                color: m.sidang == 'ditolak' ? Theme.of(c).colorScheme.error : Theme.of(c).colorScheme.primary,
              ),
              title: Text(
                m.sidang == 'menunggu_persetujuan'
                    ? 'Menunggu persetujuan dosen'
                    : 'Status pengajuan sidang',
              ),
              subtitle: Text(sidangMessage),
            ),
            if (isDosen && m.sidang == 'menunggu_persetujuan')
              Wrap(
                alignment: WrapAlignment.end,
                spacing: 8,
                runSpacing: 4,
                children: [
                  TextButton(
                    onPressed: () => _rejectSidang(c, m),
                    child: const Text('Tolak'),
                  ),
                  FilledButton.icon(
                    onPressed: () => _scheduleSidang(c, m),
                    icon: const Icon(Icons.calendar_month_outlined),
                    label: const Text('Setujui pengajuan'),
                  ),
                ],
              ),
            if (!isDosen && m.sidang == 'ditolak' && m.siap)
              Align(
                alignment: Alignment.centerRight,
                child: FilledButton.icon(
                  onPressed: () => _submitSidang(c),
                  icon: const Icon(Icons.refresh),
                  label: const Text('Ajukan kembali'),
                ),
              ),
          ],
        ),
      ),
    );
  }

  if (m.siap) {
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const ListTile(
              contentPadding: EdgeInsets.zero,
              leading: Icon(Icons.lock_open_outlined, color: Colors.green),
              title: Text('Anda siap mengajukan sidang skripsi'),
              subtitle: Text('Checklist dan dokumen Bab 1–5 telah disetujui dosen pembimbing. Silakan kirim pengajuan sidang.'),
            ),
            if (!isDosen)
              SizedBox(
                width: double.infinity,
                child: FilledButton.icon(
                  onPressed: () => _submitSidang(c),
                  icon: const Icon(Icons.school_outlined),
                  label: const Text('Ajukan sidang skripsi'),
                ),
              )
            else
              const Text('Mahasiswa memenuhi persyaratan dan dapat mengajukan sidang melalui akun mahasiswa.'),
          ],
        ),
      ),
    );
  }

  return Card(
    child: Padding(
      padding: const EdgeInsets.all(14),
      child: ListTile(
        contentPadding: EdgeInsets.zero,
        leading: const Icon(Icons.lock_outline, color: Colors.grey),
        title: const Text('Persyaratan Sidang'),
        subtitle: const Text(
          'Mahasiswa harus menyelesaikan seluruh checklist wajib dan memastikan dokumen Bab 1 sampai Bab 5 telah disetujui dosen.',
        ),
      ),
    ),
  );
}

Future<void> _submitSidang(BuildContext c) async {
  if (app.submittingSidang || app.me.sidang == 'menunggu_persetujuan') return;

  // Pengajuan sidang tidak meminta judul skripsi. Dialog ini hanya meminta
  // konfirmasi pengguna sebelum mengirim permintaan ke dosen pembimbing.
  final confirmed = await showDialog<bool>(
    context: c,
    builder: (dialogContext) => AlertDialog(
      title: const Text('Konfirmasi pengajuan sidang'),
      content: const Text(
        'Persyaratan sidang sudah terpenuhi. Kirim pengajuan kepada dosen pembimbing untuk mendapatkan persetujuan?',
      ),
      actions: [
        TextButton(
          onPressed: () => Navigator.pop(dialogContext, false),
          child: const Text('Batal'),
        ),
        FilledButton.icon(
          onPressed: () => Navigator.pop(dialogContext, true),
          icon: const Icon(Icons.send_outlined),
          label: const Text('Kirim pengajuan'),
        ),
      ],
    ),
  );

  if (!c.mounted || confirmed != true) return;

  final result = await app.ajukanSidang();
  if (!c.mounted) return;
  toast(
    c,
    result['success'] == true
        ? 'Pengajuan berhasil dikirim. Status sekarang menunggu persetujuan dosen.'
        : result['message']?.toString() ?? 'Pengajuan sidang gagal dikirim.',
  );
}

Future<void> _scheduleSidang(BuildContext c, Mhs m) async {
  final id = m.sidangApplicationId;
  if (id == null) {
    toast(c, 'ID pengajuan sidang tidak ditemukan. Muat ulang data.');
    return;
  }

  DateTime date = DateTime.now().add(const Duration(days: 1));
  TimeOfDay start = const TimeOfDay(hour: 9, minute: 0);
  TimeOfDay end = const TimeOfDay(hour: 10, minute: 0);
  String room = 'Ruang Sidang 1';
  final noteController = TextEditingController();

  await showDialog<void>(
    context: c,
    builder: (dialogContext) => StatefulBuilder(
      builder: (dialogContext, setDialog) => AlertDialog(
        title: const Text('Setujui dan jadwalkan sidang'),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              Text(m.nama, style: const TextStyle(fontWeight: FontWeight.w600)),
              const SizedBox(height: 12),
              ListTile(
                contentPadding: EdgeInsets.zero,
                leading: const Icon(Icons.calendar_month_outlined),
                title: const Text('Tanggal sidang'),
                subtitle: Text(fmtD(date)),
                onTap: () async {
                  final selected = await showDatePicker(
                    context: dialogContext,
                    initialDate: date,
                    firstDate: DateTime.now(),
                    lastDate: DateTime.now().add(const Duration(days: 365)),
                  );
                  if (selected != null) setDialog(() => date = selected);
                },
              ),
              Row(
                children: [
                  Expanded(
                    child: OutlinedButton.icon(
                      onPressed: () async {
                        final selected = await showTimePicker(context: dialogContext, initialTime: start);
                        if (selected != null) setDialog(() => start = selected);
                      },
                      icon: const Icon(Icons.schedule),
                      label: Text(_timeText(start)),
                    ),
                  ),
                  const SizedBox(width: 8),
                  Expanded(
                    child: OutlinedButton.icon(
                      onPressed: () async {
                        final selected = await showTimePicker(context: dialogContext, initialTime: end);
                        if (selected != null) setDialog(() => end = selected);
                      },
                      icon: const Icon(Icons.timer_outlined),
                      label: Text(_timeText(end)),
                    ),
                  ),
                ],
              ),
              const SizedBox(height: 12),
              DropdownButtonFormField<String>(
                initialValue: room,
                decoration: const InputDecoration(labelText: 'Ruangan sidang', border: OutlineInputBorder()),
                items: const [
                  DropdownMenuItem(value: 'Ruang Sidang 1', child: Text('Ruang Sidang 1')),
                  DropdownMenuItem(value: 'Ruang Sidang 2', child: Text('Ruang Sidang 2')),
                  DropdownMenuItem(value: 'Ruang Sidang 3', child: Text('Ruang Sidang 3')),
                ],
                onChanged: (value) => setDialog(() => room = value ?? 'Ruang Sidang 1'),
              ),
              const SizedBox(height: 12),
              TextField(
                controller: noteController,
                maxLines: 2,
                decoration: const InputDecoration(
                  labelText: 'Catatan dosen (opsional)',
                  border: OutlineInputBorder(),
                ),
              ),
              const SizedBox(height: 8),
              Text(
                'Mahasiswa pada ruangan dan waktu yang sama akan mendapat nomor antrean berdasarkan urutan pengajuan.',
                style: Theme.of(dialogContext).textTheme.bodySmall,
              ),
            ],
          ),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(dialogContext), child: const Text('Batal')),
          FilledButton(
            onPressed: () async {
              final startMinutes = start.hour * 60 + start.minute;
              final endMinutes = end.hour * 60 + end.minute;
              if (endMinutes <= startMinutes) {
                toast(dialogContext, 'Jam selesai harus setelah jam mulai.');
                return;
              }
              final result = await app.updateSidangStatus(
                id,
                status: 'disetujui',
                tanggal: _dateText(date),
                jamMulai: _timeText(start),
                jamSelesai: _timeText(end),
                ruangan: room,
                catatanDosen: noteController.text,
              );
              if (!dialogContext.mounted) return;
              if (result['success'] == true) {
                Navigator.pop(dialogContext);
                toast(c, 'Sidang berhasil dijadwalkan.');
              } else {
                toast(dialogContext, result['message']?.toString() ?? 'Jadwal sidang gagal disimpan.');
              }
            },
            child: const Text('Setujui & jadwalkan'),
          ),
        ],
      ),
    ),
  );
  noteController.dispose();
}

Future<void> _rejectSidang(BuildContext c, Mhs m) async {
  final id = m.sidangApplicationId;
  if (id == null) {
    toast(c, 'ID pengajuan sidang tidak ditemukan.');
    return;
  }
  final controller = TextEditingController();
  final reason = await showDialog<String>(
    context: c,
    builder: (dialogContext) => AlertDialog(
      title: const Text('Tolak pengajuan sidang'),
      content: TextField(
        controller: controller,
        autofocus: true,
        maxLines: 3,
        decoration: const InputDecoration(labelText: 'Alasan penolakan', border: OutlineInputBorder()),
      ),
      actions: [
        TextButton(onPressed: () => Navigator.pop(dialogContext), child: const Text('Batal')),
        FilledButton(onPressed: () => Navigator.pop(dialogContext, controller.text.trim()), child: const Text('Tolak pengajuan')),
      ],
    ),
  );
  controller.dispose();
  if (reason == null || !c.mounted) return;
  if (reason.isEmpty) {
    toast(c, 'Alasan penolakan wajib diisi.');
    return;
  }
  final result = await app.updateSidangStatus(id, status: 'ditolak', catatanDosen: reason);
  if (!c.mounted) return;
  toast(c, result['success'] == true ? 'Pengajuan sidang ditolak.' : result['message']?.toString() ?? 'Gagal menolak pengajuan.');
}

Widget progressBody(BuildContext c, Mhs m, bool editable) {
  return Column(
    crossAxisAlignment: CrossAxisAlignment.start,
    children: [
      LinearProgressIndicator(
        value: m.progressPersyaratanSidang,
        minHeight: 10,
        borderRadius: BorderRadius.circular(8),
      ),
      const SizedBox(height: 6),
      Text('${(m.progressPersyaratanSidang * 100).round()}% persyaratan sidang terpenuhi'),
      Text(
        'Checklist wajib: ${(m.progress * 100).round()}% • Dokumen Bab 1–5 dihitung setelah disetujui dosen.',
        style: Theme.of(c).textTheme.bodySmall,
      ),
      sidangCard(c, m),
      head(c, 'Checklist progress skripsi'),
      if (!isDosen)
        Padding(
          padding: const EdgeInsets.only(bottom: 6),
          child: Text(
            'Checklist hanya dapat diubah dan diverifikasi oleh dosen pembimbing.',
            style: Theme.of(c).textTheme.bodySmall,
          ),
        ),
      ...m.tasks.map(
        (task) => CheckboxListTile(
          dense: true,
          contentPadding: EdgeInsets.zero,
          title: Text(task.nama),
          subtitle: app.isTaskUpdating(task.id)
              ? const Text('Menyimpan perubahan...')
              : (task.status == 'selesai' ? const Text('Telah diverifikasi dosen') : null),
          value: task.done,
          secondary: app.isTaskUpdating(task.id)
              ? const SizedBox.square(dimension: 20, child: CircularProgressIndicator(strokeWidth: 2))
              : null,
          onChanged: editable && isDosen && !app.isTaskUpdating(task.id)
              ? (value) async {
                  final result = await app.updateTask(task, value ?? false);
                  if (!c.mounted) return;
                  if (result['success'] != true) {
                    toast(c, result['message']?.toString() ?? 'Checklist gagal diperbarui.');
                  }
                }
              : null,
        ),
      ),
    ],
  );
}

class ProgressPage extends StatelessWidget {
  const ProgressPage({super.key});

  @override
  Widget build(BuildContext c) => ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Text('Progress Skripsi', style: Theme.of(c).textTheme.titleLarge),
          const SizedBox(height: 8),
          progressBody(c, app.me, false),
          head(c, 'Riwayat aktivitas sesi ini'),
          ...app.logs.map(
            (item) => ListTile(
              dense: true,
              leading: Icon(item.icon),
              title: Text(item.teks),
              subtitle: Text(item.waktu),
            ),
          ),
        ],
      );
}
