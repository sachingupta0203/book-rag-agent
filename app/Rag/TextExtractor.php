<?php

namespace App\Rag;

use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Step 1: get plain text out of the book, one string per page.
 * Page numbers are what make citations possible, so we never throw them away.
 */
class TextExtractor
{
    /** @return array<int, string> page number (1-based) => text */
    public function pages(string $path): array
    {
        if (! is_file($path)) {
            throw new RuntimeException("File not found: {$path}");
        }

        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));

        $text = match ($extension) {
            'pdf' => $this->fromPdf($path),
            'txt', 'md' => file_get_contents($path),
            default => throw new RuntimeException("Unsupported file type .{$extension}. Use a PDF, .txt or .md file."),
        };

        // pdftotext puts a form feed (\f) between pages. For .txt files you can add \f yourself
        // to mark pages; otherwise the whole file is page 1.
        $pages = [];
        foreach (explode("\f", $text) as $i => $pageText) {
            $pages[$i + 1] = $pageText;
        }

        $totalChars = array_sum(array_map(fn ($p) => strlen(trim($p)), $pages));
        if ($totalChars < 200) {
            throw new RuntimeException('Almost no text found. If this is a scanned PDF, run OCR first (for example: ocrmypdf input.pdf output.pdf).');
        }

        return $pages;
    }

    private function fromPdf(string $path): string
    {
        // Poppler's pdftotext: apt install poppler-utils / brew install poppler
        $result = Process::timeout(120)->run(['pdftotext', '-enc', 'UTF-8', $path, '-']);

        if ($result->failed()) {
            throw new RuntimeException('pdftotext failed. Is poppler installed? '.$result->errorOutput());
        }

        return $result->output();
    }
}
