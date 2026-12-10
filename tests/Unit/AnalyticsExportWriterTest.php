<?php

namespace Tests\Unit;

use App\Support\AnalyticsExportWriter;
use PHPUnit\Framework\TestCase;
use ZipArchive;

/**
 * The exports carry provider values, so the writer has to produce files that open, and has to make a
 * dimension value harmless before a spreadsheet sees it. These checks are format-level: no database,
 * no provider.
 */
class AnalyticsExportWriterTest extends TestCase
{
    /** @return array<string, mixed> */
    private function board(): array
    {
        return [
            'tab' => 'acquisition',
            'label' => 'Acquisition',
            'channel' => null,
            'coverage' => ['from' => '2026-11-11', 'to' => '2026-12-08'],
            'blocks' => [
                [
                    'kind' => 'dimension',
                    'title' => 'Sessions by default channel group',
                    'dimension_label' => 'Default channel group',
                    'metrics' => [
                        ['key' => 'sessions', 'label' => 'Sessions', 'format' => 'int'],
                        ['key' => 'engagementRate', 'label' => 'Engagement rate', 'format' => 'percent'],
                    ],
                    'rows' => [
                        ['key' => '=HYPERLINK("http://example.test","click")', 'values' => ['sessions' => 12, 'engagementRate' => 50.0], 'withheld' => false],
                        ['key' => '@SUM(1+1)', 'values' => ['sessions' => 4], 'withheld' => false],
                    ],
                    'totals' => ['sessions' => 16, 'engagementRate' => 50.0],
                ],
            ],
            'meta' => ['status' => 'complete', 'source' => 'stored', 'captured_at' => '2026-12-09 08:00:00'],
        ];
    }

    public function test_csv_escapes_formula_prefixes_and_keeps_numbers_numeric(): void
    {
        $csv = (new AnalyticsExportWriter($this->board()))->csv();

        $this->assertStringContainsString('Report,Acquisition', $csv);
        $this->assertStringContainsString('Period,2026-11-11,2026-12-08', $csv);
        $this->assertStringContainsString("\"'=HYPERLINK", $csv);
        $this->assertStringContainsString("'@SUM(1+1)", $csv);
        $this->assertStringContainsString(',12,50', $csv);
        $this->assertStringNotContainsString(',=HYPERLINK', $csv);
    }

    public function test_xlsx_is_a_workbook_with_one_sheet_and_no_live_formula(): void
    {
        $contents = (new AnalyticsExportWriter($this->board()))->xlsx();
        $this->assertStringStartsWith('PK', $contents);

        $path = tempnam(sys_get_temp_dir(), 'ga4unit');
        file_put_contents($path, $contents);
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path) === true);
        $sheets = [];
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $sheets[] = (string) $zip->getNameIndex($index);
        }
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($path);

        $this->assertContains('[Content_Types].xml', $sheets);
        $this->assertContains('xl/workbook.xml', $sheets);
        $this->assertStringContainsString('All rows in scope', $sheet);
        $this->assertStringContainsString("'=HYPERLINK", $sheet);
        $this->assertStringNotContainsString('<f>', $sheet);
    }

    public function test_pdf_has_a_valid_cross_reference_table(): void
    {
        $pdf = (new AnalyticsExportWriter($this->board()))->pdf();

        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('%%EOF', $pdf);
        $this->assertMatchesRegularExpression('/\/Type \/Catalog/', $pdf);
        $this->assertStringContainsString('All rows in scope', $pdf);
        // Parentheses and backslashes in a dimension value are escaped, not left to break the stream.
        $this->assertStringContainsString('\\(', $pdf);

        $start = strrpos($pdf, 'startxref');
        $this->assertNotFalse($start);
        preg_match('/startxref\s+(\d+)/', substr($pdf, $start), $matches);
        $xref = (int) ($matches[1] ?? -1);
        $this->assertSame('xref', substr($pdf, $xref, 4));

        // Every entry in the table points at the object it claims to describe.
        preg_match_all('/^(\d{10}) 00000 n $/m', substr($pdf, $xref), $entries);
        $this->assertNotEmpty($entries[1]);
        foreach ($entries[1] as $index => $offset) {
            $this->assertSame(($index + 1).' 0 obj', substr($pdf, (int) $offset, strlen((string) ($index + 1).' 0 obj')));
        }
    }
}
