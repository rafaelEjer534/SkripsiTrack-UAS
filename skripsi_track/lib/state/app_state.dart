import 'dart:typed_data';
import 'package:flutter/material.dart';
import '../models/models.dart';
import '../services/api_service.dart';

Map<String, dynamic> _map(dynamic value) {
  if (value is Map<String, dynamic>) return value;
  if (value is Map) return Map<String, dynamic>.from(value);
  return <String, dynamic>{};
}

List<Map<String, dynamic>> _mapList(dynamic value) {
  if (value is! List) return <Map<String, dynamic>>[];
  return value.whereType<Map>().map((item) => Map<String, dynamic>.from(item)).toList();
}

bool dashboardResponseReady(Map<String, dynamic> response) {
  if (response['success'] != true) return false;
  final data = response['data'];
  if (data is! Map) return false;
  return data['siap_sidang'] == true;
}

String _sidangStatus(dynamic value) {
  switch (value?.toString()) {
    case 'disetujui':
      return 'layak';
    case 'menunggu_persetujuan':
    case 'ditolak':
    case 'diajukan_ke_admin':
      return value.toString();
    default:
      return 'belum';
  }
}

String? _sidangInfo(Map<String, dynamic> pengajuan) {
  final sidang = _map(pengajuan['sidang']);
  final parts = <String>[];
  final date = sidang['tanggal_sidang']?.toString();
  final start = sidang['jam_mulai']?.toString();
  final room = sidang['ruangan']?.toString();
  if (date != null && date.isNotEmpty) parts.add(date);
  if (start != null && start.isNotEmpty) parts.add(start.length >= 5 ? start.substring(0, 5) : start);
  if (room != null && room.isNotEmpty) parts.add(room);
  final end = sidang['jam_selesai']?.toString();
  if (end != null && end.isNotEmpty) parts.add('s.d. ${end.length >= 5 ? end.substring(0, 5) : end}');
  final queueRows = _mapList(sidang['antrean_sidang']);
  if (queueRows.isNotEmpty) parts.add('Antrean ${queueRows.first['nomor_antrean']}');
  final note = pengajuan['catatan_dosen']?.toString();
  if (note != null && note.isNotEmpty) parts.add(note);
  return parts.isEmpty ? null : parts.join(' • ');
}

int? _sidangQueueNumber(Map<String, dynamic> pengajuan) {
  final sidang = _map(pengajuan['sidang']);
  final queueRows = _mapList(sidang['antrean_sidang']);
  if (queueRows.isEmpty) return null;
  return int.tryParse(queueRows.first['nomor_antrean']?.toString() ?? '');
}

class AppState extends ChangeNotifier {
  Role? role;
  Map<String, dynamic>? currentUser;
  Map<String, dynamic> dashboard = <String, dynamic>{};
  List<Mhs> list = <Mhs>[];
  List<Jadwal> jadwal = <Jadwal>[];
  List<Doc> _docs = <Doc>[];
  List<Notif> notifs = <Notif>[];
  List<Map<String, dynamic>> adminStudents = <Map<String, dynamic>>[];
  List<Map<String, dynamic>> adminLecturers = <Map<String, dynamic>>[];
  List<Map<String, dynamic>> adminPrograms = <Map<String, dynamic>>[];
  List<String> adminFaculties = <String>[];
  bool creatingStudent = false;
  final Set<int> updatingTaskIds = <int>{};
  final Set<int> updatingSemesterIds = <int>{};
  final Set<int> updatingScheduleIds = <int>{};
  final Set<int> updatingDocumentIds = <int>{};
  final List<LogItem> logs = <LogItem>[];
  final Set<int> _knownNotificationIds = <int>{};
  bool _notificationsInitialized = false;
  bool loading = false;
  bool restoringSession = true;
  bool submittingSidang = false;
  String? lastError;

  bool get isAuthenticated => role != null && currentUser != null;
  Mhs get me => list.isNotEmpty
      ? list.first
      : Mhs('', '', '', <Task>[], <Doc>[]);
  List<Doc> get allDocs => _docs;
  List<Notif> get myNotifs => notifs;
  String get userName => currentUser?['name']?.toString() ?? 'Pengguna';
  bool get isStudentEligible {
    if (role != Role.mahasiswa) return true;
    final profile = _map(currentUser?['mahasiswa']);
    final semester = int.tryParse(profile['semester']?.toString() ?? '') ?? me.semester;
    return semester >= 7;
  }
  int get currentSemester {
    final profile = _map(currentUser?['mahasiswa']);
    return int.tryParse(profile['semester']?.toString() ?? '') ?? me.semester;
  }

  Future<bool> restoreSession() async {
    try {
      final token = await ApiService.getToken();
      if (token == null || token.isEmpty) return false;

      final response = await ApiService.get('user');
      if (response['success'] != true) {
        await ApiService.clearSession();
        return false;
      }

      final payload = _map(response['data']);
      currentUser = _map(payload['user']);
      role = _parseRole(currentUser?['role']);
      if (role == null) {
        await ApiService.clearSession();
        currentUser = null;
        return false;
      }
      await loadData();
      return true;
    } catch (error) {
      lastError = 'Sesi tidak dapat dipulihkan: $error';
      return false;
    } finally {
      restoringSession = false;
      notifyListeners();
    }
  }

  Future<Map<String, dynamic>> login({
    required String identifier,
    required String password,
  }) async {
    final response = await ApiService.login(
      identifier: identifier,
      password: password,
    );

    if (response['success'] != true) return response;

    final payload = _map(response['data']);
    currentUser = _map(payload['user']);
    final profileResponse = await ApiService.get('user');
    if (profileResponse['success'] == true) {
      currentUser = _map(_map(profileResponse['data'])['user']);
    }
    role = _parseRole(currentUser?['role']);
    if (role == null) {
      await ApiService.clearSession();
      currentUser = null;
      return {'success': false, 'message': 'Role akun tidak dikenali.'};
    }

    await loadData();
    return {'success': true, 'data': payload};
  }

  Role? _parseRole(dynamic value) {
    switch (value?.toString()) {
      case 'mahasiswa':
        return Role.mahasiswa;
      case 'dosen':
        return Role.dosen;
      case 'admin':
        return Role.admin;
      default:
        return null;
    }
  }

  Future<void> loadData() async {
    if (!isAuthenticated) return;
    loading = true;
    lastError = null;
    notifyListeners();

    if (role == Role.admin) {
      final responses = await Future.wait([
        ApiService.get('dashboard'),
        ApiService.get('admin/mahasiswa'),
        ApiService.get('admin/dosen'),
        ApiService.get('admin/referensi'),
        ApiService.get('notifikasi'),
      ]);
      if (responses[0]['success'] == true) {
        dashboard = _map(responses[0]['data']);
      } else {
        lastError = responses[0]['message']?.toString();
      }
      if (responses[1]['success'] == true) {
        adminStudents = _mapList(_map(responses[1]['data'])['data']);
      } else {
        lastError ??= responses[1]['message']?.toString();
        adminStudents = <Map<String, dynamic>>[];
      }
      if (responses[2]['success'] == true) {
        adminLecturers = _mapList(_map(responses[2]['data'])['data']);
      } else {
        adminLecturers = <Map<String, dynamic>>[];
      }
      if (responses[3]['success'] == true) {
        final references = _map(_map(responses[3]['data'])['data']);
        adminPrograms = _mapList(references['program_studi']);
        adminFaculties = (references['fakultas'] as List? ?? const [])
            .map((item) => item.toString()).toList();
      } else {
        lastError ??= responses[3]['message']?.toString();
        adminPrograms = <Map<String, dynamic>>[];
        adminFaculties = <String>[];
      }
      if (responses[4]['success'] == true) {
        notifs = _mapList(_map(responses[4]['data'])['data'])
            .map((item) => Notif.fromJson(item, role!)).toList();
        _knownNotificationIds
          ..clear()
          ..addAll(notifs.map((item) => item.id).whereType<int>());
        _notificationsInitialized = true;
      }
      loading = false;
      notifyListeners();
      return;
    }

    final responses = await Future.wait([
      ApiService.get('dashboard'),
      ApiService.get('jadwal'),
      ApiService.get('dokumen'),
      ApiService.get('progress'),
      ApiService.get('notifikasi'),
    ]);

    final dashboardResponse = responses[0];
    final scheduleResponse = responses[1];
    final documentResponse = responses[2];
    final progressResponse = responses[3];
    var notificationResponse = responses[4];
    if (role == Role.mahasiswa && dashboardResponseReady(responses[0])) {
      // Dashboard membuat notifikasi siap sidang secara idempoten; ambil ulang
      // supaya notifikasi yang baru dibuat langsung terlihat pada sesi ini.
      notificationResponse = await ApiService.get('notifikasi');
    }

    if (dashboardResponse['success'] == true) {
      dashboard = _map(dashboardResponse['data']);
      if (role == Role.mahasiswa && currentUser != null) {
        final user = _map(currentUser);
        final profile = _map(user['mahasiswa']);
        final dashboardProfile = _map(dashboard['profil']);
        if (dashboardProfile['semester'] != null) {
          profile['semester'] = dashboardProfile['semester'];
        }
        if (dashboardProfile['judul_skripsi'] != null) {
          profile['judul_skripsi'] = dashboardProfile['judul_skripsi'];
        }
        currentUser = <String, dynamic>{...user, 'mahasiswa': profile};
      }
    }
    if (scheduleResponse['success'] == true) {
      jadwal = _mapList(_map(scheduleResponse['data'])['data'])
          .map(Jadwal.fromJson)
          .toList();
    }
    if (documentResponse['success'] == true) {
      _docs = _mapList(_map(documentResponse['data'])['data'])
          .map(Doc.fromJson)
          .toList();
    }
    if (notificationResponse['success'] == true) {
      notifs = _mapList(_map(notificationResponse['data'])['data'])
          .map((item) => Notif.fromJson(item, role!))
          .toList();
      _knownNotificationIds
        ..clear()
        ..addAll(notifs.map((item) => item.id).whereType<int>());
      _notificationsInitialized = true;
    }

    final progressRows = progressResponse['success'] == true
        ? _mapList(_map(progressResponse['data'])['data'])
        : <Map<String, dynamic>>[];

    if (role == Role.mahasiswa) {
      final profile = _map(currentUser?['mahasiswa']);
      final dashboardProfile = _map(dashboard['profil']);
      final studentId = int.tryParse(profile['id']?.toString() ?? '');
      final docs = _docs.where((doc) => doc.mahasiswaId == studentId).toList();
      final tasks = progressRows.map(Task.fromJson).toList();
      final sidangApplication = _map(dashboard['pengajuan_sidang_terakhir']);
      final student = Mhs(
        profile['nama_lengkap']?.toString() ?? dashboardProfile['nama']?.toString() ?? userName,
        profile['nim']?.toString() ?? dashboardProfile['nim']?.toString() ?? '',
        profile['judul_skripsi']?.toString() ?? dashboardProfile['judul_skripsi']?.toString() ?? '',
        tasks,
        docs,
        id: studentId,
        semester: int.tryParse(profile['semester']?.toString() ?? '') ?? 1,
        sidang: _sidangStatus(sidangApplication['status']),
        infoSidang: _sidangInfo(sidangApplication),
        sidangApplicationId: int.tryParse(sidangApplication['id']?.toString() ?? ''),
        sidangQueueNumber: _sidangQueueNumber(sidangApplication),
      );
      list = <Mhs>[student];
    } else {
      final studentResponse = await ApiService.get('mahasiswa');
      if (studentResponse['success'] == true) {
        final rows = _mapList(_map(studentResponse['data'])['data']);
        list = rows.map((row) {
          final studentId = int.tryParse(row['id']?.toString() ?? '');
          final studentDocs = _mapList(row['dokumen_skripsi'])
              .map(Doc.fromJson)
              .toList();
          final studentTasks = _mapList(row['progress_checklist'])
              .map(Task.fromJson)
              .toList();
          final sidangRows = _mapList(row['pengajuan_sidang']);
          final sidangApplication = sidangRows.isNotEmpty ? sidangRows.first : <String, dynamic>{};
          return Mhs(
            row['nama_lengkap']?.toString() ?? '',
            row['nim']?.toString() ?? '',
            row['judul_skripsi']?.toString() ?? '',
            studentTasks,
            studentDocs,
            id: studentId,
            semester: int.tryParse(row['semester']?.toString() ?? '') ?? 1,
            sidang: _sidangStatus(sidangApplication['status']),
            infoSidang: _sidangInfo(sidangApplication),
            sidangApplicationId: int.tryParse(sidangApplication['id']?.toString() ?? ''),
            sidangQueueNumber: _sidangQueueNumber(sidangApplication),
          );
        }).toList();
        _docs = list.expand((student) => student.docs).toList();
      } else {
        lastError = studentResponse['message']?.toString();
        list = <Mhs>[];
      }
    }

    final failed = responses.where((item) => item['success'] != true).toList();
    if (failed.isNotEmpty && lastError == null) {
      lastError = failed.first['message']?.toString();
    }

    loading = false;
    notifyListeners();
  }

  Future<Map<String, dynamic>> ajukanJadwal({
    required DateTime tanggal,
    required String jamMulai,
    required String jamSelesai,
    required String lokasi,
    required String topik,
    String catatanMahasiswa = '',
  }) async {
    final result = await ApiService.post('jadwal', body: {
      'tanggal': '${tanggal.year.toString().padLeft(4, '0')}-${tanggal.month.toString().padLeft(2, '0')}-${tanggal.day.toString().padLeft(2, '0')}',
      'jam_mulai': jamMulai,
      'jam_selesai': jamSelesai,
      'lokasi': lokasi,
      'topik_bimbingan': topik,
      if (catatanMahasiswa.trim().isNotEmpty) 'catatan_mahasiswa': catatanMahasiswa.trim(),
    });
    if (result['success'] == true) {
      logs.insert(0, LogItem('Mengajukan jadwal "$topik"', 'Baru saja', Icons.event_available));
      await loadData();
    }
    return result;
  }

  Future<Map<String, dynamic>> ajukanJadwalDenganDokumen({
    required DateTime tanggal,
    required String jamMulai,
    required String jamSelesai,
    required String lokasi,
    required List<ApiUploadAttachment> attachments,
    String catatanMahasiswa = '',
  }) async {
    if (attachments.isEmpty) {
      return {'success': false, 'message': 'Pilih minimal satu bab dan lampirkan dokumennya.'};
    }

    final bab = attachments.map((item) => item.chapter).toList();
    final topik = 'Bimbingan ${bab.join(', ')}';
    final result = await ApiService.uploadMany(
      'jadwal/pengajuan',
      fields: {
        'tanggal': '${tanggal.year.toString().padLeft(4, '0')}-${tanggal.month.toString().padLeft(2, '0')}-${tanggal.day.toString().padLeft(2, '0')}',
        'jam_mulai': jamMulai,
        'jam_selesai': jamSelesai,
        'lokasi': lokasi,
        if (catatanMahasiswa.trim().isNotEmpty) 'catatan_mahasiswa': catatanMahasiswa.trim(),
      },
      attachments: attachments,
    );

    if (result['success'] == true) {
      logs.insert(0, LogItem('Mengajukan $topik', 'Baru saja', Icons.event_available));
      await loadData();
    }
    return result;
  }

  /// Mengunggah dokumen tambahan ke jadwal aktif tanpa membuat jadwal baru.
  Future<Map<String, dynamic>> unggahDokumenTambahan({
    required int jadwalId,
    required List<ApiUploadAttachment> attachments,
  }) async {
    if (role != Role.mahasiswa) {
      return {'success': false, 'message': 'Hanya mahasiswa yang dapat mengunggah dokumen.'};
    }
    if (attachments.isEmpty) {
      return {'success': false, 'message': 'Pilih minimal satu dokumen.'};
    }

    final result = await ApiService.uploadMany(
      'dokumen/batch',
      fields: {'jadwal_bimbingan_id': jadwalId.toString()},
      attachments: attachments,
    );

    if (result['success'] == true) {
      logs.insert(0, LogItem('Mengunggah ${attachments.length} dokumen tambahan', 'Baru saja', Icons.upload_file));
      await loadData();
    }
    return result;
  }

  /// Memeriksa notifikasi baru ketika aplikasi sedang aktif.
  /// ID yang sudah pernah diterima tidak akan memunculkan popup berulang.
  Future<List<Notif>> refreshNotifications() async {
    if (!isAuthenticated) return <Notif>[];
    final response = await ApiService.get('notifikasi');
    if (response['success'] != true) return <Notif>[];

    final responseData = _map(response['data']);
    if (role == Role.mahasiswa && responseData['semester_mahasiswa'] != null && currentUser != null) {
      final user = _map(currentUser);
      final profile = _map(user['mahasiswa']);
      profile['semester'] = responseData['semester_mahasiswa'];
      currentUser = <String, dynamic>{...user, 'mahasiswa': profile};
    }
    final updated = _mapList(responseData['data'])
        .map((item) => Notif.fromJson(item, role!))
        .toList();
    final fresh = _notificationsInitialized
        ? updated.where((item) => item.id != null && !_knownNotificationIds.contains(item.id)).toList()
        : <Notif>[];

    _knownNotificationIds.addAll(updated.map((item) => item.id).whereType<int>());
    _notificationsInitialized = true;
    notifs = updated;

    // Keputusan dosen disimpan di backend bersama sinkronisasi checklist.
    // Saat notifikasi hasil review diterima, ambil ulang dokumen dan progress
    // agar halaman mahasiswa yang sedang terbuka langsung ikut berubah.
    final shouldRefreshStudentProgress = role == Role.mahasiswa && fresh.any(
      (item) => item.tipe == 'dokumen' && item.referensiTabel == 'dokumen_skripsi',
    );
    if (shouldRefreshStudentProgress) {
      await loadData();
    } else {
      notifyListeners();
    }
    return fresh;
  }

  Future<Map<String, dynamic>> updateJadwalStatus(
    int id,
    String status, {
    String? alasan,
  }) async {
    if (role != Role.dosen) {
      return {'success': false, 'message': 'Hanya dosen pembimbing yang dapat memproses pengajuan bimbingan.'};
    }
    if (!updatingScheduleIds.add(id)) {
      return {'success': false, 'message': 'Pengajuan ini sedang diproses.'};
    }

    notifyListeners();
    try {
      final result = await ApiService.patch('jadwal/$id/status', body: {
        'status': status,
        if (alasan != null && alasan.trim().isNotEmpty) 'alasan_penolakan': alasan.trim(),
      });
      if (result['success'] == true) await loadData();
      return result;
    } finally {
      updatingScheduleIds.remove(id);
      notifyListeners();
    }
  }

  Future<Map<String, dynamic>> completeJadwal(
    int id,
    String catatan,
    String revisi,
  ) async {
    final result = await ApiService.post('jadwal/$id/complete', body: {
      'catatan_dosen': catatan.trim(),
      'revisi': revisi.trim(),
    });
    if (result['success'] == true) {
      logs.insert(0, LogItem('Bimbingan selesai', 'Baru saja', Icons.check_circle_outline));
      await loadData();
    }
    return result;
  }

  Future<Map<String, dynamic>> uploadDokumen(
    String namaDokumen,
    String fileName,
    Uint8List bytes,
  ) async {
    final result = await ApiService.upload(
      'dokumen',
      fileName: fileName,
      bytes: bytes,
      fields: {'nama_dokumen': namaDokumen},
    );
    if (result['success'] == true) {
      logs.insert(0, LogItem('Mengunggah $fileName', 'Baru saja', Icons.upload_file));
      await loadData();
    }
    return result;
  }

  Future<Map<String, dynamic>> downloadDokumen(int id) {
    return ApiService.download('dokumen/$id/download');
  }

  Future<Map<String, dynamic>> previewDokumen(int id) {
    return ApiService.download('dokumen/$id/preview');
  }

  Future<Map<String, dynamic>> reviewDokumen(
    int id,
    String status,
    String catatan,
  ) async {
    if (role != Role.dosen) {
      return {'success': false, 'message': 'Hanya dosen pembimbing yang dapat memeriksa dokumen.'};
    }
    if (!updatingDocumentIds.add(id)) {
      return {'success': false, 'message': 'Dokumen ini sedang diproses.'};
    }

    try {
      // Jangan memuat ulang data atau memberi notifikasi perubahan saat dialog
      // review masih tampil. Pemanggil akan menutup dialog lebih dahulu, lalu
      // memanggil loadData() agar Navigator/Overlay tidak dibangun ulang.
      return await ApiService.patch('dokumen/$id/status', body: {
        'status': status,
        'catatan_dosen': catatan.trim(),
      });
    } finally {
      updatingDocumentIds.remove(id);
    }
  }

  Future<Map<String, dynamic>> updateTask(Task task, bool done) async {
    final id = task.id;
    if (id == null) {
      return {'success': false, 'message': 'ID checklist tidak tersedia. Muat ulang data mahasiswa.'};
    }
    if (role != Role.dosen) {
      return {'success': false, 'message': 'Hanya dosen pembimbing yang dapat memverifikasi checklist.'};
    }
    if (!updatingTaskIds.add(id)) {
      return {'success': false, 'message': 'Checklist ini sedang disimpan.'};
    }

    final previousDone = task.done;
    final previousStatus = task.status;
    task.done = done;
    task.status = done ? 'selesai' : 'belum_mulai';
    notifyListeners();

    try {
      final result = await ApiService.patch('progress/$id', body: {
        'status': done ? 'selesai' : 'belum_mulai',
      });
      if (result['success'] != true) {
        task.done = previousDone;
        task.status = previousStatus;
      } else {
        final saved = _map(_map(result['data'])['data']);
        final savedStatus = saved['status']?.toString();
        if (savedStatus != null) {
          task.status = savedStatus;
          task.done = savedStatus == 'selesai';
        }
      }
      return result;
    } catch (error) {
      task.done = previousDone;
      task.status = previousStatus;
      return {'success': false, 'message': 'Checklist gagal disimpan: $error'};
    } finally {
      updatingTaskIds.remove(id);
      notifyListeners();
    }
  }

  bool isTaskUpdating(int? id) => id != null && updatingTaskIds.contains(id);

  Future<Map<String, dynamic>> createStudent(Map<String, dynamic> values) async {
    if (role != Role.admin) {
      return {'success': false, 'message': 'Hanya admin yang dapat menambahkan mahasiswa.'};
    }
    if (creatingStudent) {
      return {'success': false, 'message': 'Penyimpanan mahasiswa sedang diproses.'};
    }

    creatingStudent = true;
    notifyListeners();
    try {
      final result = await ApiService.post('admin/mahasiswa', body: values);
      if (result['success'] == true) {
        await loadData();
      }
      return result;
    } finally {
      creatingStudent = false;
      notifyListeners();
    }
  }

  Future<Map<String, dynamic>> updateStudent(
    int studentId,
    Map<String, dynamic> values,
  ) async {
    if (role != Role.admin) {
      return {'success': false, 'message': 'Hanya admin yang dapat mengubah data mahasiswa.'};
    }
    if (studentId <= 0) {
      return {'success': false, 'message': 'ID mahasiswa tidak valid. Muat ulang daftar mahasiswa.'};
    }

    final result = await ApiService.patch('admin/mahasiswa/$studentId', body: values);
    if (result['success'] == true) {
      await loadData();
    }
    return result;
  }

  Future<Map<String, dynamic>> createLecturer(Map<String, dynamic> values) async {
    if (role != Role.admin) {
      return {'success': false, 'message': 'Hanya admin yang dapat menambahkan dosen.'};
    }
    final result = await ApiService.post('admin/dosen', body: values);
    if (result['success'] == true) await loadData();
    return result;
  }

  Future<Map<String, dynamic>> addAdminReference(String type, String name, {String? fakultas}) async {
    if (role != Role.admin) {
      return {'success': false, 'message': 'Hanya admin yang dapat menambah referensi.'};
    }
    final result = await ApiService.post('admin/referensi/$type', body: {'nama': name.trim(), 'fakultas': ?fakultas});
    if (result['success'] == true) {
      await loadData();
    }
    return result;
  }

  Future<Map<String, dynamic>> changePassword({
    required String currentPassword,
    required String newPassword,
    required String confirmPassword,
  }) async {
    if (role != Role.mahasiswa) {
      return {'success': false, 'message': 'Fitur ganti password ini hanya tersedia untuk mahasiswa.'};
    }

    return ApiService.post('password/change', body: {
      'current_password': currentPassword,
      'password': newPassword,
      'password_confirmation': confirmPassword,
    });
  }

  Future<Map<String, dynamic>> updateStudentSemester(int studentId, int semester) async {
    if (role != Role.admin) {
      return {'success': false, 'message': 'Hanya admin yang dapat mengubah semester.'};
    }
    if (!updatingSemesterIds.add(studentId)) {
      return {'success': false, 'message': 'Perubahan semester sedang diproses.'};
    }
    notifyListeners();
    try {
      final result = await ApiService.patch('admin/mahasiswa/$studentId/semester', body: {
        'semester': semester,
      });
      if (result['success'] == true) {
        await loadData();
      }
      return result;
    } finally {
      updatingSemesterIds.remove(studentId);
      notifyListeners();
    }
  }

  Future<Map<String, dynamic>> ajukanSidang() async {
    // Cegah pengiriman ganda ketika pengguna menekan tombol lebih dari sekali.
    if (submittingSidang) {
      return {
        'success': false,
        'message': 'Pengajuan sidang sedang dikirim. Mohon tunggu.',
      };
    }

    submittingSidang = true;
    notifyListeners();

    try {
      // Pengajuan sidang tidak lagi meminta atau mengirim judul skripsi.
      // Backend menyimpan status awal sebagai menunggu_persetujuan.
      final result = await ApiService.post('sidang');

      if (result['success'] == true) {
        // Simpan respons API ke state terlebih dahulu. Dengan demikian, kartu
        // "Menunggu persetujuan dosen" langsung tampil walaupun refresh dashboard
        // berikutnya lambat atau sementara gagal.
        final responseBody = _map(result['data']);
        final application = _map(responseBody['data']);
        if (application.isNotEmpty) {
          dashboard = <String, dynamic>{
            ...dashboard,
            'pengajuan_sidang_terakhir': application,
          };
        }

        if (list.isNotEmpty) {
          list.first.sidang = 'menunggu_persetujuan';
          list.first.infoSidang = 'Menunggu persetujuan dosen pembimbing';
        }

        logs.insert(
          0,
          LogItem('Mengajukan sidang skripsi', 'Baru saja', Icons.school_outlined),
        );
        notifyListeners();

        // Ambil data terbaru dari server setelah tampilan sudah menunjukkan
        // bahwa pengajuan berhasil masuk ke antrean dosen.
        await loadData();
      }

      return result;
    } finally {
      submittingSidang = false;
      notifyListeners();
    }
  }

  Future<Map<String, dynamic>> updateSidangStatus(
    int id, {
    required String status,
    String? tanggal,
    String? jamMulai,
    String? jamSelesai,
    String? ruangan,
    String? catatanDosen,
  }) async {
    final result = await ApiService.patch('sidang/$id/status', body: {
      'status': status,
      'tanggal_sidang': ?tanggal,
      'jam_mulai': ?jamMulai,
      'jam_selesai': ?jamSelesai,
      'ruangan': ?ruangan,
      if (catatanDosen != null && catatanDosen.trim().isNotEmpty) 'catatan_dosen': catatanDosen.trim(),
    });
    if (result['success'] == true) await loadData();
    return result;
  }

  Future<Map<String, dynamic>> markAllNotificationsRead() async {
    final result = await ApiService.patch('notifikasi/read-all');
    if (result['success'] == true) await loadData();
    return result;
  }

  Future<void> logout() async {
    await ApiService.logout();
    role = null;
    currentUser = null;
    dashboard = <String, dynamic>{};
    list = <Mhs>[];
    jadwal = <Jadwal>[];
    _docs = <Doc>[];
    notifs = <Notif>[];
    _knownNotificationIds.clear();
    _notificationsInitialized = false;
    adminStudents = <Map<String, dynamic>>[];
    adminLecturers = <Map<String, dynamic>>[];
    adminPrograms = <Map<String, dynamic>>[];
    adminFaculties = <String>[];
    updatingTaskIds.clear();
    updatingSemesterIds.clear();
    updatingScheduleIds.clear();
    updatingDocumentIds.clear();
    logs.clear();
    lastError = null;
    notifyListeners();
  }

  // Log aktivitas sesi aplikasi; data bisnis utamanya tetap tersimpan di API.
  void log(String teks, IconData icon) {
    logs.insert(0, LogItem(teks, 'Baru saja', icon));
  }

  void refresh() => notifyListeners();
}

final app = AppState();
