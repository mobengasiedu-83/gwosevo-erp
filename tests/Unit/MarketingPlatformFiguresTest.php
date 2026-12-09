<?php

namespace Tests\Unit;

use App\Domain\Integrations\MarketingPlatformFigures;
use PHPUnit\Framework\TestCase;

/**
 * The dashboards total and compare figures, so the parser has to read back exactly what the
 * connector reporter formatted for the connector page.
 */
class MarketingPlatformFiguresTest extends TestCase
{
    public function test_it_reads_numbers_percentages_bandwidth_and_durations(): void
    {
        $collect = fn (array $figures) => collect(MarketingPlatformFigures::tiles($figures))->keyBy('label');

        $tiles = $collect([
            'Followers' => '12,345',
            'Reach · last 7 complete days' => '21000',
            'Bounce rate · last 7 complete days' => '42.5 %',
            'Bandwidth · last 7 complete days' => '512.5 MB',
            'Watch time · last 7 complete days' => '3m 20s',
            'LCP p75' => '2.35 s',
            'INP p75' => '180 ms',
            'Domain rank' => '12345',
        ]);

        $this->assertSame(12345.0, $tiles['Followers']['value']);
        $this->assertSame('count', $tiles['Followers']['unit']);
        $this->assertSame('12,345', $tiles['Followers']['display']);
        $this->assertSame(21000.0, $tiles['Reach · last 7 complete days']['value']);
        $this->assertSame('21,000', $tiles['Reach · last 7 complete days']['display']);
        $this->assertSame(42.5, $tiles['Bounce rate · last 7 complete days']['value']);
        $this->assertSame('42.5 %', $tiles['Bounce rate · last 7 complete days']['display']);
        $this->assertSame(512.5 * 1024 * 1024, $tiles['Bandwidth · last 7 complete days']['value']);
        $this->assertSame('512.5 MB', $tiles['Bandwidth · last 7 complete days']['display']);
        $this->assertSame(200.0, $tiles['Watch time · last 7 complete days']['value']);
        $this->assertSame('duration', $tiles['Watch time · last 7 complete days']['unit']);
        $this->assertSame(2.35, $tiles['LCP p75']['value']);
        $this->assertSame('2.35 s', $tiles['LCP p75']['display']);
        $this->assertSame(0.18, $tiles['INP p75']['value']);
        $this->assertSame('180 ms', $tiles['INP p75']['display']);
        $this->assertSame(12345.0, $tiles['Domain rank']['value']);
    }

    public function test_it_never_totals_descriptive_or_mixed_currency_figures(): void
    {
        $tiles = collect(MarketingPlatformFigures::tiles([
            'Followers' => '1,200',
            'Account status' => 1,
            'Currency' => 'GBP',
            'Spend · last 7 days' => '120.50',
            'Average actions per visit' => 3.5,
            'Mobile performance score' => 87,
            'Page' => 'GWO SEVO',
        ]))->keyBy('label');

        $this->assertTrue($tiles['Followers']['totalable']);
        $this->assertFalse($tiles['Account status']['totalable']);
        $this->assertFalse($tiles['Spend · last 7 days']['totalable']);
        $this->assertFalse($tiles['Average actions per visit']['totalable']);
        $this->assertFalse($tiles['Mobile performance score']['totalable']);
        $this->assertNull($tiles['Page']['value']);
        $this->assertSame('text', $tiles['Page']['unit']);
        $this->assertSame('GWO SEVO', $tiles['Page']['display']);
    }

    public function test_unrecognised_text_is_kept_verbatim(): void
    {
        $tile = MarketingPlatformFigures::tile('Account', '@gwo_sevo');

        $this->assertNull($tile['value']);
        $this->assertSame('text', $tile['unit']);
        $this->assertSame('@gwo_sevo', $tile['display']);
        $this->assertFalse($tile['totalable']);
    }
}
