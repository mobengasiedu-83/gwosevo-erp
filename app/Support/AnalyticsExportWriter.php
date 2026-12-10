<?php

namespace App\Support;

/**
 * Writes one stored GA4 report as a file a colleague can open (task 2.06).
 *
 * CSV, XLSX and PDF are produced here without an extra package: the module must keep working on the
 * servers it already runs on. Every text cell is escaped before it is written, so a value that starts
 * with `=`, `+`, `-` or `@` cannot become a spreadsheet formula — a dimension value comes from a
 * provider and is never trusted. The three formats render the same flat table: the report header, then
 * one section per stored block with its totals row.
 */
class AnalyticsExportWriter
{
    private const PAGE_LINES = 62;

    private const LINE_WIDTH = 112;

    /**
     * @param  array<string, mixed>  $board  a board built by GoogleAnalyticsReportingService
     */
    public function __construct(private array $board) {}

    /** The export as CSV, with a formula-safe escape on every text cell. */
    public function csv(): string
    {
        $stream = fopen('php://temp', 'w+');
        foreach ($this->rows() as $row) {
            fputcsv($stream, array_map($this->safeCell(...), $row));
        }
        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

        return $csv;
    }

    /** The export as a single-sheet XLSX workbook. */
    public function xlsx(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'ga4xlsx');
        $zip = new \ZipArchive;
        $zip->open($path, \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', $this->contentTypes());
        $zip->addFromString('_rels/.rels', $this->packageRelationships());
        $zip->addFromString('xl/workbook.xml', $this->workbook());
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelationships());
        $zip->addFromString('xl/styles.xml', $this->styles());
        $zip->addFromString('xl/worksheets/sheet1.xml', $this->sheet());
        $zip->close();

        $contents = (string) file_get_contents($path);
        @unlink($path);

        return $contents;
    }

    /** The export as a printable PDF: the same table, one line per row. */
    public function pdf(): string
    {
        $lines = [];
        foreach ($this->rows() as $row) {
            $line = trim(implode('  ', array_map(fn ($cell) => $this->plain($cell), $row)));
            if ($line === '') {
                $lines[] = '';

                continue;
            }
            foreach (explode("\n", wordwrap($line, self::LINE_WIDTH, "\n", true)) as $part) {
                $lines[] = $part;
            }
        }

        $pages = array_chunk($lines === [] ? [''] : $lines, self::PAGE_LINES);

        $objects = [];
        $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier >>';
        $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Courier-Bold >>';

        $kids = [];
        foreach ($pages as $index => $pageLines) {
            $contentNumber = 5 + ($index * 2);
            $pageNumber = 6 + ($index * 2);
            $kids[] = $pageNumber.' 0 R';

            $stream = "BT\n/F1 8 Tf\n40 800 Td\n10 TL\n";
            foreach ($pageLines as $line) {
                $stream .= '('.$this->pdfText($line).") Tj\nT*\n";
            }
            $stream .= 'ET';

            $objects[$contentNumber] = '<< /Length '.strlen($stream)." >>\nstream\n".$stream."\nendstream";
            $objects[$pageNumber] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] '
                .'/Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents '.$contentNumber.' 0 R >>';
        }

        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($pages).' >>';
        ksort($objects);

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $number => $body) {
            $offsets[$number] = strlen($pdf);
            $pdf .= $number." 0 obj\n".$body."\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n";
        for ($number = 1; $number <= count($objects); $number++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$number]);
        }
        $pdf .= 'trailer'."\n".'<< /Size '.(count($objects) + 1).' /Root 1 0 R >>'."\n";
        $pdf .= 'startxref'."\n".$xref."\n".'%%EOF';

        return $pdf;
    }

    /**
     * The flat table every format shares: header, then one section per stored block.
     *
     * @return list<list<string|int|float>>
     */
    private function rows(): array
    {
        $meta = (array) ($this->board['meta'] ?? []);
        $coverage = (array) ($this->board['coverage'] ?? $meta['coverage'] ?? []);
        $rows = [
            ['Report', (string) ($this->board['label'] ?? 'Website & app analytics')],
            ['Period', (string) ($coverage['from'] ?? ''), (string) ($coverage['to'] ?? '')],
            ['Channel', (string) ($this->board['channel'] ?? 'All channels')],
            ['Status', (string) ($meta['status'] ?? 'unknown')],
            ['Captured', (string) ($meta['captured_at'] ?? 'nothing stored')],
            [],
        ];

        foreach ((array) ($this->board['blocks'] ?? []) as $block) {
            if (! is_array($block)) {
                continue;
            }

            $metrics = (array) ($block['metrics'] ?? []);
            $header = ['Block', (string) ($block['dimension_label'] ?? '')];
            foreach ($metrics as $metric) {
                $header[] = (string) ($metric['label'] ?? $metric['key'] ?? '');
            }
            $rows[] = $header;

            if (($block['totals'] ?? null) !== null) {
                $line = [(string) ($block['title'] ?? ''), 'All rows in scope'];
                foreach ($metrics as $metric) {
                    $line[] = $this->number($block['totals'][$metric['key'] ?? ''] ?? null);
                }
                $rows[] = $line;
            }

            foreach ((array) ($block['rows'] ?? []) as $row) {
                $line = [(string) ($block['title'] ?? ''), (string) ($row['key'] ?? '')];
                foreach ($metrics as $metric) {
                    $line[] = $this->number($row['values'][$metric['key'] ?? ''] ?? null);
                }
                $rows[] = $line;
            }

            if (($block['rows'] ?? []) === [] && ($block['totals'] ?? null) === null) {
                $rows[] = [(string) ($block['title'] ?? ''), 'No rows were stored for this period', ''];
            }

            $rows[] = [];
        }

        return $rows;
    }

    private function number(mixed $value): string|int|float
    {
        if ($value === null || $value === '') {
            return '';
        }

        return is_int($value) || is_float($value) ? $value : (string) $value;
    }

    /**
     * A CSV cell that cannot be executed as a formula when the file is opened.
     *
     * Text beginning with =, +, -, @ or a control character is prefixed with an apostrophe, which
     * spreadsheets treat as "this is text". Numbers stay numeric so totals still add up.
     */
    private function safeCell(string|int|float $value): string|int|float
    {
        if (! is_string($value)) {
            return $value;
        }

        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $value) ?? $value;
        if ($clean === '') {
            return '';
        }

        return str_starts_with($clean, '=') || str_starts_with($clean, '+')
            || str_starts_with($clean, '-') || str_starts_with($clean, '@')
            || str_starts_with($clean, "\t") || str_starts_with($clean, "\r")
                ? "'".$clean
                : $clean;
    }

    /** Plain text for a PDF line: no control characters, and transliterated to the base font. */
    private function plain(string|int|float $value): string
    {
        $clean = preg_replace('/[\x00-\x1F\x7F]/u', ' ', (string) $value) ?? (string) $value;
        $ascii = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $clean);

        return $ascii === false ? $clean : $ascii;
    }

    /** A PDF literal string; parentheses and backslashes are the only characters needing an escape. */
    private function pdfText(string $value): string
    {
        return str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $this->plain($value));
    }

    private function sheet(): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';

        foreach ($this->rows() as $index => $row) {
            $rowNumber = $index + 1;
            $xml .= '<row r="'.$rowNumber.'">';
            foreach (array_values($row) as $column => $cell) {
                $reference = $this->column($column).$rowNumber;
                $value = $this->safeCell($cell);
                if (is_int($value) || is_float($value)) {
                    $xml .= '<c r="'.$reference.'"><v>'.$value.'</v></c>';
                } elseif ($value !== '') {
                    $xml .= '<c r="'.$reference.'" t="inlineStr"><is><t xml:space="preserve">'
                        .htmlspecialchars($value, ENT_XML1, 'UTF-8').'</t></is></c>';
                }
            }
            $xml .= '</row>';
        }

        return $xml.'</sheetData></worksheet>';
    }

    private function column(int $index): string
    {
        $letters = '';
        for ($current = $index; $current >= 0; $current = intdiv($current, 26) - 1) {
            $letters = chr(65 + ($current % 26)).$letters;
        }

        return $letters;
    }

    private function contentTypes(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
    }

    private function packageRelationships(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    private function workbook(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            .'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="Report" sheetId="1" r:id="rId1"/></sheets></workbook>';
    }

    private function workbookRelationships(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    private function styles(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="1"><font><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="1"><fill><patternFill patternType="none"/></fill></fills>'
            .'<borders count="1"><border/></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/></cellXfs>'
            .'</styleSheet>';
    }
}
