import 'package:flutter/material.dart';
import 'package:google_fonts/google_fonts.dart';
import 'api.dart';
import 'pages.dart';
import 'login.dart';

const cream = Color(0xFFE2DCCE);
const brown = Color(0xFF312023);
const orange = Color(0xFFFF2A00);
const background = Color(0xFFF7F5F0);
const muted = Color(0xFF898078);

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await Api.load();
  runApp(MaterialApp(
    title: 'QR Documents',
    debugShowCheckedModeBanner: false,
    theme: ThemeData(
      colorScheme: ColorScheme.fromSeed(
          seedColor: orange, primary: orange, surface: Colors.white),
      scaffoldBackgroundColor: cream,
      textTheme: GoogleFonts.manropeTextTheme()
          .apply(bodyColor: brown, displayColor: brown),
      appBarTheme:
          const AppBarTheme(backgroundColor: brown, foregroundColor: cream),
      inputDecorationTheme: InputDecorationTheme(
        filled: true,
        fillColor: Colors.white,
        border: OutlineInputBorder(borderRadius: BorderRadius.circular(8)),
      ),
      filledButtonTheme: FilledButtonThemeData(
        style: FilledButton.styleFrom(
            minimumSize: const Size.fromHeight(50),
            shape:
                RoundedRectangleBorder(borderRadius: BorderRadius.circular(8))),
      ),
    ),
    home: Api.token == null ? const LoginPage() : const Shell(),
  ));
}

void showMessage(BuildContext context, Object error) {
  ScaffoldMessenger.of(context).showSnackBar(SnackBar(
      backgroundColor: brown,
      content: Text('$error'.replaceFirst('Exception: ', ''))));
}
