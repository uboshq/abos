<?php

declare(strict_types=1);

namespace App\Modules\SalesIntel\Services\Connect;

use SimpleXMLElement;
use ZipArchive;

/**
 * ⭐ Excel (.xlsx) → CSV — ইমেইলে আসা ডিপোর নিজের Excel ([[MailedSales]]) একই [[SalesFile]]-এর পথে যায়।
 *
 * ⓘ কেবল প্রথম পাতা, কেবল মান (সূত্র নয় — Excel যা হিসাব করে রেখেছে)। তারিখ Excel-এর দিনের সংখ্যায় আসে — [[SalesFile::date()]] চেনে।
 * ⛔ XML বাইরের কিছু ডাকে না (LIBXML_NONET); [[SalesFile::MAX_ROWS]]-এর বেশি সারি পড়া হয় না।
 * ⓘ সেলস ইন্টেলিজেন্সের নিজের — অন্য মডিউলের (হিসাবের ব্যাংক-বিবরণী) পড়ুয়া নয়, যাতে আলাদা সংস্করণেও চলে।
 */
final class XlsxToCsv
{
    /** @return string|null CSV-র লেখা; ফাইল xlsx না হলে বা পড়া না গেলে null */
    public static function convert(string $xlsxPath): ?string
    {
        $zip = new ZipArchive;
        if ($zip->open($xlsxPath) !== true) {
            return null;
        }
        try {
            $strings = [];
            $shared = $zip->getFromName('xl/sharedStrings.xml');
            if (is_string($shared) && $shared !== '') {
                $xml = simplexml_load_string($shared, SimpleXMLElement::class, LIBXML_NONET);
                foreach ($xml === false ? [] : $xml->si as $si) {
                    $strings[] = isset($si->t) ? (string) $si->t : implode('', array_map(fn ($r) => (string) $r->t, iterator_to_array($si->r, false)));
                }
            }
            $sheet = $zip->getFromName(self::firstSheet($zip));
            $xml = is_string($sheet) ? simplexml_load_string($sheet, SimpleXMLElement::class, LIBXML_NONET) : false;
            if ($xml === false) {
                return null;
            }

            $out = fopen('php://temp', 'w+') ?: throw new \RuntimeException('tmp');
            $n = 0;
            foreach ($xml->sheetData->row as $row) {
                $cells = [];
                foreach ($row->c as $c) {
                    $value = match ((string) $c['t']) {
                        's' => $strings[(int) $c->v] ?? '',
                        'inlineStr' => (string) $c->is->t,
                        default => (string) $c->v,
                    };
                    $cells[self::column((string) $c['r']) ?? count($cells)] = $value;
                }
                $line = $cells === [] ? [''] : array_replace(array_fill(0, max(array_keys($cells)) + 1, ''), $cells);
                fputcsv($out, $line, ',', '"', '');
                if (++$n > SalesFile::MAX_ROWS + 1) {
                    break;
                }
            }
            rewind($out);
            $csv = (string) stream_get_contents($out);
            fclose($out);

            return $csv;
        } finally {
            $zip->close();
        }
    }

    /** প্রথম পাতার ফাইল — workbook-এর ক্রমে; না পেলে sheet1.xml */
    private static function firstSheet(ZipArchive $zip): string
    {
        $book = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if (is_string($book) && is_string($rels)) {
            $b = simplexml_load_string($book, SimpleXMLElement::class, LIBXML_NONET);
            $r = simplexml_load_string($rels, SimpleXMLElement::class, LIBXML_NONET);
            $first = $b === false ? null : ($b->sheets->sheet[0] ?? null);
            if ($first !== null && $r !== false) {
                $id = (string) $first->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
                foreach ($r->Relationship as $rel) {
                    if ((string) $rel['Id'] === $id) {
                        $target = ltrim((string) $rel['Target'], '/');

                        return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
                    }
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /** "C12" → 2 */
    private static function column(string $ref): ?int
    {
        if (preg_match('/^([A-Z]+)\d+$/', $ref, $m) !== 1) {
            return null;
        }
        $n = 0;
        foreach (str_split($m[1]) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return $n - 1;
    }
}
