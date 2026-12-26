import 'dart:convert';
import 'package:flutter/material.dart';
import 'package:http/http.dart' as http;
import 'api.dart';
import 'main.dart';
import 'pages.dart';

class AdminsPage extends StatefulWidget {
  const AdminsPage({super.key});
  @override
  State<AdminsPage> createState() => _AdminsPageState();
}

class _AdminsPageState extends State<AdminsPage> {
  Map data = {'admins': [], 'documents': []};

  @override
  void initState() {
    super.initState();
    load();
  }

  Future<Map> send([Map<String, String>? body]) async {
    final uri = Api.url('users.php');
    final r = await (body == null
            ? http.get(uri, headers: Api.headers)
            : http.post(uri, headers: Api.headers, body: body))
        .timeout(Api.limit);
    final result = jsonDecode(r.body) as Map;
    if (r.statusCode >= 400) throw Exception(result['error']);
    return result;
  }

  Future<void> load() async {
    try {
      final result = await send();
      if (mounted) setState(() => data = result);
    } catch (e) {
      if (mounted) showMessage(context, e);
    }
  }

  Future<void> remove(String action, int id, String question) async {
    if (!await confirm(context, question) || !mounted) return;
    await run(context, () => send({'action': action, 'id': '$id'}), load);
  }

  Future<void> add() async {
    var name = '', email = '', password = '';
    final ok = await showDialog<bool>(
        context: context,
        builder: (c) => AlertDialog(
              title: const Text('Nouvel administrateur'),
              content: SingleChildScrollView(
                child: Column(mainAxisSize: MainAxisSize.min, children: [
                  TextField(
                      decoration: const InputDecoration(labelText: 'Nom'),
                      onChanged: (v) => name = v),
                  const SizedBox(height: 10),
                  TextField(
                      keyboardType: TextInputType.emailAddress,
                      decoration: const InputDecoration(labelText: 'E-mail'),
                      onChanged: (v) => email = v),
                  const SizedBox(height: 10),
                  TextField(
                      obscureText: true,
                      decoration: const InputDecoration(
                          labelText: 'Mot de passe (10 min.)'),
                      onChanged: (v) => password = v),
                ]),
              ),
              actions: [
                TextButton(
                    onPressed: () => Navigator.pop(c, true),
                    child: const Text('Ajouter')),
              ],
            ));
    if (ok != true || !mounted) return;
    await run(
        context,
        () => send({
              'action': 'create',
              'username': name,
              'email': email,
              'password': password
            }),
        load);
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: const Text('Administrateurs')),
        floatingActionButton: FloatingActionButton(
            onPressed: add, child: const Icon(Icons.person_add)),
        body: RefreshIndicator(
          onRefresh: load,
          child: ListView(
              padding: const EdgeInsets.fromLTRB(12, 12, 12, 90),
              children: [
                for (final a in data['admins'])
                  box(ListTile(
                    title: Text(a['username']),
                    subtitle: Text(a['email']),
                    trailing: a['role'] == 'super'
                        ? const Text('Super', style: TextStyle(color: orange))
                        : IconButton(
                            icon: const Icon(Icons.delete),
                            onPressed: () => remove('delete_admin', a['id'],
                                'Supprimer ce compte et tous ses documents ?')),
                  )),
                const Padding(
                    padding: EdgeInsets.fromLTRB(4, 20, 4, 8),
                    child: Text('Documents des autres',
                        style: TextStyle(
                            fontSize: 20, fontWeight: FontWeight.w800))),
                for (final d in data['documents'])
                  box(ListTile(
                    title: Text(d['name']),
                    subtitle: Text('Envoyé par ${d['username']}'),
                    onTap: () => openDoc(context, d),
                    trailing: IconButton(
                        icon: const Icon(Icons.delete_forever, color: orange),
                        onPressed: () => remove('delete_document', d['id'],
                            'Supprimer définitivement ?')),
                  )),
              ]),
        ),
      );
}
