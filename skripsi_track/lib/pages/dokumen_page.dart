import 'dart:typed_data';

import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';

import '../models/models.dart';
import '../state/app_state.dart';
import '../utils/helpers.dart';
import 'dokumen_preview_page.dart';

Widget docTile(BuildContext c, Doc d, {bool review = false}) => Card(
      child: ListTile(
        leading: const Icon(Icons.description, color: Colors.redAccent),
        title: Text('${d.bab} • ${d.file}'),
        subtitle: Text(
          '${isDosen ? '${d.mhs} • ' : ''}${d.tgl}'
          '\nUkuran: ${formatUkuran(d.sizeBytes)}'
          '${d.catatan != null && d.catatan!.isNotEmpty ? '\nCatatan: ${d.catatan}' : ''}',
        ),
        isThreeLine: true,
        trailing: chip(d.st),
        onTap: () => isDosen ? reviewDoc(c, d) : downloadDoc(c, d),
      ),
    );

Future<void> downloadDoc(BuildContext c, Doc d) async {
  if (d.id == null) {
    toast(c, 'ID dokumen tidak tersedia.');
    return;
  }
  final response = await app.downloadDokumen(d.id!);
  if (!c.mounted) return;
  if (response['success'] != true) {
    toast(c, response['message']?.toString() ?? 'Gagal mengunduh dokumen.');
    return;
  }

  final bytes = response['bytes'];
  final savedPath = await FilePicker.saveFile(
    dialogTitle: 'Simpan dokumen skripsi',
    fileName: d.file,
    bytes: bytes as Uint8List,
  );
  if (!c.mounted) return;
  toast(c, savedPath == null ? 'Penyimpanan dibatalkan.' : 'Dokumen berhasil diunduh.');
}

Future<void> previewDoc(BuildContext c, Doc d) async {
  if (d.id == null) {
    toast(c, 'ID dokumen tidak tersedia.');
    return;
  }

  final response = await app.previewDokumen(d.id!);
  if (!c.mounted) return;
  if (response['success'] != true) {
    toast(c, response['message']?.toString() ?? 'Dokumen gagal dibuka.');
    return;
  }

  final bytes = response['bytes'];
  if (bytes is! Uint8List || bytes.isEmpty) {
    toast(c, 'Isi dokumen kosong atau tidak dapat dibaca.');
    return;
  }

  await Navigator.of(c).push(
    MaterialPageRoute<void>(
      builder: (_) => DokumenPreviewPage(fileName: d.file, bytes: bytes),
    ),
  );
}

Future<void> reviewDoc(BuildContext c, Doc d) async {
  if (d.id == null) {
    toast(c, 'ID dokumen tidak tersedia.');
    return;
  }

  final catatan = TextEditingController(text: d.catatan ?? '');
  var saving = false;
  final decision = await showDialog<String>(
    context: c,
    builder: (ctx) => StatefulBuilder(
      builder: (dialogContext, setDialogState) => AlertDialog(
        title: Text('Review ${d.bab} - ${d.mhs}'),
        content: SingleChildScrollView(
          child: Column(
            mainAxisSize: MainAxisSize.min,
            children: [
              ListTile(
                contentPadding: EdgeInsets.zero,
                leading: const Icon(Icons.description, color: Colors.redAccent),
                title: Text(d.file),
                subtitle: Text('Ukuran: ${formatUkuran(d.sizeBytes)}'),
                trailing: const Icon(Icons.visibility_outlined),
                onTap: saving ? null : () => previewDoc(dialogContext, d),
              ),
              Wrap(
                spacing: 8,
                runSpacing: 4,
                children: [
                  TextButton.icon(
                    onPressed: saving ? null : () => previewDoc(dialogContext, d),
                    icon: const Icon(Icons.menu_book_outlined),
                    label: const Text('Lihat isi dokumen'),
                  ),
                  TextButton.icon(
                    onPressed: saving ? null : () => downloadDoc(dialogContext, d),
                    icon: const Icon(Icons.download_outlined),
                    label: const Text('Unduh file asli'),
                  ),
                ],
              ),
              const SizedBox(height: 8),
              TextField(
                controller: catatan,
                maxLines: 3,
                decoration: const InputDecoration(
                  labelText: 'Catatan untuk mahasiswa',
                  border: OutlineInputBorder(),
                ),
              ),
            ],
          ),
        ),
        actions: [
          TextButton(
            onPressed: saving ? null : () => Navigator.pop(dialogContext),
            child: const Text('Batal'),
          ),
          TextButton(
            onPressed: saving
                ? null
                : () async {
                    if (catatan.text.trim().isEmpty) {
                      toast(dialogContext, 'Tuliskan alasan revisi terlebih dahulu.');
                      return;
                    }
                    setDialogState(() => saving = true);
                    final result = await app.reviewDokumen(d.id!, 'perlu_revisi', catatan.text);
                    if (!dialogContext.mounted) return;
                    if (result['success'] == true) {
                      // Tutup dialog terlebih dahulu. Pemanggilan loadData dilakukan
                      // setelah animasi penutupan selesai di bawah showDialog.
                      Navigator.pop(dialogContext, 'revision');
                    } else {
                      setDialogState(() => saving = false);
                      toast(dialogContext, result['message']?.toString() ?? 'Review gagal disimpan.');
                    }
                  },
            child: const Text('Minta Revisi', style: TextStyle(color: Colors.red)),
          ),
          FilledButton(
            onPressed: saving
                ? null
                : () async {
                    setDialogState(() => saving = true);
                    final result = await app.reviewDokumen(d.id!, 'disetujui', catatan.text);
                    if (!dialogContext.mounted) return;
                    if (result['success'] == true) {
                      Navigator.pop(dialogContext, 'approved');
                    } else {
                      setDialogState(() => saving = false);
                      toast(dialogContext, result['message']?.toString() ?? 'Review gagal disimpan.');
                    }
                  },
            child: saving
                ? const SizedBox.square(dimension: 16, child: CircularProgressIndicator(strokeWidth: 2))
                : const Text('Setujui'),
          ),
        ],
      ),
    ),
  );
  catatan.dispose();

  // showDialog selesai setelah route dialog ditutup. Baru setelah itu data
  // diambil ulang agar tidak ada pembaruan widget yang bertabrakan dengan
  // Navigator/Overlay milik dialog review.
  if (decision == null || !c.mounted) return;
  await app.loadData();
  if (!c.mounted) return;
  toast(
    c,
    decision == 'approved'
        ? 'Dokumen berhasil disetujui.'
        : 'Dokumen dikembalikan untuk revisi.',
  );
}

class DokumenPage extends StatelessWidget {
  const DokumenPage({super.key});

  @override
  Widget build(BuildContext c) {
    final docs = isDosen ? app.allDocs : app.me.docs;

    return Scaffold(
      floatingActionButton: isDosen
          ? null
          : FloatingActionButton.extended(
              onPressed: () => upload(c),
              icon: const Icon(Icons.upload_file),
              label: const Text('Upload'),
            ),
      body: ListView(
        padding: const EdgeInsets.all(16),
        children: [
          Text(
            isDosen ? 'Review Dokumen Skripsi' : 'Dokumen Skripsi Saya',
            style: Theme.of(c).textTheme.titleLarge,
          ),
          const SizedBox(height: 8),
          if (docs.isEmpty)
            const Center(
              child: Padding(
                padding: EdgeInsets.all(24),
                child: Text('Belum ada dokumen skripsi.'),
              ),
            )
          else
            ...docs.map((d) => docTile(c, d)),
          const SizedBox(height: 80),
        ],
      ),
    );
  }

  Future<void> upload(BuildContext c) async {
    final file = await FilePicker.pickFile(
      type: FileType.custom,
      allowedExtensions: ['pdf', 'docx'],
    );
    if (file == null || !c.mounted) return;

    final fileSize = file.lengthSync() ?? await file.length() ?? 0;
    if (fileSize > 10 * 1024 * 1024) {
      toast(c, 'Ukuran file maksimal 10 MB.');
      return;
    }
    final fileBytes = await file.readAsBytes();
    if (!c.mounted) return;

    String bab = 'Bab 1';
    final shouldUpload = await showDialog<bool>(
      context: c,
      builder: (ctx) => StatefulBuilder(
        builder: (ctx, setDialog) => AlertDialog(
          title: const Text('Unggah dokumen skripsi'),
          content: Column(
            mainAxisSize: MainAxisSize.min,
            crossAxisAlignment: CrossAxisAlignment.start,
            children: [
              DropdownButtonFormField<String>(
                initialValue: bab,
                decoration: const InputDecoration(
                  labelText: 'Pilih bab skripsi',
                  border: OutlineInputBorder(),
                ),
                items: [
                  for (var i = 1; i <= 5; i++)
                    DropdownMenuItem(value: 'Bab $i', child: Text('Bab $i')),
                ],
                onChanged: (value) {
                  if (value != null) setDialog(() => bab = value);
                },
              ),
              const SizedBox(height: 16),
              Text(file.name, style: const TextStyle(fontWeight: FontWeight.w600)),
              const SizedBox(height: 4),
              Text('Ukuran: ${formatUkuran(fileSize)}'),
              const SizedBox(height: 12),
              const Text('File akan disimpan ke server dan menunggu pemeriksaan dosen.'),
            ],
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(ctx, false), child: const Text('Batal')),
            FilledButton.icon(
              onPressed: () => Navigator.pop(ctx, true),
              icon: const Icon(Icons.upload_file),
              label: const Text('Unggah'),
            ),
          ],
        ),
      ),
    );

    if (shouldUpload != true || !c.mounted) return;
    final response = await app.uploadDokumen(bab, file.name, fileBytes);
    if (!c.mounted) return;
    toast(c, response['success'] == true
        ? 'Dokumen $bab berhasil diunggah.'
        : response['message']?.toString() ?? 'Unggah dokumen gagal.');
  }
}
