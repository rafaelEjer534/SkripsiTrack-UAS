import 'dart:typed_data';
import 'package:docx_viewer/docx_viewer.dart';
import 'package:flutter/material.dart';
import 'package:pdfx/pdfx.dart';

/// Pratinjau berkas yang diterima dari endpoint API yang sudah memeriksa hak akses.
/// PDF ditampilkan per halaman; DOCX ditampilkan sebagai teks isi dokumen.
class DokumenPreviewPage extends StatefulWidget {
  final String fileName;
  final Uint8List bytes;

  const DokumenPreviewPage({
    super.key,
    required this.fileName,
    required this.bytes,
  });

  @override
  State<DokumenPreviewPage> createState() => _DokumenPreviewPageState();
}

class _DokumenPreviewPageState extends State<DokumenPreviewPage> {
  PdfController? _pdfController;
  String get _extension => widget.fileName.split('.').last.toLowerCase();
  bool get _isPdf => _extension == 'pdf';

  @override
  void initState() {
    super.initState();
    if (_isPdf) {
      _pdfController = PdfController(
        document: PdfDocument.openData(widget.bytes),
      );
    }
  }

  @override
  void dispose() {
    _pdfController?.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(
        title: Text(widget.fileName, maxLines: 1, overflow: TextOverflow.ellipsis),
      ),
      body: _isPdf
          ? PdfView(
              controller: _pdfController!,
              pageSnapping: false,
              scrollDirection: Axis.vertical,
            )
          : _extension == 'docx'
              ? DocxView(
                  bytes: widget.bytes,
                  fontSize: 16,
                  onError: (error) {
                    debugPrint('Gagal menampilkan dokumen DOCX: $error');
                  },
                )
              : const Center(
                  child: Text('Format dokumen ini belum didukung untuk pratinjau.'),
                ),
    );
  }
}
