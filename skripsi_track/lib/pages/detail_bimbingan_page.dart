import 'package:flutter/material.dart';

import '../models/models.dart';
import '../state/app_state.dart';
import '../utils/helpers.dart';

class DetailBimbingan extends StatefulWidget {
  final Jadwal j;

  const DetailBimbingan(this.j, {super.key});

  @override
  State<DetailBimbingan> createState() => _DetailBimbinganState();
}

class _DetailBimbinganState extends State<DetailBimbingan> {
  late final cat = TextEditingController(text: widget.j.catatan);
  late final rev = TextEditingController(text: widget.j.revisi);

  @override
  void dispose() {
    cat.dispose();
    rev.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext c) {
    final j = widget.j;
    final edit = isDosen && j.status == 'Disetujui';

    return Scaffold(
      appBar: AppBar(title: const Text('Detail Bimbingan')),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Text(j.topik, style: Theme.of(c).textTheme.titleLarge),
          const SizedBox(height: 8),
          Row(children: [chip(j.status)]),
          if (j.nomorAntrean != '-')
            ListTile(
              leading: const Icon(Icons.confirmation_number_outlined),
              title: const Text('Nomor antrean'),
              subtitle: Text(j.nomorAntrean),
            ),
          ListTile(
            leading: const Icon(Icons.person),
            title: Text(j.mhs),
          ),
          ListTile(
            leading: const Icon(Icons.event),
            title: Text('${j.tgl} • ${j.jam}${j.jamSelesai.isNotEmpty ? '–${j.jamSelesai}' : ''}'),
          ),
          ListTile(
            leading: const Icon(Icons.place),
            title: Text(j.tempat),
          ),
          if (j.status == 'Ditolak' && (j.alasanPenolakan?.isNotEmpty ?? false))
            Card(
              child: ListTile(
                leading: const Icon(Icons.info_outline, color: Colors.red),
                title: const Text('Alasan penolakan'),
                subtitle: Text(j.alasanPenolakan!),
              ),
            ),
          head(c, 'Catatan dosen'),
          edit
              ? TextField(
                  controller: cat,
                  maxLines: 3,
                  decoration: const InputDecoration(
                    border: OutlineInputBorder(),
                  ),
                )
              : Text(j.catatan.isEmpty ? 'Belum ada catatan.' : j.catatan),
          head(c, 'Revisi yang perlu dilakukan'),
          edit
              ? TextField(
                  controller: rev,
                  maxLines: 4,
                  decoration: const InputDecoration(
                    border: OutlineInputBorder(),
                  ),
                )
              : Text(j.revisi.isEmpty ? '-' : j.revisi),
          if (edit)
            Padding(
              padding: const EdgeInsets.only(top: 16),
              child: FilledButton.icon(
                icon: const Icon(Icons.save),
                label: const Text('Simpan & tandai selesai'),
                onPressed: j.id == null
                    ? null
                    : () async {
                        final result = await app.completeJadwal(
                          j.id!,
                          cat.text,
                          rev.text,
                        );
                        if (!mounted) return;
                        if (result['success'] == true) {
                          Navigator.pop(c);
                          toast(c, 'Catatan bimbingan berhasil disimpan.');
                        } else {
                          toast(c, result['message']?.toString() ?? 'Gagal menyimpan catatan.');
                        }
                      },
              ),
            ),
        ],
      ),
    );
  }
}
