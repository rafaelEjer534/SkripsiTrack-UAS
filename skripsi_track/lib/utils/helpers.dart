import 'package:flutter/material.dart';
import '../models/models.dart';
import '../state/app_state.dart';
// ============================================================
// FORMAT
// ============================================================

const bln = [
  'Jan',
  'Feb',
  'Mar',
  'Apr',
  'Mei',
  'Jun',
  'Jul',
  'Agu',
  'Sep',
  'Okt',
  'Nov',
  'Des',
];

String fmtD(DateTime d) => '${d.day} ${bln[d.month - 1]} ${d.year}';

String formatUkuran(int? bytes) {
  if (bytes == null) return 'Ukuran tidak tersedia';
  if (bytes < 1024) return '$bytes B';
  if (bytes < 1024 * 1024) {
    return '${(bytes / 1024).toStringAsFixed(1)} KB';
  }
  return '${(bytes / (1024 * 1024)).toStringAsFixed(2)} MB';
}

// ============================================================
// HELPER TAMPILAN
// ============================================================

bool get isDosen => app.role == Role.dosen;
bool get isAdmin => app.role == Role.admin;

Color stColor(String s) {
  switch (s) {
    case 'Disetujui':
    case 'Selesai':
      return Colors.green;
    case 'Ditolak':
    case 'Perlu Revisi':
      return Colors.red;
    default:
      return Colors.orange;
  }
}

Widget chip(String s) => Container(
      padding: const EdgeInsets.symmetric(horizontal: 10, vertical: 4),
      decoration: BoxDecoration(
        color: stColor(s).withValues(alpha: .15),
        borderRadius: BorderRadius.circular(20),
      ),
      child: Text(
        s,
        style: TextStyle(
          color: stColor(s),
          fontSize: 12,
          fontWeight: FontWeight.w600,
        ),
      ),
    );

void toast(BuildContext c, String s) {
  ScaffoldMessenger.of(c).showSnackBar(
    SnackBar(
      content: Text(s),
      behavior: SnackBarBehavior.floating,
      width: MediaQuery.sizeOf(c).width >= 700 ? 560 : null,
    ),
  );
}

Widget head(BuildContext c, String t) => Padding(
      padding: const EdgeInsets.fromLTRB(0, 16, 0, 8),
      child: Text(t, style: Theme.of(c).textTheme.titleMedium),
    );

Widget stat(IconData i, String v, String l) => Expanded(
      child: Card(
        child: Padding(
          padding: const EdgeInsets.symmetric(vertical: 12),
          child: Column(
            children: [
              Icon(i),
              Text(
                v,
                style: const TextStyle(
                  fontSize: 22,
                  fontWeight: FontWeight.bold,
                ),
              ),
              Text(
                l,
                style: const TextStyle(fontSize: 11),
                textAlign: TextAlign.center,
              ),
            ],
          ),
        ),
      ),
    );

/// Widget yang otomatis rebuild saat [app] berubah.
class Live extends StatelessWidget {
  final WidgetBuilder b;

  const Live(this.b, {super.key});

  @override
  Widget build(BuildContext c) =>
      ListenableBuilder(listenable: app, builder: (c, _) => b(c));
}
