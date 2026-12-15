import 'package:flutter/material.dart';

import '../state/app_state.dart';
import '../utils/helpers.dart';

class ProfilPage extends StatefulWidget {
  const ProfilPage({super.key});

  @override
  State<ProfilPage> createState() => _ProfilPageState();
}

class _ProfilPageState extends State<ProfilPage> {

  @override
  Widget build(BuildContext c) {
    final user = app.currentUser ?? <String, dynamic>{};
    final dosen = isDosen;
    final admin = isAdmin;
    final profile = admin
        ? <String, dynamic>{}
        : dosen
            ? (user['dosen'] is Map ? Map<String, dynamic>.from(user['dosen'] as Map) : <String, dynamic>{})
            : (user['mahasiswa'] is Map ? Map<String, dynamic>.from(user['mahasiswa'] as Map) : <String, dynamic>{});
    final nama = profile['nama_lengkap']?.toString() ?? user['name']?.toString() ?? 'Pengguna';
    final identity = admin
        ? user['email']?.toString() ?? '-'
        : dosen
            ? profile['nip']?.toString() ?? '-'
            : profile['nim']?.toString() ?? '-';
    final program = admin
        ? 'Administrator SkripsiTrack'
        : dosen
            ? profile['bidang_keahlian']?.toString() ?? profile['program_studi']?.toString() ?? '-'
            : profile['program_studi']?.toString() ?? '-';
    final supervisor = profile['dosen'] is Map
        ? (Map<String, dynamic>.from(profile['dosen'] as Map)['nama_lengkap']?.toString() ??
            profile['nama_dosen_pembimbing']?.toString() ?? '-')
        : profile['nama_dosen_pembimbing']?.toString() ?? '-';

    return ListView(
      padding: const EdgeInsets.all(16),
      children: [
        const Center(
          child: CircleAvatar(radius: 44, child: Icon(Icons.person, size: 44)),
        ),
        const SizedBox(height: 12),
        Center(child: Text(nama, style: Theme.of(c).textTheme.titleLarge)),
        const SizedBox(height: 16),
        ListTile(
          leading: const Icon(Icons.badge),
          title: Text(admin ? 'Email admin' : dosen ? 'NIP' : 'NIM'),
          subtitle: Text(identity),
        ),
        ListTile(
          leading: const Icon(Icons.apartment),
          title: Text(admin ? 'Jabatan' : dosen ? 'Bidang Keahlian / Program Studi' : 'Program Studi'),
          subtitle: Text(program),
        ),
        if (!dosen && !admin)
          ListTile(
            leading: const Icon(Icons.school_outlined),
            title: const Text('Semester'),
            subtitle: Text('Semester ${app.currentSemester}'),
          ),
        if (!dosen && !admin)
          ListTile(
            leading: const Icon(Icons.supervisor_account),
            title: const Text('Dosen Pembimbing'),
            subtitle: Text(supervisor),
          ),
        ListTile(
          leading: const Icon(Icons.email_outlined),
          title: const Text('Email akun'),
          subtitle: Text(user['email']?.toString() ?? '-'),
        ),
        const Divider(),
        const ListTile(
          leading: Icon(Icons.notifications_active_outlined),
          title: Text('Notifikasi aplikasi'),
          subtitle: Text('Notifikasi aktivitas tersimpan pada menu lonceng di bagian atas.'),
        ),
        OutlinedButton.icon(
          onPressed: () async => app.logout(),
          icon: const Icon(Icons.logout),
          label: const Text('Logout'),
        ),
      ],
    );
  }
}

