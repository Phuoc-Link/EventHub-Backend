<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use ValueError;

final class BusinessClock
{
    public const TIMEZONE = 'Asia/Ho_Chi_Minh';

    public function now(): CarbonImmutable
    {
        return Carbon::now(self::TIMEZONE)->toImmutable();
    }

    public function parseDate(string $date): string
    {
        return $this->parse('d-m-Y', $date)->format('Y-m-d');
    }

    public function parseTime(string $time): string
    {
        return $this->parse('H:i:s', $time)->format('H:i:s');
    }

    public function scheduleDateTime(string $date, string $time): CarbonImmutable
    {
        return CarbonImmutable::instance($this->parse('Y-m-d H:i:s', "$date $time"));
    }

    public function formatDate(string $date): string
    {
        return $this->parse('Y-m-d', $date)->format('d-m-Y');
    }

    public function formatTimestamp(?DateTimeInterface $timestamp): ?string
    {
        if ($timestamp === null) {
            return null;
        }

        return DateTimeImmutable::createFromInterface($timestamp)
            ->setTimezone(new DateTimeZone(self::TIMEZONE))
            ->format('d-m-Y H:i:s');
    }

    private function parse(string $format, string $value): DateTimeImmutable
    {
        try {
            $parsed = DateTimeImmutable::createFromFormat('!'.$format, $value, new DateTimeZone(self::TIMEZONE));
        } catch (ValueError $exception) {
            throw new InvalidArgumentException('Ngày hoặc giờ không hợp lệ.', previous: $exception);
        }

        if ($parsed === false || $parsed->format($format) !== $value || $parsed->format('Y') === '0000') {
            throw new InvalidArgumentException('Ngày hoặc giờ không hợp lệ.');
        }

        return $parsed;
    }
}
