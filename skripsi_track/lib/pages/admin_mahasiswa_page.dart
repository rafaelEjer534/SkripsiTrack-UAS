import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import '../state/app_state.dart';
import '../utils/helpers.dart';
import 'notif_page.dart';

class AdminMahasiswaPage extends StatelessWidget {
  const AdminMahasiswaPage({super.key});

  Future<void> _showAddStudentDialog(BuildContext context) async {
    final saved = await showDialog<bool>(
      context: context,
      builder: (_) => const _AddStudentDialog(),
    );
    if (!context.mounted || saved != true) return;
    toast(context, 'Mahasiswa berhasil ditambahkan dan tersimpan ke database.');
  }

  Future<void> _showAddLecturerDialog(BuildContext context) async {
    final saved = await showDialog<bool>(
      context: context,
      builder: (_) => const _AddLecturerDialog(),
    );
    if (!context.mounted || saved != true) return;
    toast(context, 'Akun dosen berhasil dibuat dan tersedia pada dropdown pembimbing.');
  }

  Future<void> _showEditStudentDialog(
    BuildContext context,
    Map<String, dynamic> student,
  ) async {
    final saved = await showDialog<bool>(
      context: context,
      builder: (_) => _AddStudentDialog(student: student),
    );
    if (!context.mounted || saved != true) return;
    toast(context, 'Perubahan data mahasiswa berhasil disimpan.');
  }

  @override
  Widget build(BuildContext context) => Live((c) {
        final summary = app.dashboard['ringkasan'] is Map
            ? Map<String, dynamic>.from(app.dashboard['ringkasan'] as Map)
            : <String, dynamic>{};
        final total = int.tryParse(summary['total_mahasiswa']?.toString() ?? '') ?? app.adminStudents.length;
        final eligible = int.tryParse(summary['mahasiswa_eligible']?.toString() ?? '') ??
            app.adminStudents.where((student) => (int.tryParse(student['semester']?.toString() ?? '') ?? 1) >= 7).length;
        final blocked = int.tryParse(summary['mahasiswa_belum_eligible']?.toString() ?? '') ?? total - eligible;

        return RefreshIndicator(
          onRefresh: app.loadData,
          child: ListView(
            physics: const AlwaysScrollableScrollPhysics(),
            padding: const EdgeInsets.all(16),
            children: [
              LayoutBuilder(
                builder: (context, constraints) {
                  final heading = Text(
                    'Pengelolaan Akses Mahasiswa',
                    style: Theme.of(context).textTheme.titleLarge,
                  );
                  final actions = Wrap(
                    spacing: 8,
                    runSpacing: 8,
                    children: [
                      OutlinedButton.icon(
                        onPressed: () => _showAddLecturerDialog(context),
                        icon: const Icon(Icons.school_outlined, size: 18),
                        label: const Text('Tambah dosen'),
                      ),
                      FilledButton.icon(
                        onPressed: app.creatingStudent
                            ? null
                            : () => _showAddStudentDialog(context),
                        icon: const Icon(Icons.person_add_alt_1, size: 18),
                        label: const Text('Tambah mahasiswa'),
                      ),
                    ],
                  );

                  // Pada layar sempit, judul dan tombol ditumpuk agar judul
                  // mendapat lebar penuh dan tombol dapat turun ke baris baru.
                  if (constraints.maxWidth < 680) {
                    return Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        heading,
                        const SizedBox(height: 12),
                        actions,
                      ],
                    );
                  }

                  // Pada tablet/laptop, judul dan tombol tetap sejajar.
                  return Row(
                    crossAxisAlignment: CrossAxisAlignment.center,
                    children: [
                      Expanded(child: heading),
                      const SizedBox(width: 12),
                      actions,
                    ],
                  );
                },
              ),
              const SizedBox(height: 6),
              const Text(
                'Tambahkan akun mahasiswa baru, tentukan dosen pembimbing, dan atur semester.',
              ),
              const SizedBox(height: 6),
              const Text(
                'Mahasiswa semester 7–14 dapat menggunakan fitur SkripsiTrack; semester 1–6 belum dapat mengajukan bimbingan atau sidang.',
              ),
              const SizedBox(height: 14),
              Row(
                children: [
                  stat(Icons.groups_outlined, '$total', 'Total mahasiswa'),
                  stat(Icons.verified_user_outlined, '$eligible', 'Akses aktif'),
                  stat(Icons.lock_outline, '$blocked', 'Belum aktif'),
                ],
              ),
              head(c, 'Riwayat aktivitas admin'),
              if (app.myNotifs.isEmpty)
                const Card(child: ListTile(leading: Icon(Icons.history), title: Text('Belum ada riwayat aktivitas.')))
              else ...[
                ...app.myNotifs.take(3).map((item) => Card(
                  child: ListTile(
                    dense: true,
                    leading: const Icon(Icons.history),
                    title: Text(item.judul),
                    subtitle: Text('${item.isi}\n${item.waktu}', maxLines: 2, overflow: TextOverflow.ellipsis),
                  ),
                )),
                Align(
                  alignment: Alignment.centerRight,
                  child: TextButton.icon(
                    onPressed: () => Navigator.push(c, MaterialPageRoute(builder: (_) => const NotifPage())),
                    icon: const Icon(Icons.open_in_new),
                    label: const Text('Lihat semua riwayat'),
                  ),
                ),
              ],
              head(c, 'Daftar mahasiswa'),
              if (app.adminStudents.isEmpty)
                const Card(
                  child: Padding(
                    padding: EdgeInsets.all(18),
                    child: Text('Belum ada data mahasiswa yang terdaftar. Tekan tombol Tambah untuk membuat akun mahasiswa.'),
                  ),
                )
              else
                ...app.adminStudents.map((student) => _studentCard(c, student)),
              const SizedBox(height: 12),
              const Text(
                'Catatan: semester bertambah otomatis satu tingkat setiap empat bulan sejak tanggal semester terakhir diatur. Perubahan akan terdeteksi aplikasi; admin tetap dapat memilih semester secara manual. Login mahasiswa menggunakan NIM dan password yang dibuat admin.',
                style: TextStyle(fontSize: 12, color: Colors.black54),
              ),
            ],
          ),
        );
      });

  Widget _studentCard(BuildContext context, Map<String, dynamic> student) {
    final id = int.tryParse(student['id']?.toString() ?? '');
    final semester = int.tryParse(student['semester']?.toString() ?? '') ?? 1;
    final selectedSemester = semester.clamp(1, 14).toInt();
    final eligible = semester >= 7;
    final isSaving = id != null && app.updatingSemesterIds.contains(id);
    final name = student['nama_lengkap']?.toString() ?? 'Mahasiswa';
    final nim = student['nim']?.toString() ?? '-';
    final program = student['program_studi']?.toString() ?? '-';
    final email = student['email']?.toString() ?? '';

    return Card(
      margin: const EdgeInsets.only(bottom: 10),
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            Row(
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                CircleAvatar(child: Text(name.isNotEmpty ? name[0].toUpperCase() : '?')),
                const SizedBox(width: 12),
                Expanded(
                  child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    children: [
                      Text(name, style: Theme.of(context).textTheme.titleMedium),
                      Text('$nim • $program'),
                      if (email.isNotEmpty)
                        Text(email, style: Theme.of(context).textTheme.bodySmall),
                      if ((student['dosen_pembimbing']?.toString() ?? '').isNotEmpty)
                        Text('Dosen: ${student['dosen_pembimbing']}', style: Theme.of(context).textTheme.bodySmall),
                    ],
                  ),
                ),
                Row(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    IconButton(
                      tooltip: 'Edit data mahasiswa',
                      onPressed: id == null ? null : () => _showEditStudentDialog(context, student),
                      icon: const Icon(Icons.edit_outlined),
                    ),
                    Icon(
                      eligible ? Icons.lock_open_rounded : Icons.lock_outline_rounded,
                      color: eligible ? Colors.green : Colors.orange,
                    ),
                  ],
                ),
              ],
            ),
            const SizedBox(height: 14),
            Row(
              children: [
                const Expanded(child: Text('Semester mahasiswa', style: TextStyle(fontWeight: FontWeight.w600))),
                SizedBox(
                  width: 150,
                  child: DropdownButtonFormField<int>(
                    initialValue: selectedSemester,
                    isExpanded: true,
                    decoration: const InputDecoration(
                      labelText: 'Pilih semester',
                      contentPadding: EdgeInsets.symmetric(horizontal: 10, vertical: 8),
                    ),
                    items: List.generate(
                      14,
                      (index) => DropdownMenuItem<int>(
                        value: index + 1,
                        child: Text('Semester ${index + 1}'),
                      ),
                    ),
                    onChanged: id == null || isSaving
                        ? null
                        : (value) async {
                            if (value == null || value == semester) return;
                            final result = await app.updateStudentSemester(id, value);
                            if (!context.mounted) return;
                            toast(
                              context,
                              result['success'] == true
                                  ? 'Semester $value berhasil disimpan untuk $name.'
                                  : result['message']?.toString() ?? 'Semester gagal diperbarui.',
                            );
                          },
                  ),
                ),
              ],
            ),
            const SizedBox(height: 8),
            Row(
              children: [
                if (isSaving)
                  const SizedBox.square(dimension: 15, child: CircularProgressIndicator(strokeWidth: 2))
                else
                  Icon(
                    eligible ? Icons.check_circle_outline : Icons.info_outline,
                    size: 18,
                    color: eligible ? Colors.green : Colors.orange,
                  ),
                const SizedBox(width: 7),
                Expanded(
                  child: Text(
                    isSaving
                        ? 'Menyimpan perubahan...'
                        : eligible
                            ? 'Akses SkripsiTrack aktif — dapat mengajukan bimbingan.'
                            : 'Akses belum aktif — minimal semester 7.',
                    style: TextStyle(
                      fontSize: 12,
                      color: eligible ? Colors.green.shade700 : Colors.orange.shade800,
                      fontWeight: FontWeight.w500,
                    ),
                  ),
                ),
              ],
            ),
          ],
        ),
      ),
    );
  }
}

class _AddStudentDialog extends StatefulWidget {
  final Map<String, dynamic>? student;

  const _AddStudentDialog({this.student});

  @override
  State<_AddStudentDialog> createState() => _AddStudentDialogState();
}

class _AddStudentDialogState extends State<_AddStudentDialog> {
  final _formKey = GlobalKey<FormState>();
  final _nim = TextEditingController();
  final _name = TextEditingController();
  final _email = TextEditingController();
  final _password = TextEditingController();
  final _entryYear = TextEditingController(text: DateTime.now().year.toString());
  final _phone = TextEditingController();
  String? _programValue;
  String? _facultyValue;
  int? _lecturerId;
  int _semester = 7;
  bool _submitting = false;
  bool _hidePassword = true;

  bool get _isEdit => widget.student != null;

  List<String> get _programOptions {
    final values = app.adminPrograms.where((item) {
      final faculty = item['fakultas']?.toString();
      return faculty == _facultyValue;
    }).map((item) => item['nama']?.toString() ?? '').where((name) => name.isNotEmpty).toList();
    if (_programValue != null && !values.contains(_programValue)) values.add(_programValue!);
    return values;
  }

  List<Map<String, dynamic>> get _lecturerOptions => app.adminLecturers.where((lecturer) {
    return _programValue != null &&
        lecturer['program_studi']?.toString() == _programValue &&
        (_facultyValue == null || lecturer['fakultas']?.toString() == _facultyValue);
  }).toList();

  List<String> get _facultyOptions {
    final values = [...app.adminFaculties];
    if (_facultyValue != null && !values.contains(_facultyValue)) values.add(_facultyValue!);
    return values;
  }

  @override
  void initState() {
    super.initState();
    final student = widget.student;
    if (student == null) {
      _programValue = null;
      return;
    }

    _nim.text = student['nim']?.toString() ?? '';
    _name.text = student['nama_lengkap']?.toString() ?? '';
    _email.text = student['email']?.toString() ?? '';
    _programValue = student['program_studi']?.toString();
    _facultyValue = student['fakultas']?.toString().trim().isNotEmpty == true
        ? student['fakultas']?.toString()
        : null;
    _entryYear.text = student['angkatan']?.toString() ?? '';
    _phone.text = student['nomor_telepon']?.toString() ?? '';
    _semester = (int.tryParse(student['semester']?.toString() ?? '') ?? 7).clamp(1, 14).toInt();
    _lecturerId = int.tryParse(student['dosen_id']?.toString() ?? '');
    if (_lecturerId == null) {
      final lecturerName = (student['dosen_pembimbing'] ?? student['nama_dosen_pembimbing'])?.toString().toLowerCase();
      if (lecturerName != null) {
        for (final lecturer in app.adminLecturers) {
          if (lecturer['nama_lengkap']?.toString().toLowerCase() == lecturerName) {
            _lecturerId = int.tryParse(lecturer['id']?.toString() ?? '');
            break;
          }
        }
      }
    }
    // Jangan memberikan value dropdown yang tidak lagi ada di daftar dosen aktif.
    if (_lecturerId != null && !_lecturerOptions.any(
      (lecturer) => int.tryParse(lecturer['id']?.toString() ?? '') == _lecturerId,
    )) {
      _lecturerId = null;
    }
  }

  @override
  void dispose() {
    _nim.dispose();
    _name.dispose();
    _email.dispose();
    _password.dispose();
    _entryYear.dispose();
    _phone.dispose();
    super.dispose();
  }

  String? _required(String? value, String label) =>
      value == null || value.trim().isEmpty ? '$label wajib diisi.' : null;

  Future<void> _addReference(String type) async {
    final controller = TextEditingController();
    final isProgram = type == 'program-studi';
    if (isProgram && _facultyValue == null) { toast(context, 'Pilih fakultas terlebih dahulu.'); return; }
    final name = await showDialog<String>(
      context: context,
      builder: (dialogContext) => AlertDialog(
        title: Text(isProgram ? 'Tambah program studi' : 'Tambah fakultas'),
        content: TextField(
          controller: controller,
          autofocus: true,
          textCapitalization: TextCapitalization.words,
          decoration: InputDecoration(
            labelText: isProgram ? 'Nama program studi' : 'Nama fakultas',
            border: const OutlineInputBorder(),
          ),
          onSubmitted: (value) => Navigator.pop(dialogContext, value.trim()),
        ),
        actions: [
          TextButton(onPressed: () => Navigator.pop(dialogContext), child: const Text('Batal')),
          FilledButton(onPressed: () => Navigator.pop(dialogContext, controller.text.trim()), child: const Text('Simpan pilihan')),
        ],
      ),
    );
    controller.dispose();
    if (!mounted || name == null || name.trim().isEmpty) return;

    final result = await app.addAdminReference(type, name, fakultas: isProgram ? _facultyValue : null);
    if (!mounted) return;
    if (result['success'] == true) {
      setState(() {
        if (isProgram) {
          _programValue = (result['data'] is Map ? result['data']['nama'] : null)?.toString() ?? name.trim();
        } else {
          _facultyValue = (result['data'] is Map ? result['data']['nama'] : null)?.toString() ?? name.trim();
        }
      });
      toast(context, 'Pilihan berhasil ditambahkan ke database.');
    } else {
      toast(context, result['message']?.toString() ?? 'Pilihan gagal ditambahkan.');
    }
  }

  Future<void> _submit() async {
    if (_submitting || !_formKey.currentState!.validate()) return;
    if (_lecturerId == null) {
      toast(context, 'Pilih dosen pembimbing dari daftar terlebih dahulu.');
      return;
    }
    setState(() => _submitting = true);

    final values = <String, dynamic>{
      'nim': _nim.text.trim(),
      'nama_lengkap': _name.text.trim(),
      'email': _email.text.trim(),
      'program_studi': _programValue,
      'fakultas': _facultyValue,
      'angkatan': _entryYear.text.trim().isEmpty ? null : _entryYear.text.trim(),
      'semester': _semester,
      'dosen_id': _lecturerId,
      'nomor_telepon': _phone.text.trim().isEmpty ? null : _phone.text.trim(),
      if (_password.text.trim().isNotEmpty) 'password': _password.text,
    };

    try {
      final result = _isEdit
          ? await app.updateStudent(
              int.tryParse(widget.student!['id']?.toString() ?? '') ?? 0,
              values,
            )
          : await app.createStudent({...values, 'password': _password.text});

      if (!mounted) return;
      if (result['success'] == true) {
        Navigator.of(context).pop(true);
        return;
      }

      setState(() => _submitting = false);
      toast(context, result['message']?.toString() ?? 'Data mahasiswa gagal disimpan.');
    } catch (error) {
      if (!mounted) return;
      setState(() => _submitting = false);
      toast(context, 'Gagal menyimpan data mahasiswa: $error');
    }
  }

  @override
  Widget build(BuildContext context) {
    final selectedLecturerExists = _lecturerOptions.any(
      (item) => int.tryParse(item['id']?.toString() ?? '') == _lecturerId,
    );

    return AlertDialog(
      title: Text(_isEdit ? 'Edit mahasiswa' : 'Tambah mahasiswa'),
      content: SizedBox(
        width: 460,
        child: ConstrainedBox(
          constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * 0.72),
          child: Form(
            key: _formKey,
            child: SingleChildScrollView(
              child: Column(
                mainAxisSize: MainAxisSize.min,
                children: [
                  TextFormField(
                    controller: _nim,
                    keyboardType: TextInputType.number,
                    inputFormatters: [
                      FilteringTextInputFormatter.digitsOnly,
                      LengthLimitingTextInputFormatter(10),
                    ],
                    maxLength: 10,
                    decoration: const InputDecoration(
                      labelText: 'NIM *',
                      prefixIcon: Icon(Icons.badge_outlined),
                      counterText: '',
                    ),
                    validator: (value) {
                      final required = _required(value, 'NIM');
                      if (required != null) return required;
                      return RegExp(r'^[0-9]{1,10}$').hasMatch(value!.trim())
                          ? null
                          : 'NIM harus berupa angka maksimal 10 digit.';
                    },
                  ),
                  const SizedBox(height: 10),
                  TextFormField(
                    controller: _name,
                    textCapitalization: TextCapitalization.words,
                    decoration: const InputDecoration(labelText: 'Nama lengkap *', prefixIcon: Icon(Icons.person_outline)),
                    validator: (value) => _required(value, 'Nama lengkap'),
                  ),
                  const SizedBox(height: 10),
                  TextFormField(
                    controller: _email,
                    keyboardType: TextInputType.emailAddress,
                    decoration: const InputDecoration(labelText: 'Email akun *', prefixIcon: Icon(Icons.email_outlined)),
                    validator: (value) {
                      final required = _required(value, 'Email');
                      if (required != null) return required;
                      return RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s]+$').hasMatch(value!.trim())
                          ? null
                          : 'Format email tidak valid.';
                    },
                  ),
                  const SizedBox(height: 10),
                  TextFormField(
                    controller: _password,
                    obscureText: _hidePassword,
                    decoration: InputDecoration(
                      labelText: _isEdit ? 'Password baru (opsional)' : 'Password awal *',
                      helperText: _isEdit
                          ? 'Kosongkan jika password mahasiswa tidak ingin diganti.'
                          : 'Mahasiswa login menggunakan NIM dan password ini.',
                      prefixIcon: const Icon(Icons.lock_outline),
                      suffixIcon: IconButton(
                        onPressed: () => setState(() => _hidePassword = !_hidePassword),
                        icon: Icon(_hidePassword ? Icons.visibility_outlined : Icons.visibility_off_outlined),
                      ),
                    ),
                    validator: (value) {
                      if (!_isEdit && (value?.isEmpty ?? true)) return 'Password awal wajib diisi.';
                      if ((value?.isNotEmpty ?? false) && (value?.length ?? 0) < 8) return 'Password minimal 8 karakter.';
                      return null;
                    },
                  ),
                  const Divider(height: 24),
                  DropdownButtonFormField<String>(
                    initialValue: _facultyValue,
                    isExpanded: true,
                    decoration: const InputDecoration(
                      labelText: 'Fakultas *',
                      prefixIcon: Icon(Icons.account_balance_outlined),
                      border: OutlineInputBorder(),
                    ),
                    items: _facultyOptions.map((name) => DropdownMenuItem<String>(value: name, child: Text(name, overflow: TextOverflow.ellipsis))).toList(),
                    onChanged: _submitting ? null : (value) => setState(() {
                      if (value != _facultyValue) { _programValue = null; _lecturerId = null; }
                      _facultyValue = value;
                    }),
                    validator: (value) => value == null || value.isEmpty ? 'Pilih fakultas.' : null,
                  ),
                  Align(
                    alignment: Alignment.centerRight,
                    child: TextButton.icon(
                      onPressed: _submitting ? null : () => _addReference('fakultas'),
                      icon: const Icon(Icons.add, size: 17),
                      label: const Text('Tambah fakultas'),
                    ),
                  ),
                  DropdownButtonFormField<String>(
                    initialValue: _programValue,
                    isExpanded: true,
                    decoration: InputDecoration(
                      labelText: _facultyValue == null ? 'Pilih fakultas terlebih dahulu' : 'Program studi *',
                      prefixIcon: const Icon(Icons.menu_book_outlined),
                      border: const OutlineInputBorder(),
                    ),
                    items: _programOptions
                        .map((name) => DropdownMenuItem<String>(value: name, child: Text(name, overflow: TextOverflow.ellipsis)))
                        .toList(),
                    onChanged: _submitting || _facultyValue == null ? null : (value) => setState(() {
                      if (value != _programValue) _lecturerId = null;
                      _programValue = value;
                    }),
                    validator: (value) => value == null || value.isEmpty ? 'Pilih program studi.' : null,
                  ),
                  Align(
                    alignment: Alignment.centerRight,
                    child: TextButton.icon(
                      onPressed: _submitting ? null : () => _addReference('program-studi'),
                      icon: const Icon(Icons.add, size: 17),
                      label: const Text('Tambah program studi'),
                    ),
                  ),
                  DropdownButtonFormField<int?>(
                    initialValue: _lecturerId,
                    isExpanded: true,
                    decoration: const InputDecoration(
                      labelText: 'Dosen pembimbing *',
                      prefixIcon: Icon(Icons.person_search_outlined),
                      border: OutlineInputBorder(),
                    ),
                    items: _lecturerOptions.map((lecturer) {
                      final id = int.tryParse(lecturer['id']?.toString() ?? '');
                      return DropdownMenuItem<int?>(
                        value: id,
                        child: Text(
                          '${lecturer['nama_lengkap'] ?? 'Dosen'}${(lecturer['nip']?.toString().isNotEmpty ?? false) ? ' • ${lecturer['nip']}' : ''}',
                          overflow: TextOverflow.ellipsis,
                        ),
                      );
                    }).toList(),
                    onChanged: _submitting || _programValue == null ? null : (value) => setState(() => _lecturerId = value),
                    validator: (value) => value == null ? 'Pilih dosen pembimbing sesuai program studi.' : null,
                  ),
                  if (_programValue != null && _lecturerOptions.isEmpty)
                    const Padding(
                      padding: EdgeInsets.only(top: 8),
                      child: Text('Belum ada dosen aktif untuk program studi ini. Tambahkan akun dosen dengan program studi yang sama terlebih dahulu.', style: TextStyle(fontSize: 12, color: Colors.red)),
                    )
                  else if (_lecturerId != null && !selectedLecturerExists)
                    const Padding(
                      padding: EdgeInsets.only(top: 8),
                      child: Text('Dosen yang tersimpan sebelumnya sudah tidak aktif. Pilih dosen aktif yang tersedia.', style: TextStyle(fontSize: 12, color: Colors.orange)),
                    ),
                  const SizedBox(height: 8),
                  TextFormField(
                    controller: _entryYear,
                    keyboardType: TextInputType.number,
                    maxLength: 4,
                    decoration: const InputDecoration(labelText: 'Angkatan (4 digit)'),
                    validator: (value) => value == null || value.isEmpty || RegExp(r'^\d{4}$').hasMatch(value)
                        ? null
                        : 'Angkatan harus terdiri dari 4 angka.',
                  ),
                  const SizedBox(height: 4),
                  TextFormField(
                    controller: _phone,
                    keyboardType: TextInputType.phone,
                    decoration: const InputDecoration(labelText: 'Nomor telepon (opsional)'),
                  ),
                  DropdownButtonFormField<int>(
                    initialValue: _semester,
                    decoration: const InputDecoration(labelText: 'Semester saat ini *'),
                    items: List.generate(14, (index) => DropdownMenuItem(value: index + 1, child: Text('Semester ${index + 1}'))),
                    onChanged: _submitting ? null : (value) => setState(() => _semester = value ?? 7),
                  ),
                  const SizedBox(height: 8),
                  const Align(
                    alignment: Alignment.centerLeft,
                    child: Text(
                      'Daftar program studi, fakultas, dan dosen diambil dari database. Semester akan naik otomatis satu tingkat setiap empat bulan, tetapi admin tetap dapat memilih semester secara manual.',
                      style: TextStyle(fontSize: 12, color: Colors.black54),
                    ),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
      actions: [
        TextButton(onPressed: _submitting ? null : () => Navigator.of(context).pop(false), child: const Text('Batal')),
        FilledButton.icon(
          onPressed: _submitting || app.adminLecturers.isEmpty ? null : _submit,
          icon: _submitting
              ? const SizedBox.square(dimension: 16, child: CircularProgressIndicator(strokeWidth: 2))
              : const Icon(Icons.save_outlined, size: 18),
          label: Text(_submitting ? 'Menyimpan...' : (_isEdit ? 'Simpan perubahan' : 'Simpan mahasiswa')),
        ),
      ],
    );
  }
}


class _AddLecturerDialog extends StatefulWidget {
  const _AddLecturerDialog();

  @override
  State<_AddLecturerDialog> createState() => _AddLecturerDialogState();
}

class _AddLecturerDialogState extends State<_AddLecturerDialog> {
  final _key = GlobalKey<FormState>();
  final _nip = TextEditingController();
  final _name = TextEditingController();
  final _email = TextEditingController();
  final _password = TextEditingController();
  String? _facultyValue;
  String? _programValue;
  bool _saving = false;
  bool _hidePassword = true;

  @override
  void initState() {
    super.initState();
    // Password awal akun dosen demo dibuat konsisten dengan akun dosen contoh.
    _password.text = 'SkripsiTrack#2026';
  }

  List<String> get _facultyOptions {
    final values = [...app.adminFaculties];
    if (_facultyValue != null && !values.contains(_facultyValue)) {
      values.add(_facultyValue!);
    }
    return values;
  }

  List<String> get _programOptions => app.adminPrograms
      .where((item) => item['fakultas']?.toString() == _facultyValue)
      .map((item) => item['nama']?.toString() ?? '')
      .where((name) => name.isNotEmpty)
      .toSet()
      .toList();

  Widget _searchableOptionField({
    required String label,
    required String? selectedValue,
    required List<String> options,
    required ValueChanged<String> onSelected,
    required ValueChanged<String> onEdited,
    required String validationMessage,
    bool enabled = true,
  }) {
    return Autocomplete<String>(
      initialValue: TextEditingValue(text: selectedValue ?? ''),
      displayStringForOption: (option) => option,
      optionsBuilder: (editingValue) {
        final query = editingValue.text.trim().toLowerCase();
        final matches = options.where((option) =>
            query.isEmpty || option.toLowerCase().contains(query));
        return matches;
      },
      onSelected: onSelected,
      optionsViewBuilder: (context, onOptionSelected, foundOptions) {
        final values = foundOptions.toList();
        return Align(
          alignment: Alignment.topLeft,
          child: Material(
            elevation: 5,
            borderRadius: BorderRadius.circular(10),
            clipBehavior: Clip.antiAlias,
            child: ConstrainedBox(
              constraints: BoxConstraints(
                maxHeight: 220,
                maxWidth: MediaQuery.sizeOf(context).width * .78,
              ),
              child: ListView.separated(
                padding: EdgeInsets.zero,
                shrinkWrap: true,
                itemCount: values.length,
                separatorBuilder: (_, _) => const Divider(height: 1),
                itemBuilder: (context, index) {
                  final option = values[index];
                  return ListTile(
                    dense: true,
                    title: Text(option, maxLines: 2, overflow: TextOverflow.ellipsis),
                    onTap: () => onOptionSelected(option),
                  );
                },
              ),
            ),
          ),
        );
      },
      fieldViewBuilder: (context, controller, focusNode, onFieldSubmitted) {
        return TextFormField(
          controller: controller,
          focusNode: focusNode,
          enabled: enabled,
          textInputAction: TextInputAction.search,
          decoration: InputDecoration(
            labelText: label,
            prefixIcon: Icon(label.startsWith('Fakultas')
                ? Icons.account_balance_outlined
                : Icons.menu_book_outlined),
            suffixIcon: const Icon(Icons.search),
            helperText: 'Ketik untuk mencari, lalu pilih dari daftar.',
          ),
          onChanged: onEdited,
          validator: (_) => selectedValue == null ? validationMessage : null,
        );
      },
    );
  }

  @override
  void dispose() {
    _nip.dispose();
    _name.dispose();
    _email.dispose();
    _password.dispose();
    super.dispose();
  }

  String? _required(String? value, String label) =>
      value == null || value.trim().isEmpty ? '$label wajib diisi.' : null;

  Future<void> _save() async {
    if (_saving || !_key.currentState!.validate()) return;
    setState(() => _saving = true);
    final result = await app.createLecturer({
      'nip': _nip.text.trim(),
      'nama_lengkap': _name.text.trim(),
      'email': _email.text.trim(),
      'password': _password.text,
      if (_programValue != null) 'program_studi': _programValue,
      if (_facultyValue != null) 'fakultas': _facultyValue,
    });
    if (!mounted) return;
    if (result['success'] == true) {
      Navigator.of(context).pop(true);
    } else {
      setState(() => _saving = false);
      toast(context, result['message']?.toString() ?? 'Akun dosen gagal dibuat.');
    }
  }

  @override
  Widget build(BuildContext context) => AlertDialog(
    title: const Text('Tambah akun dosen'),
    content: SizedBox(
      width: 440,
      child: ConstrainedBox(
        constraints: BoxConstraints(maxHeight: MediaQuery.sizeOf(context).height * .7),
        child: Form(
          key: _key,
          child: SingleChildScrollView(
            child: Column(mainAxisSize: MainAxisSize.min, children: [
              TextFormField(controller: _nip, decoration: const InputDecoration(labelText: 'NIP *'), validator: (v) => _required(v, 'NIP')),
              const SizedBox(height: 10),
              TextFormField(controller: _name, decoration: const InputDecoration(labelText: 'Nama lengkap *'), validator: (v) => _required(v, 'Nama lengkap')),
              const SizedBox(height: 10),
              TextFormField(controller: _email, keyboardType: TextInputType.emailAddress, decoration: const InputDecoration(labelText: 'Email akun *'), validator: (v) {
                final required = _required(v, 'Email');
                if (required != null) return required;
                return RegExp(r'^[^@\s]+@[^@\s]+\.[^@\s]+$').hasMatch(v!.trim()) ? null : 'Format email tidak valid.';
              }),
              const SizedBox(height: 10),
              TextFormField(controller: _password, obscureText: _hidePassword, decoration: InputDecoration(
                labelText: 'Password awal *',
                helperText: 'Default akun dosen: SkripsiTrack#2026',
                suffixIcon: IconButton(onPressed: () => setState(() => _hidePassword = !_hidePassword), icon: Icon(_hidePassword ? Icons.visibility_outlined : Icons.visibility_off_outlined)),
              ), validator: (v) => v == null || v.length < 8 ? 'Password minimal 8 karakter.' : null),
              const SizedBox(height: 10),
              _searchableOptionField(
                label: 'Fakultas *',
                selectedValue: _facultyValue,
                options: _facultyOptions,
                validationMessage: 'Pilih fakultas dosen dari daftar.',
                onSelected: (value) => setState(() {
                  if (value != _facultyValue) _programValue = null;
                  _facultyValue = value;
                }),
                onEdited: (value) {
                  if (_facultyValue != null && value != _facultyValue) {
                    setState(() {
                      _facultyValue = null;
                      _programValue = null;
                    });
                  }
                },
              ),
              const SizedBox(height: 10),
              if (_facultyValue == null)
                TextFormField(
                  enabled: false,
                  decoration: const InputDecoration(
                    labelText: 'Program studi *',
                    prefixIcon: Icon(Icons.menu_book_outlined),
                    helperText: 'Pilih fakultas terlebih dahulu.',
                  ),
                  validator: (_) => _programValue == null
                      ? 'Pilih fakultas terlebih dahulu.'
                      : null,
                )
              else
                _searchableOptionField(
                  label: 'Program studi *',
                  selectedValue: _programValue,
                  options: _programOptions,
                  validationMessage: 'Pilih program studi dari daftar.',
                  onSelected: (value) => setState(() => _programValue = value),
                  onEdited: (value) {
                    if (_programValue != null && value != _programValue) {
                      setState(() => _programValue = null);
                    }
                  },
                ),
              if (_facultyValue != null && _programOptions.isEmpty)
                const Align(
                  alignment: Alignment.centerLeft,
                  child: Padding(
                    padding: EdgeInsets.only(top: 6),
                    child: Text(
                      'Belum ada program studi untuk fakultas ini. Tambahkan melalui form mahasiswa terlebih dahulu.',
                      style: TextStyle(fontSize: 12, color: Colors.black54),
                    ),
                  ),
                ),
            ]),
          ),
        ),
      ),
    ),
    actions: [
      TextButton(onPressed: _saving ? null : () => Navigator.of(context).pop(false), child: const Text('Batal')),
      FilledButton.icon(onPressed: _saving ? null : _save, icon: _saving ? const SizedBox.square(dimension: 16, child: CircularProgressIndicator(strokeWidth: 2)) : const Icon(Icons.save_outlined), label: Text(_saving ? 'Menyimpan...' : 'Buat akun dosen')),
    ],
  );
}
