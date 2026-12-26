import 'dart:io';
import 'package:file_selector/file_selector.dart';
import 'package:flutter/material.dart';
import 'package:flutter_file_dialog/flutter_file_dialog.dart';
import 'package:open_filex/open_filex.dart';
import 'package:path_provider/path_provider.dart';
import 'package:qr_flutter/qr_flutter.dart';
import 'api.dart';
import 'documents.dart';
import 'login.dart';
import 'main.dart';
import 'users.dart';

Future<bool> confirm(BuildContext context, String text) async =>
    await showDialog<bool>(
        context: context,
        builder: (c) => AlertDialog(title: Text(text), actions: [
              TextButton(
                  onPressed: () => Navigator.pop(c, false),
                  child: const Text('Annuler')),
              TextButton(
                  onPressed: () => Navigator.pop(c, true),
                  child: const Text('Confirmer')),
            ])) ??
    false;

Future<String?> askName(BuildContext context, [String initial = '']) {
  var value = initial;
  return showDialog<String>(
      context: context,
      builder: (c) => AlertDialog(
            title: const Text('Nom du dossier'),
            content: TextFormField(
                initialValue: initial,
                autofocus: true,
                onChanged: (v) => value = v),
            actions: [
              TextButton(
                  onPressed: () => Navigator.pop(c, value),
                  child: const Text('Enregistrer')),
            ],
          ));
}

Future<void> run(BuildContext context, Future<dynamic> Function() action,
    VoidCallback done) async {
  try {
    await action();
    done();
  } catch (e) {
    if (context.mounted) showMessage(context, e);
  }
}

Future<File> fetchDoc(BuildContext context, Map doc) async {
  showMessage(context, 'Téléchargement…');
  final dir = await getTemporaryDirectory();
  final safe = '${doc['name']}'.replaceAll(RegExp(r'[/\\]'), '_');
  final file = File('${dir.path}/$safe');
  await Api.download(doc['id'], file);
  return file;
}

Future<void> openDoc(BuildContext context, Map doc) async {
  try {
    final file = await fetchDoc(context, doc);
    final result = await OpenFilex.open(file.path);
    if (result.type != ResultType.done && context.mounted) {
      showMessage(context, 'Aucune application ne peut ouvrir ce fichier.');
    }
  } catch (e) {
    if (context.mounted) showMessage(context, e);
  }
}

Future<void> saveDoc(BuildContext context, Map doc) async {
  try {
    final file = await fetchDoc(context, doc);
    final saved = await FlutterFileDialog.saveFile(
        params: SaveFileDialogParams(sourceFilePath: file.path));
    if (saved != null && context.mounted) {
      showMessage(context, 'Document enregistré.');
    }
  } catch (e) {
    if (context.mounted) showMessage(context, e);
  }
}

Future<void> shareDoc(BuildContext context, Map doc) async {
  final days = await showDialog<int>(
      context: context,
      builder: (c) =>
          SimpleDialog(title: const Text('Durée du lien'), children: [
            for (final item in const {
              1: '1 jour',
              7: '7 jours',
              30: '30 jours',
              0: 'Sans expiration'
            }.entries)
              SimpleDialogOption(
                  onPressed: () => Navigator.pop(c, item.key),
                  child: Text(item.value)),
          ]));
  if (days == null || !context.mounted) return;
  try {
    final data = await Api.act('share', doc['id'], '$days');
    if (context.mounted) showQr(context, data['url']);
  } catch (e) {
    if (context.mounted) showMessage(context, e);
  }
}

void showQr(BuildContext context, String link) {
  showDialog(
      context: context,
      builder: (c) => AlertDialog(
            backgroundColor: Colors.white,
            content: SizedBox(
              width: 260,
              child: Column(mainAxisSize: MainAxisSize.min, children: [
                QrImageView(data: link, size: 240),
                SelectableText(link, style: const TextStyle(fontSize: 11)),
              ]),
            ),
          ));
}

Widget box(Widget child) => Card(
    color: Colors.white,
    elevation: 0,
    shape: RoundedRectangleBorder(
        side: const BorderSide(color: Color(0x22312023)),
        borderRadius: BorderRadius.circular(14)),
    child: child);

class DocTile extends StatelessWidget {
  const DocTile(this.doc, this.changed, {super.key});
  final Map doc;
  final VoidCallback changed;

  @override
  Widget build(BuildContext context) {
    final size = doc['size'] as num;
    return box(ListTile(
      leading: Text('${doc['extension']}'.toUpperCase(),
          style: const TextStyle(color: orange, fontSize: 11)),
      title: Text(doc['name'], maxLines: 2, overflow: TextOverflow.ellipsis),
      subtitle: Text(size >= 1048576
          ? '${(size / 1048576).toStringAsFixed(1)} Mo'
          : '${(size / 1024).round()} Ko'),
      onTap: () => openDoc(context, doc),
      trailing: PopupMenuButton<String>(
        onSelected: (choice) async {
          if (choice == 'share') {
            await shareDoc(context, doc);
          } else if (choice == 'save') {
            await saveDoc(context, doc);
          } else if (await confirm(context, 'Mettre à la corbeille ?') &&
              context.mounted) {
            await run(context, () => Api.act('trash', doc['id']), changed);
          }
        },
        itemBuilder: (_) => const [
          PopupMenuItem(
              value: 'save', child: Text('Enregistrer sur le téléphone')),
          PopupMenuItem(value: 'share', child: Text('Partager par QR Code')),
          PopupMenuItem(value: 'trash', child: Text('Supprimer')),
        ],
      ),
    ));
  }
}

class Shell extends StatefulWidget {
  const Shell({super.key});
  @override
  State<Shell> createState() => _ShellState();
}

class _ShellState extends State<Shell> {
  int index = 0;
  @override
  Widget build(BuildContext context) => Scaffold(
        body: KeyedSubtree(
          key: ValueKey(index),
          child: const [
            DataPage('home', 'Tableau de bord'),
            DataPage('folders', 'Dossiers'),
            DocumentsPage(),
            DataPage('shares', 'Partages QR'),
            DataPage('trash', 'Corbeille'),
          ][index],
        ),
        bottomNavigationBar: NavigationBar(
          backgroundColor: Colors.white,
          indicatorColor: cream,
          selectedIndex: index,
          onDestinationSelected: (i) => setState(() => index = i),
          destinations: const [
            NavigationDestination(
                icon: Icon(Icons.grid_view), label: 'Accueil'),
            NavigationDestination(icon: Icon(Icons.folder), label: 'Dossiers'),
            NavigationDestination(
                icon: Icon(Icons.description), label: 'Documents'),
            NavigationDestination(icon: Icon(Icons.qr_code), label: 'Partages'),
            NavigationDestination(icon: Icon(Icons.delete), label: 'Corbeille'),
          ],
        ),
      );
}

class DataPage extends StatefulWidget {
  const DataPage(this.view, this.title, {super.key, this.folder = 0});
  final String view, title;
  final int folder;
  @override
  State<DataPage> createState() => _DataPageState();
}

class _DataPageState extends State<DataPage> {
  Map? data;
  String? error;

  @override
  void initState() {
    super.initState();
    load();
  }

  Future<void> load() async {
    try {
      final result = await Api.view(widget.view, widget.folder);
      if (!mounted) return;
      setState(() {
        data = result;
        error = null;
      });
    } catch (e) {
      if (mounted) setState(() => error = '$e');
    }
  }

  Future<void> act(String action, int id, [String name = '']) =>
      run(context, () => Api.act(action, id, name), load);

  Future<void> newFolder() async {
    final name = await askName(context);
    if (name != null && mounted) {
      await act('folder_create', widget.folder, name);
    }
  }

  Future<void> add() async {
    final file = await openFile();
    if (file == null || !mounted) return;
    await run(
        context, () => Api.upload(file.path, file.name, widget.folder), load);
  }

  Future<void> quit() async {
    try {
      await Api.logout();
    } catch (_) {}
    if (!mounted) return;
    Navigator.pushReplacement(
        context, MaterialPageRoute(builder: (_) => const LoginPage()));
  }

  List<Widget> rows() {
    final d = data!;
    if (widget.view == 'home') {
      return [
        GridView.count(
          crossAxisCount: 2,
          shrinkWrap: true,
          physics: const NeverScrollableScrollPhysics(),
          childAspectRatio: 1.25,
          children: [
            for (final item in const {
              'documents': 'Documents',
              'folders': 'Dossiers',
              'shares': 'Partages actifs',
              'trash': 'Dans la corbeille'
            }.entries)
              box(Padding(
                padding: const EdgeInsets.all(16),
                child: Column(
                    crossAxisAlignment: CrossAxisAlignment.start,
                    mainAxisAlignment: MainAxisAlignment.spaceBetween,
                    children: [
                      Text(item.value, style: const TextStyle(color: muted)),
                      Text('${d[item.key]}',
                          style: const TextStyle(
                              fontSize: 34,
                              color: orange,
                              fontWeight: FontWeight.w800)),
                    ]),
              )),
          ],
        ),
        const Padding(
          padding: EdgeInsets.fromLTRB(4, 20, 4, 8),
          child: Text('Partages récents',
              style: TextStyle(fontSize: 20, fontWeight: FontWeight.w800)),
        ),
        if ((d['recent'] ?? []).isEmpty)
          const Text('Aucun partage pour le moment.'),
        for (final s in d['recent'] ?? [])
          box(ListTile(
            leading: const Icon(Icons.qr_code),
            title:
                Text(s['title'], maxLines: 2, overflow: TextOverflow.ellipsis),
            subtitle: Text('Créé le ${s['date']}'),
            trailing: Text('${s['active']}' == '1' ? 'Actif' : 'Inactif',
                style: TextStyle(
                    color: '${s['active']}' == '1' ? Colors.green : orange,
                    fontWeight: FontWeight.w700)),
          )),
      ];
    }
    if (widget.view == 'shares') {
      return [
        for (final s in d['shares'])
          box(ListTile(
            title: Text(s['title']),
            subtitle: Text(
                '${'${s['expired']}' == '1' ? 'Expiré' : '${s['disabled']}' == '1' ? 'Désactivé' : 'Actif'} · ${s['view_count']} vue(s) · ${s['download_count']} téléch.'),
            onTap: () => showQr(context, s['url']),
            trailing: PopupMenuButton<String>(
              onSelected: (a) => act(a, s['id']),
              itemBuilder: (_) => const [
                PopupMenuItem(
                    value: 'toggle', child: Text('Activer / désactiver')),
                PopupMenuItem(value: 'revoke', child: Text('Révoquer')),
              ],
            ),
          )),
      ];
    }
    if (widget.view == 'trash') {
      return [
        for (final doc in d['documents'])
          box(ListTile(
            title: Text(doc['name']),
            trailing: Row(mainAxisSize: MainAxisSize.min, children: [
              IconButton(
                  tooltip: 'Restaurer',
                  icon: const Icon(Icons.restore),
                  onPressed: () => act('restore', doc['id'])),
              IconButton(
                  tooltip: 'Supprimer définitivement',
                  icon: const Icon(Icons.delete_forever, color: orange),
                  onPressed: () async {
                    if (await confirm(context, 'Supprimer définitivement ?')) {
                      await act('delete', doc['id']);
                    }
                  }),
            ]),
          )),
      ];
    }
    return [
      for (final f in d['folders'])
        box(ListTile(
          leading: const Icon(Icons.folder, color: orange),
          title: Text(f['name']),
          onTap: () => Navigator.push(
              context,
              MaterialPageRoute(
                  builder: (_) =>
                      DataPage('folders', f['name'], folder: f['id']))),
          trailing: PopupMenuButton<String>(
            onSelected: (a) async {
              if (a == 'folder_rename') {
                final name = await askName(context, f['name']);
                if (name != null) await act(a, f['id'], name);
              } else if (await confirm(context, 'Supprimer ce dossier ?')) {
                await act(a, f['id']);
              }
            },
            itemBuilder: (_) => const [
              PopupMenuItem(value: 'folder_rename', child: Text('Renommer')),
              PopupMenuItem(value: 'folder_delete', child: Text('Supprimer')),
            ],
          ),
        )),
      for (final doc in d['documents']) DocTile(doc, load),
    ];
  }

  @override
  Widget build(BuildContext context) {
    final list = data == null ? <Widget>[] : rows();
    return Scaffold(
      appBar: AppBar(title: Text(widget.title), actions: [
        if (widget.view == 'folders') ...[
          IconButton(
              tooltip: 'Nouveau dossier',
              onPressed: newFolder,
              icon: const Icon(Icons.create_new_folder)),
          IconButton(
              tooltip: 'Ajouter un document',
              onPressed: add,
              icon: const Icon(Icons.upload_file)),
        ],
        if (widget.view == 'home' && data?['super'] == true)
          IconButton(
              tooltip: 'Administrateurs',
              onPressed: () => Navigator.push(context,
                  MaterialPageRoute(builder: (_) => const AdminsPage())),
              icon: const Icon(Icons.manage_accounts)),
        if (widget.view == 'home')
          IconButton(
              tooltip: 'Déconnexion',
              onPressed: quit,
              icon: const Icon(Icons.logout)),
      ]),
      body: RefreshIndicator(
        onRefresh: load,
        child: ListView(padding: const EdgeInsets.all(12), children: [
          if (error != null) Text(error!),
          if (data == null && error == null) const LinearProgressIndicator(),
          if (data != null && list.isEmpty)
            const Padding(
                padding: EdgeInsets.all(32),
                child: Text('Rien ici pour le moment.',
                    textAlign: TextAlign.center)),
          ...list,
        ]),
      ),
    );
  }
}
