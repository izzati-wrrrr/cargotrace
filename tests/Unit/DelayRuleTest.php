<?php

namespace Tests\Unit;

use App\Enums\DelaySeverity;
use App\Services\DelayService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DelayRuleTest extends TestCase
{
    public static function boundaries(): array
    {
        $hour = 3600;

        return [
            'tepat waktu' => [0, DelaySeverity::None],
            'lebih awal dari jadwal' => [-5 * $hour, DelaySeverity::None],
            'terlambat satu detik' => [1, DelaySeverity::Low],
            'tepat 6 jam' => [6 * $hour, DelaySeverity::Low],
            '6 jam 1 detik' => [6 * $hour + 1, DelaySeverity::Medium],
            'tepat 24 jam' => [24 * $hour, DelaySeverity::Medium],
            '24 jam 1 detik' => [24 * $hour + 1, DelaySeverity::High],
        ];
    }

    #[DataProvider('boundaries')]
    public function test_default_thresholds_are_inclusive_on_the_upper_bound(int $seconds, DelaySeverity $expected): void
    {
        $result = (new DelayService())->classify($seconds, ['low' => 6.0, 'medium' => 24.0]);

        $this->assertSame($expected, $result);
    }

    public function test_thresholds_are_configurable(): void
    {
        $service = new DelayService();
        $thresholds = ['low' => 2.0, 'medium' => 12.0];

        $this->assertSame(DelaySeverity::Medium, $service->classify(3 * 3600, $thresholds));
        $this->assertSame(DelaySeverity::High, $service->classify(13 * 3600, $thresholds));
    }

    public function test_humanize_formats_durations(): void
    {
        $this->assertSame('0 menit', DelayService::humanize(0));
        $this->assertSame('3 jam', DelayService::humanize(3 * 3600));
        $this->assertSame('1 hari 1 jam 1 menit', DelayService::humanize(90060));
    }
}