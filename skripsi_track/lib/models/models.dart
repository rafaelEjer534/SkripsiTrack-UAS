import 'package:flutter/material.dart';

enum Role { mahasiswa, dosen, admin }

const _months = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

String _dateLabel(dynamic value) {
  if (value == null) return '-';
  final parsed = DateTime.tryParse(value.toString());
  if (parsed == null) return value.toString();
  final date = parsed.toLocal();
  return '${date.day} ${_months[date.month - 1]} ${date.year}';
}

String _timeLabel(dynamic value) {
  final time = value?.toString() ?? '';
  return time.length >= 5 ? time.substring(0, 5) : time;
}

String _docStatus(String value) {
  switch (value.toLowerCase()) {
    case 'menunggu':
      return 'Menunggu';
    case 'diperiksa':
      return 'Diperiksa';
    case 'disetujui':
      return 'Disetujui';
    case 'perlu_revisi':
      return 'Perlu Revisi';
    default:
      return value;
  }
}

String _jadwalStatus(String value) {
  switch (value.toLowerCase()) {
    case 'menunggu':
      return 'Diajukan';
    case 'disetujui':
      return 'Disetujui';
    case 'ditolak':
      return 'Ditolak';
    case 'selesai':
      return 'Selesai';
    case 'dibatalkan':
      return 'Dibatalkan';
    default:
      return value;
  }
}

class Doc {
  final int? id;
  final int? mahasiswaId;
  final String mhs;
  final String bab;
  final String file;
  final String tgl;
  String st;
  String? catatan;
  final String? filePath;
  final int? sizeBytes;
  final DateTime? uploadedAt;
  final int? jadwalId;

  Doc(
    this.mhs,
    this.bab,
    this.file,
    this.tgl,
    this.st, {
    this.id,
    this.mahasiswaId,
    this.catatan,
    this.filePath,
    this.sizeBytes,
    this.uploadedAt,
    this.jadwalId,
  });

  factory Doc.fromJson(Map<String, dynamic> json) {
    final student = json['mahasiswa'] is Map
        ? Map<String, dynamic>.from(json['mahasiswa'] as Map)
        : <String, dynamic>{};
    return Doc(
      student['nama_lengkap']?.toString() ?? json['nama_mahasiswa']?.toString() ?? '',
      json['nama_dokumen']?.toString() ?? '-',
      json['nama_file']?.toString() ?? '-',
      _dateLabel(json['waktu_upload'] ?? json['created_at']),
      _docStatus(json['status']?.toString() ?? 'menunggu'),
      id: int.tryParse(json['id']?.toString() ?? ''),
      mahasiswaId: int.tryParse(json['mahasiswa_id']?.toString() ?? ''),
      catatan: json['catatan_dosen']?.toString(),
      filePath: json['path_file']?.toString(),
      sizeBytes: int.tryParse(json['ukuran_file']?.toString() ?? ''),
      uploadedAt: DateTime.tryParse((json['waktu_upload'] ?? json['created_at'])?.toString() ?? ''),
      jadwalId: int.tryParse(json['jadwal_bimbingan_id']?.toString() ?? ''),
    );
  }
}

class Task {
  final int? id;
  final String nama;
  bool done;
  String status;
  final bool wajib;

  Task(this.nama, this.done, {this.id, this.status = 'belum_mulai', this.wajib = true});

  factory Task.fromJson(Map<String, dynamic> json) {
    final template = json['template_checklist'] is Map
        ? Map<String, dynamic>.from(json['template_checklist'] as Map)
        : <String, dynamic>{};
    final status = json['status']?.toString() ?? 'belum_mulai';
    return Task(
      template['nama_tahapan']?.toString() ?? 'Tahapan skripsi',
      status == 'selesai',
      id: int.tryParse(json['id']?.toString() ?? ''),
      status: status,
      wajib: template['wajib'] == true || template['wajib']?.toString() == '1',
    );
  }
}

class Jadwal {
  final int? id;
  final int? mahasiswaId;
  final String mhs;
  final String topik;
  final String tgl;
  final String jam;
  final String jamSelesai;
  final String tempat;
  final String nomorAntrean;
  final String? alasanPenolakan;
  final String catatanMahasiswa;
  final DateTime waktuAjukan;
  final DateTime? tanggalWaktu;
  final String? fileName;
  final String? filePath;
  final int? fileSizeBytes;
  final List<Doc> documents;
  String status;
  String catatan;
  String revisi;

  DateTime? get startsAt {
    final date = tanggalWaktu;
    final parts = jam.split(':');
    if (date == null || parts.length < 2) return date;
    final hour = int.tryParse(parts[0]);
    final minute = int.tryParse(parts[1]);
    if (hour == null || minute == null) return date;
    return DateTime(date.year, date.month, date.day, hour, minute);
  }

  Jadwal(
    this.mhs,
    this.topik,
    this.tgl,
    this.jam,
    this.tempat,
    this.status, {
    this.id,
    this.mahasiswaId,
    this.jamSelesai = '',
    this.catatan = '',
    this.revisi = '',
    this.nomorAntrean = '-',
    this.alasanPenolakan,
    this.catatanMahasiswa = '',
    DateTime? waktuAjukan,
    this.tanggalWaktu,
    this.fileName,
    this.filePath,
    this.fileSizeBytes,
    this.documents = const <Doc>[],
  }) : waktuAjukan = waktuAjukan ?? DateTime.now();

  factory Jadwal.fromJson(Map<String, dynamic> json) {
    final student = json['mahasiswa'] is Map
        ? Map<String, dynamic>.from(json['mahasiswa'] as Map)
        : <String, dynamic>{};
    final antrean = json['antrean_bimbingan'] is List &&
            (json['antrean_bimbingan'] as List).isNotEmpty
        ? Map<String, dynamic>.from((json['antrean_bimbingan'] as List).first as Map)
        : <String, dynamic>{};
    final bimbingan = json['bimbingan'] is Map
        ? Map<String, dynamic>.from(json['bimbingan'] as Map)
        : <String, dynamic>{};
    final dateRaw = json['tanggal']?.toString() ?? '';
    final parsedDate = DateTime.tryParse(dateRaw);
    final dateLabel = _dateLabel(dateRaw);
    final revisionRows = bimbingan['catatan_revisi'] is List
        ? (bimbingan['catatan_revisi'] as List).whereType<Map>().toList()
        : <Map>[];
    final revisionText = revisionRows.map((row) {
      final title = row['judul_revisi']?.toString() ?? '';
      final description = row['deskripsi_revisi']?.toString() ?? '';
      return title.isEmpty ? description : '$title: $description';
    }).where((text) => text.trim().isNotEmpty).join('\n');
    return Jadwal(
      student['nama_lengkap']?.toString() ?? '',
      json['topik_bimbingan']?.toString() ?? '-',
      dateLabel,
      _timeLabel(json['jam_mulai']),
      json['lokasi']?.toString() ?? '-',
      _jadwalStatus(json['status']?.toString() ?? 'menunggu'),
      id: int.tryParse(json['id']?.toString() ?? ''),
      mahasiswaId: int.tryParse(json['mahasiswa_id']?.toString() ?? ''),
      jamSelesai: _timeLabel(json['jam_selesai']),
      nomorAntrean: antrean['nomor_antrean']?.toString() ?? '-',
      alasanPenolakan: json['alasan_penolakan']?.toString(),
      catatanMahasiswa: json['catatan_mahasiswa']?.toString() ?? '',
      catatan: bimbingan['hasil_bimbingan']?.toString() ?? '',
      revisi: revisionText.isNotEmpty ? revisionText : (bimbingan['kesimpulan']?.toString() ?? ''),
      waktuAjukan: DateTime.tryParse(json['created_at']?.toString() ?? '') ?? DateTime.now(),
      tanggalWaktu: parsedDate,
      documents: (json['dokumen_skripsi'] is List ? (json['dokumen_skripsi'] as List) : const <dynamic>[])
          .whereType<Map>()
          .map((item) => Doc.fromJson(Map<String, dynamic>.from(item)))
          .toList(),
    );
  }
}

class Notif {
  final int? id;
  final Role untuk;
  final String judul;
  final String isi;
  final String waktu;
  final String? tipe;
  final String? referensiTabel;
  final int? referensiId;
  bool read;

  Notif(this.untuk, this.judul, this.isi, this.waktu, {
    this.id,
    this.tipe,
    this.referensiTabel,
    this.referensiId,
    this.read = false,
  });

  factory Notif.fromJson(Map<String, dynamic> json, Role role) {
    return Notif(
      role,
      json['judul']?.toString() ?? 'Notifikasi',
      json['pesan']?.toString() ?? '',
      _dateLabel(json['created_at']),
      id: int.tryParse(json['id']?.toString() ?? ''),
      tipe: json['tipe']?.toString(),
      referensiTabel: json['referensi_tabel']?.toString(),
      referensiId: int.tryParse(json['referensi_id']?.toString() ?? ''),
      read: json['dibaca_pada'] != null,
    );
  }
}

class LogItem {
  final String teks;
  final String waktu;
  final IconData icon;

  LogItem(this.teks, this.waktu, this.icon);
}

class Mhs {
  final int? id;
  final int semester;
  final String nama;
  final String nim;
  final String judul;
  final List<Task> tasks;
  final List<Doc> docs;
  String sidang;
  String? infoSidang;
  final int? sidangApplicationId;
  final int? sidangQueueNumber;

  Mhs(
    this.nama,
    this.nim,
    this.judul,
    this.tasks,
    this.docs, {
    this.id,
    this.semester = 1,
    this.sidang = 'belum',
    this.infoSidang,
    this.sidangApplicationId,
    this.sidangQueueNumber,
  });

  double get progress {
    final requiredTasks = tasks.where((task) => task.wajib).toList();
    return requiredTasks.isEmpty
        ? 0
        : requiredTasks.where((task) => task.status == 'selesai').length / requiredTasks.length;
  }

  double get progressPersyaratanSidang {
    final requiredTasks = tasks.where((task) => task.wajib).toList();
    const requiredChapters = <String>['Bab 1', 'Bab 2', 'Bab 3', 'Bab 4', 'Bab 5'];

    final newestFirst = docs.toList()
      ..sort((a, b) {
        final byUploadTime = (b.uploadedAt ?? DateTime(1970))
            .compareTo(a.uploadedAt ?? DateTime(1970));
        if (byUploadTime != 0) return byUploadTime;
        return (b.id ?? 0).compareTo(a.id ?? 0);
      });
    final latestByChapter = <String, Doc>{};
    for (final doc in newestFirst) {
      latestByChapter.putIfAbsent(doc.bab, () => doc);
    }

    final total = requiredTasks.length + requiredChapters.length;
    if (total == 0) return 0;
    final completedTasks = requiredTasks.where((task) => task.status == 'selesai').length;
    final approvedChapters = requiredChapters
        .where((chapter) => latestByChapter[chapter]?.st == 'Disetujui')
        .length;
    return (completedTasks + approvedChapters) / total;
  }

  bool get siap =>
      tasks.any((task) => task.wajib) && progressPersyaratanSidang >= 1;
}
