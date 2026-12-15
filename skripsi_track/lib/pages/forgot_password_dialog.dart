import 'package:flutter/material.dart';

import '../services/api_service.dart';
import '../utils/helpers.dart';

Future<void> showForgotPasswordFlow(
  BuildContext context, {
  String initialIdentifier = '',
}) async {
  final identifier = TextEditingController(text: initialIdentifier);
  final requested = await showDialog<bool>(
    context: context,
    builder: (_) => _RequestResetDialog(identifier: identifier),
  );
  if (!context.mounted || requested != true) {
    identifier.dispose();
    return;
  }

  final reset = await showDialog<bool>(
    context: context,
    builder: (_) => _CompleteResetDialog(identifier: identifier.text.trim()),
  );
  identifier.dispose();
  if (!context.mounted) return;
  if (reset == true) {
    toast(context, 'Password berhasil diatur ulang. Silakan login dengan password baru.');
  }
}

class _RequestResetDialog extends StatefulWidget {
  final TextEditingController identifier;

  const _RequestResetDialog({required this.identifier});

  @override
  State<_RequestResetDialog> createState() => _RequestResetDialogState();
}

class _RequestResetDialogState extends State<_RequestResetDialog> {
  bool _sending = false;

  Future<void> _send() async {
    if (_sending) return;
    final value = widget.identifier.text.trim();
    if (value.isEmpty) {
      toast(context, 'Masukkan NIM, NIP, atau email admin terlebih dahulu.');
      return;
    }

    setState(() => _sending = true);
    final result = await ApiService.requestPasswordReset(value);
    if (!mounted) return;
    setState(() => _sending = false);
    if (result['success'] == true) {
      Navigator.of(context).pop(true);
    } else {
      toast(context, result['message']?.toString() ?? 'Permintaan kode gagal diproses.');
    }
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: const Text('Lupa password'),
      content: SizedBox(
        width: 420,
        child: Column(
          mainAxisSize: MainAxisSize.min,
          crossAxisAlignment: CrossAxisAlignment.start,
          children: [
            const Text('Masukkan NIM mahasiswa, NIP dosen, atau email admin. Kode verifikasi akan dikirim ke email yang terdaftar pada akun.'),
            const SizedBox(height: 14),
            TextField(
              controller: widget.identifier,
              enabled: !_sending,
              autofocus: true,
              decoration: const InputDecoration(
                labelText: 'NIM / NIP / Email admin',
                border: OutlineInputBorder(),
                prefixIcon: Icon(Icons.badge_outlined),
              ),
            ),
          ],
        ),
      ),
      actions: [
        TextButton(
          onPressed: _sending ? null : () => Navigator.of(context).pop(false),
          child: const Text('Batal'),
        ),
        FilledButton.icon(
          onPressed: _sending ? null : _send,
          icon: _sending
              ? const SizedBox.square(dimension: 16, child: CircularProgressIndicator(strokeWidth: 2))
              : const Icon(Icons.email_outlined),
          label: Text(_sending ? 'Mengirim...' : 'Kirim kode'),
        ),
      ],
    );
  }
}

class _CompleteResetDialog extends StatefulWidget {
  final String identifier;

  const _CompleteResetDialog({required this.identifier});

  @override
  State<_CompleteResetDialog> createState() => _CompleteResetDialogState();
}

class _CompleteResetDialogState extends State<_CompleteResetDialog> {
  final _formKey = GlobalKey<FormState>();
  final _otp = TextEditingController();
  final _password = TextEditingController();
  final _confirm = TextEditingController();
  bool _saving = false;
  bool _obscure = true;

  @override
  void dispose() {
    _otp.dispose();
    _password.dispose();
    _confirm.dispose();
    super.dispose();
  }

  Future<void> _reset() async {
    if (_saving || !_formKey.currentState!.validate()) return;
    setState(() => _saving = true);
    final result = await ApiService.resetPassword(
      identifier: widget.identifier,
      otp: _otp.text,
      password: _password.text,
      confirmPassword: _confirm.text,
    );
    if (!mounted) return;
    if (result['success'] == true) {
      Navigator.of(context).pop(true);
      return;
    }
    setState(() => _saving = false);
    toast(context, result['message']?.toString() ?? 'Password gagal diatur ulang.');
  }

  @override
  Widget build(BuildContext context) {
    return AlertDialog(
      title: const Text('Buat password baru'),
      content: SizedBox(
        width: 420,
        child: Form(
          key: _formKey,
          child: SingleChildScrollView(
            child: Column(
              mainAxisSize: MainAxisSize.min,
              children: [
                const Text('Masukkan 6 angka yang dikirim ke email akun. Kode berlaku selama 10 menit.'),
                const SizedBox(height: 12),
                TextFormField(
                  controller: _otp,
                  enabled: !_saving,
                  keyboardType: TextInputType.number,
                  maxLength: 6,
                  decoration: const InputDecoration(
                    labelText: 'Kode verifikasi',
                    border: OutlineInputBorder(),
                    prefixIcon: Icon(Icons.verified_user_outlined),
                  ),
                  validator: (value) => value == null || !RegExp(r'^\d{6}$').hasMatch(value.trim())
                      ? 'Kode harus terdiri dari 6 angka.'
                      : null,
                ),
                const SizedBox(height: 8),
                TextFormField(
                  controller: _password,
                  enabled: !_saving,
                  obscureText: _obscure,
                  decoration: InputDecoration(
                    labelText: 'Password baru',
                    border: const OutlineInputBorder(),
                    prefixIcon: const Icon(Icons.lock_outline),
                    suffixIcon: IconButton(
                      onPressed: () => setState(() => _obscure = !_obscure),
                      icon: Icon(_obscure ? Icons.visibility_outlined : Icons.visibility_off_outlined),
                    ),
                  ),
                  validator: (value) => value == null || value.length < 8
                      ? 'Password minimal 8 karakter.'
                      : null,
                ),
                const SizedBox(height: 12),
                TextFormField(
                  controller: _confirm,
                  enabled: !_saving,
                  obscureText: _obscure,
                  decoration: const InputDecoration(
                    labelText: 'Konfirmasi password baru',
                    border: OutlineInputBorder(),
                    prefixIcon: Icon(Icons.lock_reset_outlined),
                  ),
                  validator: (value) => value != _password.text
                      ? 'Konfirmasi password tidak sama.'
                      : null,
                ),
              ],
            ),
          ),
        ),
      ),
      actions: [
        TextButton(
          onPressed: _saving ? null : () => Navigator.of(context).pop(false),
          child: const Text('Batal'),
        ),
        FilledButton.icon(
          onPressed: _saving ? null : _reset,
          icon: _saving
              ? const SizedBox.square(dimension: 16, child: CircularProgressIndicator(strokeWidth: 2))
              : const Icon(Icons.lock_reset_outlined),
          label: Text(_saving ? 'Menyimpan...' : 'Atur ulang password'),
        ),
      ],
    );
  }
}
