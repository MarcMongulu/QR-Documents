import 'package:file_selector/file_selector.dart';
import 'package:flutter/material.dart';
import 'api.dart';
import 'main.dart';
import 'pages.dart';

class DocumentsPage extends StatefulWidget {
  const DocumentsPage({super.key});
  @override
  State<DocumentsPage> createState() => _DocumentsPageState();
}

class _DocumentsPageState extends State<DocumentsPage> {
  List items = [];
  String q = '', type = '';
  int page = 1, request = 0;
  bool more = false, busy = false;
  String? error;

  @override
  void initState() {
    super.initState();
    load();
  }

  Future<void> load({bool next = false}) async {
    final current = ++request;
    setState(() {
      busy = true;
      error = null;
    });
    try {
      final target = next ? page + 1 : 1;
      final data = await Api.documents(q, type, target);
      if (!mounted || current != request) return;
      items = [if (next) ...items, ...data['documents']];
      more = data['more'];
      page = target;
    } catch (e) {
      if (!mounted || current != request) return;
      error = '$e'.replaceFirst('Exception: ', '');
    }
    setState(() => busy = false);
  }

  Future<void> add() async {
    final file = await openFile();
    if (file == null) return;
    try {
      await Api.upload(file.path, file.name);
      if (!mounted) return;
      showMessage(context, 'Document téléversé.');
      load();
    } catch (e) {
      if (mounted) showMessage(context, e);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: const Text('Mes documents')),
        floatingActionButton: FloatingActionButton.extended(
            backgroundColor: orange,
            foregroundColor: Colors.white,
            onPressed: add,
            icon: const Icon(Icons.upload),
            label: const Text('Ajouter')),
        body: Column(children: [
          Padding(
            padding: const EdgeInsets.all(12),
            child: TextField(
              textInputAction: TextInputAction.search,
              decoration: const InputDecoration(
                  hintText: 'Rechercher par nom',
                  prefixIcon: Icon(Icons.search)),
              onSubmitted: (value) {
                q = value;
                load();
              },
            ),
          ),
          SizedBox(
            height: 48,
            child: ListView(
                scrollDirection: Axis.horizontal,
                padding: const EdgeInsets.symmetric(horizontal: 12),
                children: [
                  for (final t in const [
                    '',
                    'pdf',
                    'word',
                    'excel',
                    'powerpoint',
                    'texte',
                    'images'
                  ])
                    Padding(
                      padding: const EdgeInsets.only(right: 8),
                      child: ChoiceChip(
                          label: Text(t.isEmpty
                              ? 'Tous'
                              : t[0].toUpperCase() + t.substring(1)),
                          selected: type == t,
                          selectedColor: orange.withAlpha(60),
                          onSelected: (_) {
                            type = t;
                            load();
                          }),
                    ),
                ]),
          ),
          if (busy) const LinearProgressIndicator(),
          Expanded(
            child: RefreshIndicator(
              onRefresh: load,
              child: ListView(
                  padding: const EdgeInsets.fromLTRB(12, 8, 12, 90),
                  children: [
                    if (error != null) Text(error!),
                    if (!busy && error == null && items.isEmpty)
                      const Padding(
                          padding: EdgeInsets.all(32),
                          child: Text('Aucun document trouvé.',
                              textAlign: TextAlign.center)),
                    for (final d in items) DocTile(d, load),
                    if (more)
                      TextButton(
                          onPressed: busy ? null : () => load(next: true),
                          child: const Text('Afficher plus')),
                  ]),
            ),
          ),
        ]),
      );
}
