import 'package:flutter/material.dart';
import '../state/app_state.dart';
import 'forgot_password_dialog.dart';

class LoginPage extends StatefulWidget {
  const LoginPage({super.key});

  @override
  State<LoginPage> createState() => _LoginPageState();
}

class _LoginPageState extends State<LoginPage> {
  final identifier = TextEditingController();
  final password = TextEditingController();
  bool submitting = false;
  bool obscurePassword = true;

  @override
  void dispose() {
    identifier.dispose();
    password.dispose();
    super.dispose();
  }

  Future<void> submit() async {
    if (identifier.text.trim().isEmpty || password.text.isEmpty) {
      ScaffoldMessenger.of(context).showSnackBar(
        const SnackBar(content: Text('Masukkan NIM, NIP')),
      );
      return;
    }

    setState(() => submitting = true);
    final result = await app.login(
      identifier: identifier.text,
      password: password.text,
    );
    if (!mounted) return;
    setState(() => submitting = false);

    if (result['success'] != true) {
      ScaffoldMessenger.of(context).showSnackBar(
        SnackBar(content: Text(result['message']?.toString() ?? 'Login gagal.')),
      );
    }
  }

  @override
  Widget build(BuildContext context) {
    final cs = Theme.of(context).colorScheme;

    return Scaffold(
      body: SafeArea(
        child: Center(
          child: SingleChildScrollView(
            padding: const EdgeInsets.all(24),
            child: ConstrainedBox(
              constraints: const BoxConstraints(maxWidth: 440),
              child: Column(
                mainAxisAlignment: MainAxisAlignment.center,
                children: [
                  Icon(Icons.school, size: 80, color: cs.primary),
                  const SizedBox(height: 8),
                  Text('SkripsiTrack', style: Theme.of(context).textTheme.headlineMedium),
                  const Text('Jadwal, catatan & progress bimbingan skripsi'),
                  const SizedBox(height: 32),
                  TextField(
                    controller: identifier,
                    textInputAction: TextInputAction.next,
                    decoration: const InputDecoration(
                      labelText: 'NIM / NIP',
                      border: OutlineInputBorder(),
                      prefixIcon: Icon(Icons.badge),
                    ),
                  ),
                  const SizedBox(height: 12),
                  TextField(
                    controller: password,
                    obscureText: obscurePassword,
                    onSubmitted: (_) => submitting ? null : submit(),
                    decoration: InputDecoration(
                      labelText: 'Password',
                      border: const OutlineInputBorder(),
                      prefixIcon: const Icon(Icons.lock),
                      suffixIcon: IconButton(
                        onPressed: () => setState(() => obscurePassword = !obscurePassword),
                        icon: Icon(obscurePassword ? Icons.visibility : Icons.visibility_off),
                      ),
                    ),
                  ),
                  const SizedBox(height: 8),
                  Align(
                    alignment: Alignment.centerRight,
                    child: TextButton.icon(
                      onPressed: submitting
                          ? null
                          : () => showForgotPasswordFlow(
                                context,
                                initialIdentifier: identifier.text.trim(),
                              ),
                      icon: const Icon(Icons.lock_reset_outlined, size: 18),
                      label: const Text('Lupa password?'),
                    ),
                  ),
                  const SizedBox(height: 8),
                  SizedBox(
                    width: double.infinity,
                    child: FilledButton.icon(
                      onPressed: submitting ? null : submit,
                      icon: submitting
                          ? const SizedBox.square(
                              dimension: 18,
                              child: CircularProgressIndicator(strokeWidth: 2),
                            )
                          : const Icon(Icons.login),
                      label: Text(submitting ? 'Memproses...' : 'Masuk'),
                    ),
                  ),
                  const SizedBox(height: 12),
                  const Text(
                    'login dengan NIM,NIP.',
                    textAlign: TextAlign.center,
                    style: TextStyle(fontSize: 12),
                  ),
                ],
              ),
            ),
          ),
        ),
      ),
    );
  }
}
