<?php

namespace App\Data;

use Carbon\CarbonImmutable;

/**
 * First and last day (both included) of a time report.
 */
final readonly class TimePeriod
{
    /**
     * @var list<string>
     */
    public const NAMES = ['last_7_days', 'pay_period', 'this_month', 'last_month', 'custom'];

    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
    ) {}

    /**
     * Pay periods run from the 1st to the 15th and from the 16th to the end of the month.
     */
    public static function named(string $name, ?string $from = null, ?string $to = null): self
    {
        $today = CarbonImmutable::today();
        $lastMonth = $today->startOfMonth()->subMonth();

        return match ($name) {
            'pay_period' => $today->day <= 15
                ? new self($today->startOfMonth(), $today->setDay(15))
                : new self($today->setDay(16), $today->endOfMonth()->startOfDay()),
            'this_month' => new self($today->startOfMonth(), $today->endOfMonth()->startOfDay()),
            'last_month' => new self($lastMonth, $lastMonth->endOfMonth()->startOfDay()),
            'custom' => new self(CarbonImmutable::parse($from)->startOfDay(), CarbonImmutable::parse($to)->startOfDay()),
            default => new self($today->subDays(6), $today),
        };
    }
}
