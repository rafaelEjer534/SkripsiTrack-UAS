import 'dart:async';

import 'package:flutter/material.dart';

import '../models/models.dart';
import '../state/app_state.dart';
import '../utils/helpers.dart';
import 'dashboard_page.dart';
import 'admin_mahasiswa_page.dart';
import 'bimbingan_page.dart';
import 'mahasiswa_page.dart';
import 'notif_page.dart';
import 'profil_page.dart';
import 'progress_page.dart';

class Shell extends StatefulWidget {
  const Shell({super.key});

  @override
  State<Shell> createState() => _ShellState();
}

class _ShellState extends State<Shell> with WidgetsBindingObserver {
  int i = 0;
  Timer? _notificationTimer;
  bool _checkingNotifications = false;

  @override
  void initState() {
    super.initState();
    WidgetsBinding.instance.addObserver(this);
    _startNotificationPolling();
  }

  @override
  void dispose() {
    _notificationTimer?.cancel();
    WidgetsBinding.instance.removeObserver(this);
    super.dispose();
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      _startNotificationPolling();
      _checkNotifications();
    } else {
      _notificationTimer?.cancel();
      _notificationTimer = null;
    }
  }

  void _startNotificationPolling() {
    _notificationTimer?.cancel();
    _notificationTimer = Timer.periodic(
      const Duration(seconds: 15),
      (_) => _checkNotifications(),
    );
  }

  Future<void> _checkNotifications() async {
    if (!mounted || _checkingNotifications || !app.isAuthenticated) return;
    _checkingNotifications = true;
    try {
      final fresh = await app.refreshNotifications();
      if (!mounted || fresh.isEmpty) return;
      final newest = fresh.first;
      ScaffoldMessenger.of(context)
        ..hideCurrentSnackBar()
        ..showSnackBar(
          SnackBar(
            duration: const Duration(seconds: 7),
            width: MediaQuery.sizeOf(context).width >= 700 ? 560 : null,
            content: Column(
              mainAxisSize: MainAxisSize.min,
              crossAxisAlignment: CrossAxisAlignment.start,
              children: [
                Text(newest.judul, style: const TextStyle(fontWeight: FontWeight.bold)),
                if (newest.isi.isNotEmpty) Text(newest.isi, maxLines: 2, overflow: TextOverflow.ellipsis),
              ],
            ),
            action: SnackBarAction(
              label: 'Buka',
              onPressed: () => Navigator.push(
                context,
                MaterialPageRoute(builder: (_) => const NotifPage()),
              ),
            ),
          ),
        );
    } finally {
      _checkingNotifications = false;
    }
  }

  @override
  Widget build(BuildContext context) {
    return ListenableBuilder(
      listenable: app,
      builder: (c, _) {
        final blockedStudent = app.role == Role.mahasiswa && !app.isStudentEligible;
        if (blockedStudent) {
          return _StudentAccessBlocked(semester: app.currentSemester);
        }

        final pages = isAdmin
            ? [const AdminMahasiswaPage(), const ProfilPage()]
            : isDosen
                ? [
                    const Dashboard(),
                    const MahasiswaPage(),
                    const BimbinganPage(),
                    const ProfilPage(),
                  ]
                : [
                    const Dashboard(),
                    const BimbinganPage(),
                    const ProgressPage(),
                    const ProfilPage(),
                  ];

        const dash = NavigationDestination(
          icon: Icon(Icons.dashboard_outlined),
          label: 'Beranda',
        );
        const bimbingan = NavigationDestination(
          icon: Icon(Icons.calendar_month_outlined),
          label: 'Bimbingan',
        );
        const prof = NavigationDestination(
          icon: Icon(Icons.person_outline),
          label: 'Profil',
        );

        final dests = isAdmin
            ? [
                const NavigationDestination(
                  icon: Icon(Icons.manage_accounts_outlined),
                  label: 'Akses',
                ),
                prof,
              ]
            : isDosen
                ? [
                    dash,
                    const NavigationDestination(
                      icon: Icon(Icons.groups_outlined),
                      label: 'Mahasiswa',
                    ),
                    bimbingan,
                    prof,
                  ]
                : [
                    dash,
                    bimbingan,
                    const NavigationDestination(
                      icon: Icon(Icons.checklist),
                      label: 'Progress',
                    ),
                    prof,
                  ];

        final unread = app.myNotifs.where((n) => !n.read).length;

        if (i >= pages.length) i = 0;

        return Scaffold(
          appBar: AppBar(
            title: Text(
              isAdmin ? 'SkripsiTrack • Admin' : isDosen ? 'SkripsiTrack • Dosen' : 'SkripsiTrack',
            ),
            actions: [
              IconButton(
                  onPressed: () => Navigator.push(
                    c,
                    MaterialPageRoute(builder: (_) => const NotifPage()),
                  ),
                  icon: Badge(
                    isLabelVisible: unread > 0,
                    label: Text('$unread'),
                    child: const Icon(Icons.notifications_outlined),
                  ),
                ),
            ],
          ),
          body: Column(
            children: [
              if (app.loading) const LinearProgressIndicator(minHeight: 2),
              if (app.lastError != null)
                MaterialBanner(
                  content: Text(app.lastError!),
                  leading: const Icon(Icons.cloud_off_outlined),
                  actions: [
                    TextButton(
                      onPressed: () => app.loadData(),
                      child: const Text('Coba lagi'),
                    ),
                  ],
                ),
              Expanded(child: pages[i]),
            ],
          ),
          bottomNavigationBar: NavigationBar(
            selectedIndex: i,
            onDestinationSelected: (v) {
              setState(() => i = v);
              // Saat mahasiswa membuka tab Progress, ambil data terbaru dari
              // backend agar persetujuan dosen selalu tercermin di checklist.
              if (app.role == Role.mahasiswa && v == 2) {
                app.loadData();
              }
            },
            destinations: dests,
          ),
        );
      },
    );
  }
}


class _StudentAccessBlocked extends StatelessWidget {
  final int semester;

  const _StudentAccessBlocked({required this.semester});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text('Akses SkripsiTrack')),
      body: Center(
        child: SingleChildScrollView(
          padding: const EdgeInsets.all(24),
          child: ConstrainedBox(
            constraints: const BoxConstraints(maxWidth: 460),
            child: Card(
              child: Padding(
                padding: const EdgeInsets.all(22),
                child: Column(
                  mainAxisSize: MainAxisSize.min,
                  children: [
                    Icon(Icons.lock_outline_rounded, size: 64, color: Theme.of(context).colorScheme.primary),
                    const SizedBox(height: 14),
                    Text('Akses belum tersedia', style: Theme.of(context).textTheme.titleLarge),
                    const SizedBox(height: 8),
                    Text(
                      'Semester Anda saat ini adalah $semester. SkripsiTrack hanya dapat digunakan mulai semester 7. Silakan hubungi admin kampus untuk memperbarui data semester Anda.',
                      textAlign: TextAlign.center,
                    ),
                    const SizedBox(height: 18),
                    FilledButton.icon(
                      onPressed: () => app.logout(),
                      icon: const Icon(Icons.logout),
                      label: const Text('Keluar'),
                    ),
                  ],
                ),
              ),
            ),
          ),
        ),
      ),
    );
  }
}
