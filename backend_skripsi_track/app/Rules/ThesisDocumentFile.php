<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;

/**
 * Validates the real file signature as well as the filename extension.
 * Laravel's mimes rule relies on server MIME detection; this can classify
 * DOCX as ZIP (or fail on some local PHP installations) even when valid.
 */
class ThesisDocumentFile implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!$value instanceof UploadedFile || !$value->isValid()) {
            $fail('File gagal diterima oleh server. Silakan pilih ulang dokumen.');
            return;
        }

        $extension = strtolower($value->getClientOriginalExtension());
        $path = $value->getRealPath();

        if (!$path || !is_file($path) || !is_readable($path)) {
            $fail('File tidak dapat dibaca oleh server.');
            return;
        }

        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            $fail('File tidak dapat dibaca oleh server.');
            return;
        }

        $header = (string) fread($handle, 1024);
        fclose($handle);

        if ($extension === 'pdf') {
            if (strpos($header, '%PDF-') === false) {
                $fail('Isi file tidak sesuai dengan format PDF. Pastikan file PDF tidak rusak.');
            }
            return;
        }

        if ($extension === 'docx') {
            if (!str_starts_with($header, "PK\x03\x04")) {
                $fail('Isi file tidak sesuai dengan format DOCX. Gunakan dokumen Word .docx.');
                return;
            }

            // Verify Office Open XML entries, not only the ZIP signature.
            try {
                if (class_exists(\ZipArchive::class)) {
                    $archive = new \ZipArchive();
                    $opened = $archive->open($path);
                    $isDocx = $opened === true
                        && $archive->locateName('[Content_Types].xml') !== false
                        && $archive->locateName('word/document.xml') !== false;
                    if ($opened === true) {
                        $archive->close();
                    }
                } elseif (class_exists(\PharData::class)) {
                    $archive = new \PharData($path);
                    $isDocx = isset($archive['[Content_Types].xml'])
                        && isset($archive['word/document.xml']);
                } else {
                    // Minimal fallback for PHP builds without ZIP readers.
                    $isDocx = true;
                }
            } catch (\Throwable) {
                $isDocx = false;
            }

            if (!$isDocx) {
                $fail('File ZIP tersebut bukan dokumen Word DOCX yang valid.');
            }
            return;
        }

        $fail('Format file harus PDF atau DOCX.');
    }
}
