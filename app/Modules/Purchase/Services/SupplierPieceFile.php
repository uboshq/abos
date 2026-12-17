<?php

declare(strict_types=1);

namespace App\Modules\Purchase\Services;

use Illuminate\Validation\ValidationException;
use OpenSpout\Common\Entity\Cell;
use OpenSpout\Common\Entity\Cell\FormulaCell;
use OpenSpout\Common\Entity\Cell\NumericCell;
use OpenSpout\Common\Exception\OpenSpoutException;
use OpenSpout\Reader\XLSX\Options;
use OpenSpout\Reader\XLSX\Reader;
use ZipArchive;

/**
 * ⭐ সাপ্লায়ারের IMEI-তালিকা সরাসরি Excel (.xlsx) থেকে — মালিকের "ওকে", ১২ ডিসেম্বর ২০২৬ (ক্রয় কাউন্টার, নমুনা পর্দা 2খ)।
 *
 * - কেবল প্রথম শিট; মাথার সারি প্রথম 10 সারির মধ্যে, কলাম চেনা হয় শিরোনাম দেখে: "IMEI" / "IMEI 1" / "Serial" → নম্বর,
 *   "IMEI 2" → দ্বিতীয় নম্বর, "Colour" / "Color" / "রং" → রং। শিরোনামে IMEI কলাম না পেলে ফাইল ফেরে।
 * - সর্বোচ্চ 5000 পিসের সারি — বেশি হলে ফাইল ফেরে (দুই ফাইলে দিন), আধা তালিকা নয়।
 * - ⛔ সূত্র (formula) গোনা হয় না: নম্বর বা রঙের ঘরে সূত্র থাকলে ফাইল ফেরে — "মান হিসেবে" সেভ করে দিতে হয়।
 *   ⛔ ম্যাক্রো-ফাইল (.xlsm, বা ভেতরে vbaProject) নেওয়া হয় না।
 * - Excel 15 অঙ্কের IMEI-কে সংখ্যা রাখে — পূর্ণসংখ্যা হিসেবে পড়া হয় (1.0E+14 নয়)।
 * ⓘ ফেরত [[parsePieces]]-এর একই চেহারা — {no, no2, colour}; বাকি যাচাই (শেষ অঙ্ক, দুবার, আগে থেকে চালু) কাউন্টারের একই পথে।
 */
final class SupplierPieceFile
{
    public const MAX_ROWS = 5000;

    /** ⓘ মাথার সারি খোঁজা হয় এই কয় সারিতে — ওপরে কোম্পানির নাম, তারিখের মতো লাইন থাকে */
    public const HEADER_SCAN = 10;

    /**
     * @param  bool  $serialOnly  সিরিয়াল-পণ্য — IMEI-২ কলাম থাকলেও উপেক্ষা ([[Product::usesSerialOnly()]])
     * @return array{pieces: list<array{no: string, no2: string, colour: string}>, skipped: int}
     *
     * @throws ValidationException
     */
    public function read(string $path, bool $serialOnly = false): array
    {
        $this->refuseMacros($path);

        $reader = new Reader(new Options());

        try {
            $reader->open($path);

            foreach ($reader->getSheetIterator() as $sheet) {
                // ⓘ কেবল প্রথম শিট — বাকিগুলো দেখা হয় না
                $read = $this->readSheet($sheet->getRowIterator(), $serialOnly);

                if ($serialOnly) {
                    $read['pieces'] = array_map(fn (array $p): array => array_merge($p, ['no2' => '']), $read['pieces']);
                }

                return $read;
            }
        } catch (OpenSpoutException) {
            throw $this->refuse('file_unreadable');
        } finally {
            $reader->close();
        }

        throw $this->refuse('file_no_imei_column');
    }

    /**
     * @param  iterable<\OpenSpout\Common\Entity\Row>  $rows
     * @return array{pieces: list<array{no: string, no2: string, colour: string}>, skipped: int}
     */
    private function readSheet(iterable $rows, bool $serialOnly = false): array
    {
        $columns = null;
        $seen = 0;
        $pieces = [];
        $skipped = 0;

        foreach ($rows as $row) {
            $cells = $row->getCells();

            if ($columns === null) {
                if (++$seen > self::HEADER_SCAN) {
                    break;
                }
                $columns = $this->columns($cells);

                continue;
            }

            $no = $this->text($cells[$columns['no']] ?? null);
            if ($no === '') {
                continue;
            }

            if (count($pieces) + $skipped >= self::MAX_ROWS) {
                throw $this->refuse('file_too_many', ['max' => self::MAX_ROWS]);
            }

            $no = strtoupper(preg_replace('/\s+/u', '', $no) ?? '');
            // ⓘ ৬+ অঙ্ক টানা — IMEI-র চেনা; সিরিয়াল-পণ্যের নম্বরে নয় (HP ল্যাপটপ "5CD1234XYZ"-এ টানা ৪ অঙ্ক — Mac রান fb19)
            if (preg_match('/^[0-9A-Z-]{6,64}$/', $no) !== 1 || (! $serialOnly && preg_match('/\d{6,}/', $no) !== 1)) {
                $skipped++;

                continue;
            }

            $no2 = $columns['no2'] === null ? '' : strtoupper(preg_replace('/\s+/u', '', $this->text($cells[$columns['no2']] ?? null)) ?? '');
            $pieces[] = [
                'no' => $no,
                'no2' => preg_match('/^[0-9A-Z-]{6,64}$/', $no2) === 1 ? $no2 : '',
                'colour' => $columns['colour'] === null ? '' : mb_substr($this->text($cells[$columns['colour']] ?? null), 0, 60),
            ];
        }

        if ($columns === null) {
            throw $this->refuse('file_no_imei_column');
        }

        return ['pieces' => $pieces, 'skipped' => $skipped];
    }

    /**
     * শিরোনামের সারি হলে কলামের ক্রম, নইলে null।
     *
     * @param  list<Cell>  $cells
     * @return array{no: int, no2: int|null, colour: int|null}|null
     */
    private function columns(array $cells): ?array
    {
        $no = $no2 = $colour = null;

        foreach ($cells as $i => $cell) {
            if ($cell instanceof FormulaCell) {
                continue;
            }
            $head = mb_strtolower(preg_replace('/[\s._\-#:()\/]+/u', '', (string) $cell->getValue()) ?? '');

            if (in_array($head, ['imei2', 'imeino2', 'imeinumber2', 'secondimei', 'আইএমইআই2'], true)) {
                $no2 ??= $i;
            } elseif (in_array($head, ['imei', 'imei1', 'imeino', 'imeino1', 'imeinumber', 'imeinumber1', 'serial', 'serialno', 'serialnumber', 'sn', 'আইএমইআই', 'আইএমইআই1', 'সিরিয়াল', 'সিরিয়ালনম্বর'], true)) {
                $no ??= $i;
            } elseif (in_array($head, ['colour', 'color', 'রং', 'রঙ'], true)) {
                $colour ??= $i;
            }
        }

        return $no === null ? null : ['no' => $no, 'no2' => $no2, 'colour' => $colour];
    }

    /** ঘরের লেখা — সংখ্যা হলে পূর্ণসংখ্যা হিসেবে (15 অঙ্কের IMEI), সূত্র হলে ফাইলটাই ফেরে */
    private function text(?Cell $cell): string
    {
        if ($cell === null) {
            return '';
        }

        if ($cell instanceof FormulaCell) {
            throw $this->refuse('file_formula');
        }

        $value = $cell->getValue();

        if ($cell instanceof NumericCell && is_float($value) && floor($value) === $value && abs($value) < 1e16) {
            return sprintf('%.0f', $value);
        }

        return is_scalar($value) ? trim((string) $value) : '';
    }

    /** ⛔ ম্যাক্রো — নাম যা-ই হোক, ভেতরে VBA থাকলে নয় */
    private function refuseMacros(string $path): void
    {
        $zip = new ZipArchive();

        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw $this->refuse('file_unreadable');
        }

        $macro = $zip->locateName('xl/vbaProject.bin', ZipArchive::FL_NOCASE) !== false;
        $zip->close();

        if ($macro) {
            throw $this->refuse('file_macro');
        }
    }

    /** @param  array<string, int|string>  $replace */
    private function refuse(string $key, array $replace = []): ValidationException
    {
        return ValidationException::withMessages(['file' => __('purchase::counter.'.$key, $replace)]);
    }
}
