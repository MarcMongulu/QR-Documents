import 'package:flutter/material.dart';
import 'api.dart';
import 'package:flutter/services.dart';
import 'package:google_fonts/google_fonts.dart';
import 'package:url_launcher/url_launcher.dart';
import 'pages.dart';
import 'main.dart';

class LoginPage extends StatefulWidget {
  const LoginPage({super.key});
  @override
  State<LoginPage> createState() => _LoginPageState();
}

class _LoginPageState extends State<LoginPage> {
  final email = TextEditingController();
  final password = TextEditingController();
  bool busy = false, hidden = true;

  Future<void> submit() async {
    setState(() => busy = true);
    try {
      await Api.login(Api.server, email.text, password.text);
      if (!mounted) return;
      Navigator.pushReplacement(
          context, MaterialPageRoute(builder: (_) => const Shell()));
    } catch (e) {
      if (mounted) showMessage(context, e);
    }
    if (mounted) setState(() => busy = false);
  }

  // Réglage caché : appui long sur « QR DOCUMENTS »
  Future<void> editServer() async {
    var value = Api.server;
    final result = await showDialog<String>(
        context: context,
        builder: (c) => AlertDialog(
              title: const Text('Adresse du serveur'),
              content: TextFormField(
                  initialValue: value,
                  keyboardType: TextInputType.url,
                  onChanged: (v) => value = v),
              actions: [
                TextButton(
                    onPressed: () => Navigator.pop(c, value),
                    child: const Text('Enregistrer')),
              ],
            ));
    if (result != null && result.trim().isNotEmpty) Api.server = result.trim();
  }

  @override
  Widget build(BuildContext context) => AnnotatedRegion(
        value: SystemUiOverlayStyle.dark,
        child: Scaffold(
          body: SafeArea(
            child: ListView(padding: const EdgeInsets.all(22), children: [
              GestureDetector(
                onLongPress: editServer,
                child: const Text('QR  DOCUMENTS',
                    style:
                        TextStyle(fontSize: 18, fontWeight: FontWeight.w800)),
              ),
              const SizedBox(height: 36),
              const Text('—  ADMINISTRATION',
                  style:
                      TextStyle(color: orange, letterSpacing: 3, fontSize: 12)),
              const SizedBox(height: 12),
              const Text('Bienvenue dans votre espace',
                  style: TextStyle(
                      fontSize: 38, height: 1.05, fontWeight: FontWeight.w700)),
              Text('de gestion.',
                  style: GoogleFonts.cormorantGaramond(
                      fontSize: 46,
                      color: orange,
                      fontStyle: FontStyle.italic)),
              const SizedBox(height: 24),
              field(email, 'Adresse e-mail / Identifiant'),
              field(password, 'Mot de passe', secret: true),
              FilledButton(
                  onPressed: busy ? null : submit,
                  child: Text(busy ? 'Connexion…' : 'Se connecter')),
              const SizedBox(height: 28),
              TextButton(
                  onPressed: () => launchUrl(
                      Uri.parse('https://marcmongulu.github.io/portfolio/'),
                      mode: LaunchMode.externalApplication),
                  child: const Text('Développé par Marc MONGULU',
                      style: TextStyle(color: muted, fontSize: 12))),
            ]),
          ),
        ),
      );

  Widget field(TextEditingController controller, String label,
          {bool secret = false}) =>
      Padding(
        padding: const EdgeInsets.only(bottom: 16),
        child: TextField(
          controller: controller,
          obscureText: secret && hidden,
          autocorrect: false,
          decoration: InputDecoration(
            labelText: label,
            suffixIcon: secret
                ? TextButton(
                    onPressed: () => setState(() => hidden = !hidden),
                    child: Text(hidden ? 'Afficher' : 'Masquer'))
                : null,
          ),
        ),
      );
}
