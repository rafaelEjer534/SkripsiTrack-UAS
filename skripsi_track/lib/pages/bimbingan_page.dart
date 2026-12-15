import 'dart:typed_data';
import 'package:file_picker/file_picker.dart';
import 'package:flutter/material.dart';
import '../models/models.dart';
import '../state/app_state.dart';
import '../services/api_service.dart' show ApiUploadAttachment;
import '../utils/helpers.dart';
import 'detail_bimbingan_page.dart';
import 'dokumen_page.dart' show downloadDoc, reviewDoc;

String _timeText(TimeOfDay value) =>
    '${value.hour.toString().padLeft(2, '0')}:${value.minute.toString().padLeft(2, '0')}';

class BimbinganPage extends StatefulWidget {
  const BimbinganPage({super.key});

  @override
  State<BimbinganPage> createState() => _BimbinganPageState();
}

class _BimbinganPageState extends State<BimbinganPage> {
  String _selectedRoom = 'Ruang Bimbingan 1';
  final _noteController = TextEditingController();

  DateTime? _selectedDate;
  TimeOfDay? _startTime;
  TimeOfDay? _endTime;
  final Set<String> _selectedChapters = <String>{};
  final Map<String, String> _chapterFileNames = <String, String>{};
  final Map<String, Uint8List> _chapterFileBytes = <String, Uint8List>{};
  bool _submittingSchedule = false;
  final Set<int> _processingSchedules = <int>{};

  @override
  void dispose() {
    _noteController.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return RefreshIndicator(
      onRefresh: app.loadData,
      child: ListView(
        padding: const EdgeInsets.fromLTRB(16, 16, 16, 32),
        children: [
          Center(
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 1100),
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.stretch,
                children: [
                  _pageHeader(context),
                  const SizedBox(height: 18),
                  if (isDosen) ..._lecturerContent(context) else ..._studentContent(context),
                ],
              ),
            ),
          ),
        ],
      ),
    );
  }

  Widget _pageHeader(BuildContext context) {
    final theme = Theme.of(context);
    return Card(
      elevation: 0,
      color: theme.colorScheme.primaryContainer,
      child: Padding(
        padding: const EdgeInsets.all(20),
        child: Row(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            CircleAvatar(
              radius: 26,
              backgroundColor: theme.colorScheme.primary,
              foregroundColor: theme.colorScheme.onPrimary,
              child: Icon(isDosen ? Icons.co_present : Icons.menu_book, size: 27),
            ),
            const SizedBox(width: 14),
            Expanded(
              child: Column(
                crossAxisAlignment: CrossAxisAlignment.start,
                children: [
                  Text(
                    isDosen ? 'Ruang Bimbingan' : 'Bimbingan Skripsi',
                    style: theme.textTheme.titleLarge?.copyWith(fontWeight: FontWeight.bold),
                  ),
                  const SizedBox(height: 4),
                  Text(
                    isDosen
                        ? 'Kelola permintaan jadwal, pantau pertemuan, dan periksa berkas skripsi mahasiswa bimbingan.'
                        : 'Ajukan waktu konsultasi, unggah perkembangan skripsi, dan pantau tanggapan dosen dalam satu tempat.',
                  ),
                ],
              ),
            ),
          ],
        ),
      ),
    );
  }

  List<Widget> _studentContent(BuildContext context) {
    final schedules = app.jadwal
        .where((item) => item.mahasiswaId == app.me.id)
        .toList()
      ..sort((a, b) => b.waktuAjukan.compareTo(a.waktuAjukan));
    final documents = app.me.docs.toList()
      ..sort((a, b) => (b.uploadedAt ?? DateTime(1970)).compareTo(a.uploadedAt ?? DateTime(1970)));
    final activeSchedules = schedules
        .where((item) => item.status == 'Diajukan' || item.status == 'Disetujui')
        .toList();
    final Jadwal? activeSchedule = activeSchedules.isEmpty ? null : activeSchedules.first;

    return [
      _studentWorkflowCard(context, activeSchedule),
      const SizedBox(height: 22),
      _sectionTitle(
        context,
        'Riwayat jadwal bimbingan',
        'Pantau pengajuan, persetujuan, dan hasil pertemuan.',
        trailing: _countPill(context, schedules.length, 'jadwal'),
      ),
      const SizedBox(height: 8),
      if (schedules.isEmpty)
        const _EmptyPanel(
          icon: Icons.event_available_outlined,
          title: 'Belum ada jadwal bimbingan',
          description: 'Isi formulir pengajuan di atas untuk mengatur konsultasi pertama Anda.',
        )
      else
        ...schedules.map((item) => _studentScheduleCard(context, item)),
      const SizedBox(height: 20),
      _sectionTitle(
        context,
        'Dokumen skripsi',
        'Setiap unggahan akan masuk ke antrean pemeriksaan dosen.',
        trailing: _countPill(context, documents.length, 'berkas'),
      ),
      const SizedBox(height: 8),
      if (documents.isEmpty)
        const _EmptyPanel(
          icon: Icons.cloud_upload_outlined,
          title: 'Belum ada berkas diunggah',
          description: 'Pilih bab dan berkas PDF atau DOCX pada bagian unggah di atas.',
        )
      else
        ...documents.map((item) => _studentDocumentCard(context, item)),
    ];
  }

  List<Widget> _lecturerContent(BuildContext context) {
    final schedules = app.jadwal.toList()
      ..sort((a, b) {
        final pendingCompare = (a.status == 'Diajukan' ? 0 : 1)
            .compareTo(b.status == 'Diajukan' ? 0 : 1);
        if (pendingCompare != 0) return pendingCompare;
        final submittedCompare = a.waktuAjukan.compareTo(b.waktuAjukan);
        if (submittedCompare != 0) return submittedCompare;
        return (a.id ?? 0).compareTo(b.id ?? 0);
      });
    final documents = app.allDocs.toList()
      ..sort((a, b) => (b.uploadedAt ?? DateTime(1970)).compareTo(a.uploadedAt ?? DateTime(1970)));
    final pendingSchedules = schedules.where((item) => item.status == 'Diajukan').length;
    final pendingDocuments = documents
        .where((item) => item.st == 'Menunggu' || item.st == 'Diperiksa')
        .length;

    return [
      Row(
        children: [
          Expanded(child: _metricCard(context, Icons.event_note, '$pendingSchedules', 'Jadwal menunggu')),
          const SizedBox(width: 10),
          Expanded(child: _metricCard(context, Icons.description_outlined, '$pendingDocuments', 'Berkas perlu review')),
          const SizedBox(width: 10),
          Expanded(child: _metricCard(context, Icons.groups_outlined, '${app.list.length}', 'Mahasiswa')),
        ],
      ),
      const SizedBox(height: 22),
      _sectionTitle(
        context,
        'Permintaan jadwal bimbingan',
        'Setujui waktu yang tersedia atau tolak dengan alasan yang jelas.',
        trailing: _countPill(context, pendingSchedules, 'menunggu'),
      ),
      const SizedBox(height: 8),
      if (schedules.isEmpty)
        const _EmptyPanel(
          icon: Icons.event_busy_outlined,
          title: 'Belum ada permintaan jadwal',
          description: 'Permintaan dari mahasiswa bimbingan akan muncul di sini.',
        )
      else
        ...schedules.map((item) => _lecturerScheduleCard(context, item)),
      const SizedBox(height: 20),
      _sectionTitle(
        context,
        'Berkas skripsi mahasiswa',
        'Unduh, periksa, setujui, atau kembalikan berkas untuk revisi.',
        trailing: _countPill(context, documents.length, 'berkas'),
      ),
      const SizedBox(height: 8),
      if (documents.isEmpty)
        const _EmptyPanel(
          icon: Icons.folder_open_outlined,
          title: 'Belum ada berkas masuk',
          description: 'Dokumen yang diunggah mahasiswa bimbingan akan tampil di sini.',
        )
      else
        ...documents.map((item) => _lecturerDocumentCard(context, item)),
    ];
  }

  Widget _studentWorkflowCard(BuildContext context, Jadwal? activeSchedule) {
    final theme = Theme.of(context);
    const chapters = <Map<String, String>>[
      {'value': 'Bab 1', 'title': 'Bab 1 – Pendahuluan'},
      {'value': 'Bab 2', 'title': 'Bab 2 – Tinjauan Pustaka'},
      {'value': 'Bab 3', 'title': 'Bab 3 – Metodologi Penelitian'},
      {'value': 'Bab 4', 'title': 'Bab 4 – Hasil dan Pembahasan'},
      {'value': 'Bab 5', 'title': 'Bab 5 – Penutup'},
    ];

    return Card(
      clipBehavior: Clip.antiAlias,
      child: Padding(
        padding: const EdgeInsets.all(18),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              children: [
                CircleAvatar(
                  backgroundColor: theme.colorScheme.primaryContainer,
                  foregroundColor: theme.colorScheme.primary,
                  child: const Icon(Icons.event_note_outlined),
                ),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(
                        activeSchedule == null ? 'Ajukan bimbingan & dokumen' : 'Unggah dokumen bimbingan',
                        style: theme.textTheme.titleMedium?.copyWith(fontWeight: FontWeight.bold),
                      ),
                      Text(
                        activeSchedule == null
                            ? 'Pilih waktu konsultasi, bab yang dibahas, dan lampirkan berkasnya.'
                            : 'Jadwal aktif sudah tersedia. Anda cukup memilih bab dan mengunggah dokumen tambahan.',
                        style: theme.textTheme.bodySmall,
                      ),
                    ],
                  ),
                ),
              ],
            ),
            const SizedBox(height: 18),
            if (activeSchedule == null) ...[
              Text('Jadwal konsultasi', style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w600)),
              const SizedBox(height: 8),
              _selectionTile(
                context,
                icon: Icons.calendar_month_outlined,
                label: 'Tanggal',
                value: _selectedDate == null ? 'Pilih tanggal bimbingan' : fmtD(_selectedDate!),
                onTap: _pickDate,
              ),
              const SizedBox(height: 4),
              _selectionTile(
                context,
                icon: Icons.schedule_outlined,
                label: 'Jam bimbingan',
                value: _startTime == null || _endTime == null
                    ? 'Pilih jam mulai dan selesai'
                    : '${_timeText(_startTime!)} – ${_timeText(_endTime!)}',
                onTap: _pickTimes,
              ),
              const SizedBox(height: 6),
              DropdownButtonFormField<String>(
                initialValue: _selectedRoom,
                decoration: const InputDecoration(
                  labelText: 'Ruang bimbingan',
                  prefixIcon: Icon(Icons.meeting_room_outlined),
                  border: OutlineInputBorder(),
                ),
                items: const [
                  DropdownMenuItem(value: 'Ruang Bimbingan 1', child: Text('Ruang Bimbingan 1')),
                  DropdownMenuItem(value: 'Ruang Bimbingan 2', child: Text('Ruang Bimbingan 2')),
                  DropdownMenuItem(value: 'Ruang Bimbingan 3', child: Text('Ruang Bimbingan 3')),
                ],
                onChanged: _submittingSchedule
                    ? null
                    : (value) => setState(() => _selectedRoom = value ?? 'Ruang Bimbingan 1'),
              ),
            ] else ...[
              _activeScheduleBanner(context, activeSchedule),
            ],
            const SizedBox(height: 18),
            Row(
              children: [
                Expanded(
                  child: Text(
                    'Bab yang akan dibimbing',
                    style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w600),
                  ),
                ),
                Chip(
                  visualDensity: VisualDensity.compact,
                  label: Text('${_selectedChapters.length}/5 dipilih'),
                  avatar: const Icon(Icons.checklist_rounded, size: 17),
                ),
              ],
            ),
            const SizedBox(height: 4),
            Text(
              'Anda bisa memilih lebih dari satu bab. Setiap bab yang dipilih harus memiliki satu lampiran PDF atau DOCX (maksimal 10 MB).',
              style: theme.textTheme.bodySmall,
            ),
            const SizedBox(height: 8),
            ...chapters.map((chapter) {
              final value = chapter['value']!;
              final selected = _selectedChapters.contains(value);
              final fileName = _chapterFileNames[value];
              return Container(
                margin: const EdgeInsets.only(bottom: 9),
                padding: const EdgeInsets.fromLTRB(10, 8, 10, 10),
                decoration: BoxDecoration(
                  border: Border.all(
                    color: selected ? theme.colorScheme.primary : theme.colorScheme.outlineVariant,
                    width: selected ? 1.3 : 1,
                  ),
                  borderRadius: BorderRadius.circular(14),
                  color: selected ? theme.colorScheme.primaryContainer.withValues(alpha: .22) : theme.colorScheme.surface,
                ),
                child: Column(
                  children: [
                    Row(
                      children: [
                        Checkbox(
                          value: selected,
                          onChanged: _submittingSchedule
                              ? null
                              : (checked) => setState(() {
                                    if (checked == true) {
                                      _selectedChapters.add(value);
                                    } else {
                                      _selectedChapters.remove(value);
                                      _chapterFileNames.remove(value);
                                      _chapterFileBytes.remove(value);
                                    }
                                  }),
                        ),
                        Expanded(
                          child: Text(
                            chapter['title']!,
                            style: theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w600),
                          ),
                        ),
                        if (selected)
                          Icon(Icons.check_circle, color: theme.colorScheme.primary, size: 19),
                      ],
                    ),
                    if (selected) ...[
                      const SizedBox(height: 4),
                      Row(
                        children: [
                          Expanded(
                            child: Row(
                              children: [
                                Icon(
                                  fileName == null ? Icons.upload_file_outlined : Icons.description_outlined,
                                  size: 18,
                                  color: fileName == null ? theme.colorScheme.onSurfaceVariant : theme.colorScheme.primary,
                                ),
                                const SizedBox(width: 8),
                                Expanded(
                                  child: Text(
                                    fileName == null
                                        ? 'Belum ada dokumen dipilih'
                                        : '$fileName • ${formatUkuran(_chapterFileBytes[value]?.length)}',
                                    style: theme.textTheme.bodySmall?.copyWith(
                                      color: fileName == null ? theme.colorScheme.onSurfaceVariant : theme.colorScheme.primary,
                                    ),
                                    maxLines: 2,
                                    overflow: TextOverflow.ellipsis,
                                  ),
                                ),
                              ],
                            ),
                          ),
                          const SizedBox(width: 8),
                          OutlinedButton.icon(
                            onPressed: _submittingSchedule ? null : () => _chooseFileForChapter(value),
                            icon: Icon(fileName == null ? Icons.attach_file : Icons.sync),
                            label: Text(fileName == null ? 'Pilih file' : 'Ganti'),
                          ),
                        ],
                      ),
                    ] else
                      Padding(
                        padding: const EdgeInsets.only(left: 12, bottom: 2),
                        child: Align(
                          alignment: Alignment.centerLeft,
                          child: Text('Centang untuk menambahkan bab ini.', style: theme.textTheme.bodySmall),
                        ),
                      ),
                  ],
                ),
              );
            }),
            if (activeSchedule == null) ...[
              const SizedBox(height: 8),
              TextField(
                controller: _noteController,
                maxLines: 2,
                enabled: !_submittingSchedule,
                decoration: const InputDecoration(
                  labelText: 'Catatan untuk dosen (opsional)',
                  hintText: 'Tuliskan konteks atau pertanyaan yang ingin dibahas.',
                  prefixIcon: Icon(Icons.sticky_note_2_outlined),
                  border: OutlineInputBorder(),
                ),
              ),
            ],
            const SizedBox(height: 14),
            SizedBox(
              width: double.infinity,
              child: FilledButton.icon(
                onPressed: _submittingSchedule ? null : () => _submitSchedule(activeSchedule),
                icon: _submittingSchedule
                    ? const SizedBox.square(dimension: 18, child: CircularProgressIndicator(strokeWidth: 2))
                    : Icon(activeSchedule == null ? Icons.send_outlined : Icons.cloud_upload_outlined),
                label: Text(
                  _submittingSchedule
                      ? 'Mengirim dokumen...'
                      : activeSchedule == null
                          ? 'Ajukan jadwal & dokumen'
                          : 'Unggah dokumen ke jadwal aktif',
                ),
              ),
            ),
          ],
        ),
      ),
    );
  }

  Widget _selectionTile(BuildContext context, {required IconData icon, required String label, required String value, required VoidCallback onTap}) {
    return Padding(
      padding: const EdgeInsets.only(bottom: 8),
      child: InkWell(
        onTap: onTap,
        borderRadius: BorderRadius.circular(12),
        child: InputDecorator(
          decoration: InputDecoration(labelText: label, prefixIcon: Icon(icon), border: const OutlineInputBorder()),
          child: Row(children: [Expanded(child: Text(value)), const Icon(Icons.arrow_drop_down)]),
        ),
      ),
    );
  }

  Widget _sectionTitle(BuildContext context, String title, String subtitle, {Widget? trailing}) {
    return Row(
      crossAxisAlignment: CrossAxisAlignment.start,
      children: [
        Expanded(child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [Text(title, style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.bold)), const SizedBox(height: 2), Text(subtitle, style: Theme.of(context).textTheme.bodySmall)])),
        if (trailing != null) ...[const SizedBox(width: 8), trailing],
      ],
    );
  }

  Widget _countPill(BuildContext context, int count, String label) {
    return Chip(label: Text('$count $label'), visualDensity: VisualDensity.compact, side: BorderSide.none);
  }

  Widget _metricCard(BuildContext context, IconData icon, String value, String label) {
    return Card(
      elevation: 0,
      child: Padding(
        padding: const EdgeInsets.symmetric(vertical: 14, horizontal: 6),
        child: Column(children: [Icon(icon, color: Theme.of(context).colorScheme.primary), const SizedBox(height: 6), Text(value, style: Theme.of(context).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.bold)), Text(label, textAlign: TextAlign.center, style: Theme.of(context).textTheme.labelSmall)]),
      ),
    );
  }

  Widget _studentScheduleCard(BuildContext context, Jadwal item) {
    return Card(
      child: InkWell(
        borderRadius: BorderRadius.circular(12),
        onTap: () => Navigator.push(context, MaterialPageRoute(builder: (_) => DetailBimbingan(item))),
        child: Padding(
          padding: const EdgeInsets.all(14),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [Expanded(child: Text(item.topik, style: const TextStyle(fontWeight: FontWeight.w600))), chip(item.status)]),
            const SizedBox(height: 8),
            _infoLine(Icons.calendar_today_outlined, '${item.tgl} • ${item.jam}${item.jamSelesai.isNotEmpty ? '–${item.jamSelesai}' : ''}'),
            _infoLine(Icons.location_on_outlined, item.tempat),
            if (item.nomorAntrean != '-') _infoLine(Icons.confirmation_number_outlined, 'Nomor antrean ${item.nomorAntrean}'),
            if (item.alasanPenolakan?.isNotEmpty == true) ...[
              const SizedBox(height: 8),
              Text('Alasan penolakan: ${item.alasanPenolakan}', style: TextStyle(color: Theme.of(context).colorScheme.error)),
            ],
            const Align(alignment: Alignment.centerRight, child: Text('Lihat detail  ›', style: TextStyle(fontSize: 12))),
          ]),
        ),
      ),
    );
  }

  Widget _lecturerScheduleCard(BuildContext context, Jadwal item) {
    final canRespond = item.status == 'Diajukan' && item.id != null;
    final busy = item.id != null &&
        (_processingSchedules.contains(item.id) || app.updatingScheduleIds.contains(item.id));
    return Card(
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
          Row(children: [Expanded(child: Text(item.mhs.isEmpty ? 'Mahasiswa' : item.mhs, style: const TextStyle(fontWeight: FontWeight.w600))), chip(item.status)]),
          const SizedBox(height: 6),
          Text(item.topik),
          const SizedBox(height: 8),
          _infoLine(Icons.calendar_today_outlined, '${item.tgl} • ${item.jam}${item.jamSelesai.isNotEmpty ? '–${item.jamSelesai}' : ''}'),
          _infoLine(Icons.location_on_outlined, item.tempat),
          if (item.nomorAntrean != '-') _infoLine(Icons.confirmation_number_outlined, 'Nomor antrean ${item.nomorAntrean}'),
          if (item.catatanMahasiswa.trim().isNotEmpty) _infoLine(Icons.sticky_note_2_outlined, 'Catatan mahasiswa: ${item.catatanMahasiswa}'),
          if (item.documents.isNotEmpty) ...[
            const SizedBox(height: 10),
            Text('Dokumen yang dilampirkan', style: Theme.of(context).textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w600)),
            const SizedBox(height: 4),
            ...item.documents.map(
              (document) => ListTile(
                dense: true,
                contentPadding: EdgeInsets.zero,
                leading: const Icon(Icons.description_outlined),
                title: Text(document.bab),
                subtitle: Text('${document.file} • ${formatUkuran(document.sizeBytes)}'),
                trailing: chip(document.st),
                onTap: () => reviewDoc(context, document),
              ),
            ),
          ],
          if (canRespond) ...[
            const SizedBox(height: 10),
            Row(mainAxisAlignment: MainAxisAlignment.end, children: [
              TextButton(onPressed: busy ? null : () => _respondSchedule(context, item, approve: false), child: const Text('Tolak')),
              const SizedBox(width: 8),
              FilledButton.icon(
                onPressed: busy ? null : () => _respondSchedule(context, item, approve: true),
                icon: busy
                    ? const SizedBox.square(
                        dimension: 16,
                        child: CircularProgressIndicator(strokeWidth: 2),
                      )
                    : const Icon(Icons.check, size: 18),
                label: Text(busy ? 'Memproses...' : 'Setujui'),
              ),
            ]),
          ] else ...[
            const SizedBox(height: 8),
            Align(alignment: Alignment.centerRight, child: TextButton(onPressed: () => Navigator.push(context, MaterialPageRoute(builder: (_) => DetailBimbingan(item))), child: const Text('Buka detail bimbingan'))),
          ],
        ]),
      ),
    );
  }

  Widget _studentDocumentCard(BuildContext context, Doc item) {
    return Card(
      child: ListTile(
        contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
        leading: const CircleAvatar(child: Icon(Icons.description_outlined)),
        title: Text('${item.bab} • ${item.file}', maxLines: 2, overflow: TextOverflow.ellipsis),
        subtitle: Text('${item.tgl} • ${formatUkuran(item.sizeBytes)}${item.catatan?.isNotEmpty == true ? '\nCatatan dosen: ${item.catatan}' : ''}'),
        isThreeLine: true,
        trailing: chip(item.st),
        onTap: () => downloadDoc(context, item),
      ),
    );
  }

  Widget _lecturerDocumentCard(BuildContext context, Doc item) {
    return Card(
      child: ListTile(
        contentPadding: const EdgeInsets.symmetric(horizontal: 14, vertical: 6),
        leading: const CircleAvatar(child: Icon(Icons.picture_as_pdf_outlined)),
        title: Text('${item.mhs} • ${item.bab}', maxLines: 1, overflow: TextOverflow.ellipsis),
        subtitle: Text('${item.file}\n${item.tgl} • ${formatUkuran(item.sizeBytes)}'),
        isThreeLine: true,
        trailing: chip(item.st),
        onTap: () => reviewDoc(context, item),
      ),
    );
  }

  Widget _infoLine(IconData icon, String text) {
    return Padding(
      padding: const EdgeInsets.only(top: 3),
      child: Row(crossAxisAlignment: CrossAxisAlignment.start, children: [Icon(icon, size: 17), const SizedBox(width: 8), Expanded(child: Text(text))]),
    );
  }

  Future<void> _pickDate() async {
    final now = DateTime.now();
    final selected = await showDatePicker(
      context: context,
      initialDate: _selectedDate != null && !_selectedDate!.isBefore(DateTime(now.year, now.month, now.day)) ? _selectedDate! : DateTime(now.year, now.month, now.day),
      firstDate: DateTime(now.year, now.month, now.day),
      lastDate: now.add(const Duration(days: 365)),
    );
    if (selected != null && mounted) setState(() => _selectedDate = selected);
  }

  Future<void> _pickTimes() async {
    final start = await showTimePicker(context: context, initialTime: _startTime ?? TimeOfDay.now());
    if (start == null || !mounted) return;
    final end = await showTimePicker(
      context: context,
      initialTime: _endTime ?? TimeOfDay(hour: (start.hour + 1) % 24, minute: start.minute),
    );
    if (end == null || !mounted) return;
    setState(() { _startTime = start; _endTime = end; });
  }

  Future<void> _submitSchedule(Jadwal? activeSchedule) async {
    if (_selectedChapters.isEmpty) {
      toast(context, 'Pilih minimal satu bab yang akan diunggah.');
      return;
    }

    final missingFiles = _selectedChapters.where((chapter) => !_chapterFileBytes.containsKey(chapter)).toList();
    if (missingFiles.isNotEmpty) {
      toast(context, 'Lampirkan dokumen untuk ${missingFiles.join(', ')} terlebih dahulu.');
      return;
    }

    final attachments = _selectedChapters.toList()
      ..sort((a, b) => int.parse(a.substring(4)).compareTo(int.parse(b.substring(4))));
    final payload = attachments.map((chapter) => ApiUploadAttachment(
      chapter: chapter,
      fileName: _chapterFileNames[chapter]!,
      bytes: _chapterFileBytes[chapter]!,
    )).toList();

    if (activeSchedule == null) {
      final date = _selectedDate;
      final start = _startTime;
      final end = _endTime;
      if (date == null || start == null || end == null) {
        toast(context, 'Pilih tanggal, jam mulai, dan jam selesai bimbingan.');
        return;
      }

      final startMinute = start.hour * 60 + start.minute;
      final endMinute = end.hour * 60 + end.minute;
      if (endMinute <= startMinute) {
        toast(context, 'Jam selesai harus setelah jam mulai pada hari yang sama.');
        return;
      }
      final now = DateTime.now();
      final selectedDay = DateTime(date.year, date.month, date.day);
      final today = DateTime(now.year, now.month, now.day);
      if (selectedDay.isAtSameMomentAs(today) && startMinute <= now.hour * 60 + now.minute) {
        toast(context, 'Jam mulai harus lebih besar dari waktu sekarang.');
        return;
      }
    } else if (activeSchedule.id == null) {
      toast(context, 'ID jadwal aktif tidak ditemukan. Muat ulang halaman terlebih dahulu.');
      return;
    }

    setState(() => _submittingSchedule = true);
    Map<String, dynamic> result;
    try {
      if (activeSchedule != null) {
        result = await app.unggahDokumenTambahan(
          jadwalId: activeSchedule.id!,
          attachments: payload,
        );
      } else {
        result = await app.ajukanJadwalDenganDokumen(
          tanggal: _selectedDate!,
          jamMulai: _timeText(_startTime!),
          jamSelesai: _timeText(_endTime!),
          lokasi: _selectedRoom,
          attachments: payload,
          catatanMahasiswa: _noteController.text.trim(),
        );
      }
    } catch (error) {
      result = {'success': false, 'message': 'Terjadi kesalahan saat mengirim dokumen: $error'};
    } finally {
      if (mounted) setState(() => _submittingSchedule = false);
    }

    if (!mounted) return;
    if (result['success'] == true) {
      _noteController.clear();
      setState(() {
        if (activeSchedule == null) {
          _selectedDate = null;
          _startTime = null;
          _endTime = null;
        }
        _selectedChapters.clear();
        _chapterFileNames.clear();
        _chapterFileBytes.clear();
      });
      toast(
        context,
        activeSchedule == null
            ? 'Jadwal dan ${payload.length} dokumen berhasil diajukan ke dosen.'
            : '${payload.length} dokumen berhasil diunggah ke jadwal aktif.',
      );
    } else {
      toast(context, result['message']?.toString() ?? 'Pengajuan gagal dikirim.');
    }
  }

  Widget _activeScheduleBanner(BuildContext context, Jadwal schedule) {
    final theme = Theme.of(context);
    final approved = schedule.status == 'Disetujui';
    return Container(
      width: double.infinity,
      padding: const EdgeInsets.all(14),
      decoration: BoxDecoration(
        color: approved ? const Color(0xFFEAF6EF) : const Color(0xFFFFF5E5),
        borderRadius: BorderRadius.circular(14),
        border: Border.all(color: approved ? const Color(0xFFB7DEC5) : const Color(0xFFF0D7A9)),
      ),
      child: Column(
        crossAxisAlignment: CrossAxisAlignment.start,
        children: [
          Row(
            children: [
              Icon(Icons.event_available_outlined, color: approved ? const Color(0xFF247447) : const Color(0xFF93620A)),
              const SizedBox(width: 8),
              Expanded(child: Text('Jadwal aktif Anda', style: theme.textTheme.titleSmall?.copyWith(fontWeight: FontWeight.w700))),
              chip(schedule.status),
            ],
          ),
          const SizedBox(height: 8),
          Text(schedule.topik, style: theme.textTheme.bodyMedium?.copyWith(fontWeight: FontWeight.w600)),
          const SizedBox(height: 5),
          _infoLine(Icons.calendar_today_outlined, '${schedule.tgl} • ${schedule.jam}${schedule.jamSelesai.isNotEmpty ? '–${schedule.jamSelesai}' : ''}'),
          _infoLine(Icons.meeting_room_outlined, schedule.tempat),
          if (schedule.nomorAntrean != '-')
            _infoLine(Icons.confirmation_number_outlined, 'Nomor antrean ${schedule.nomorAntrean}'),
          const SizedBox(height: 7),
          Text(
            'Unggah dokumen di bawah ini untuk menambah atau memperbarui berkas pada jadwal tersebut. Anda tidak perlu mengajukan jadwal baru.',
            style: theme.textTheme.bodySmall,
          ),
        ],
      ),
    );
  }

  Future<void> _chooseFileForChapter(String chapter) async {
    try {
      final file = await FilePicker.pickFile(
        type: FileType.custom,
        allowedExtensions: const ['pdf', 'docx'],
      );
      if (file == null || !mounted) return;
      final extension = (file.extension ?? file.name.split('.').last).toLowerCase();
      if (extension != 'pdf' && extension != 'docx') {
        toast(context, 'Format file harus PDF atau DOCX.');
        return;
      }
      final size = file.lengthSync() ?? await file.length() ?? 0;
      if (size <= 0) {
        toast(context, 'File kosong atau tidak dapat dibaca.');
        return;
      }
      if (size > 10 * 1024 * 1024) {
        toast(context, 'Ukuran file maksimal 10 MB per dokumen.');
        return;
      }
      final bytes = await file.readAsBytes();
      if (!mounted) return;
      if (bytes.isEmpty) {
        toast(context, 'Isi file tidak dapat dibaca. Silakan pilih file lain.');
        return;
      }
      setState(() {
        _chapterFileNames[chapter] = file.name;
        _chapterFileBytes[chapter] = bytes;
      });
    } catch (error) {
      if (mounted) toast(context, 'Gagal membaca file: $error');
    }
  }

  Future<void> _respondSchedule(BuildContext context, Jadwal item, {required bool approve}) async {
    final id = item.id;
    if (id == null) {
      toast(context, 'ID jadwal tidak tersedia. Muat ulang data.');
      return;
    }
    String reason = '';
    if (!approve) {
      final controller = TextEditingController();
      final result = await showDialog<String>(
        context: context,
        builder: (dialogContext) => AlertDialog(
          title: const Text('Tolak pengajuan jadwal'),
          content: TextField(
            controller: controller,
            autofocus: true,
            maxLines: 3,
            decoration: const InputDecoration(labelText: 'Alasan penolakan', border: OutlineInputBorder()),
          ),
          actions: [
            TextButton(onPressed: () => Navigator.pop(dialogContext), child: const Text('Batal')),
            FilledButton(onPressed: () => Navigator.pop(dialogContext, controller.text.trim()), child: const Text('Kirim penolakan')),
          ],
        ),
      );
      controller.dispose();
      if (!mounted || result == null) return;
      if (result.isEmpty) {
        toast(context, 'Alasan penolakan wajib diisi.');
        return;
      }
      reason = result;
    }

    setState(() => _processingSchedules.add(id));
    final response = await app.updateJadwalStatus(id, approve ? 'disetujui' : 'ditolak', alasan: reason);
    if (!mounted) return;
    setState(() => _processingSchedules.remove(id));
    toast(context, response['success'] == true
        ? (approve ? 'Jadwal berhasil disetujui.' : 'Pengajuan jadwal ditolak.')
        : response['message']?.toString() ?? 'Status jadwal gagal diperbarui.');
  }
}

class _EmptyPanel extends StatelessWidget {
  final IconData icon;
  final String title;
  final String description;

  const _EmptyPanel({required this.icon, required this.title, required this.description});

  @override
  Widget build(BuildContext context) {
    final theme = Theme.of(context);
    return Card(
      elevation: 0,
      color: theme.colorScheme.surfaceContainerLow,
      child: Padding(
        padding: const EdgeInsets.all(22),
        child: Column(children: [Icon(icon, size: 34, color: theme.colorScheme.onSurfaceVariant), const SizedBox(height: 8), Text(title, style: theme.textTheme.titleSmall), const SizedBox(height: 4), Text(description, textAlign: TextAlign.center, style: theme.textTheme.bodySmall)]),
      ),
    );
  }
}
