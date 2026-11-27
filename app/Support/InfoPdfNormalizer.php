<?php

namespace App\Support;

use Illuminate\Support\Facades\Process;
use setasign\Fpdi\PdfParser\PdfParserException;

/**
 * FPDI's free parser can't read PDFs that only use cross-reference streams
 * (typical output of Word, Canva, drawio, digitally signed PDFs). qpdf
 * rewrites them losslessly with a classic xref table so FPDI can import them.
 */
class InfoPdfNormalizer
{
    /**
     * Make the PDF at $absolutePath readable by FPDI, rewriting it in place if needed.
     */
    public static function makeFpdiReadable(string $absolutePath): bool
    {
        if (self::isFpdiReadable($absolutePath)) {
            return true;
        }

        Process::run(['qpdf', '--object-streams=disable', '--decrypt', '--replace-input', $absolutePath]);

        return self::isFpdiReadable($absolutePath);
    }

    public static function isFpdiReadable(string $absolutePath): bool
    {
        try {
            (new FpdfExtended)->setSourceFile($absolutePath);

            return true;
        } catch (PdfParserException) {
            return false;
        }
    }
}
