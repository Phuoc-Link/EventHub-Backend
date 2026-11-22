<?php

namespace Tests\Unit;

use App\Support\BusinessClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BusinessClockTest extends TestCase
{
    public function test_business_clock_uses_vietnam_time_at_a_utc_year_boundary(): void
    {
        $clock = new BusinessClock;
        $instant = CarbonImmutable::parse('2026-12-31 17:00:00', 'UTC');

        Carbon::setTestNow($instant);

        try {
            self::assertSame('2027-01-01 00:00:00 +07:00', $clock->now()->format('Y-m-d H:i:s P'));
            self::assertTrue($clock->now()->equalTo($clock->scheduleDateTime('2027-01-01', '00:00:00')));
            self::assertSame('01-01-2027 00:00:00', $clock->formatTimestamp($instant));
            self::assertNull($clock->formatTimestamp(null));
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_business_clock_parses_schedule_inputs(): void
    {
        $clock = new BusinessClock;

        self::assertSame('2028-02-29', $clock->parseDate('29-02-2028'));
        self::assertSame('09:08:07', $clock->parseTime('09:08:07'));
    }

    #[DataProvider('invalidInputs')]
    public function test_business_clock_rejects_invalid_inputs(string $method, string $input): void
    {
        $clock = new BusinessClock;

        $this->expectException(InvalidArgumentException::class);

        $clock->{$method}($input);
    }

    public static function invalidInputs(): array
    {
        return [
            ['parseDate', '31-02-2026'],
            ['parseDate', '1-01-2026'],
            ['parseDate', '01-01-0000'],
            ['parseTime', '24:00:00'],
            ['parseTime', '9:00:00'],
        ];
    }
}
