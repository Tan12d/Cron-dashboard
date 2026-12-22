<?php

namespace App\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Cron\CronExpression;
use Lorisleiva\CronTranslator\CronTranslator;
use Throwable;

class Cron 
{
    /** Next $count run times as UTC; [] if the expression is invalid or never fires. */
    public static function nextRuns(string $expr, string $tz, CarbonInterface $from, int $count = 1): array 
    {
        if (! CronExpression::isValidExpression($expr)) {
            return [];
        }

        try {
            $dates = (new CronExpression($expr))
                ->getMultipleRunDates($count, CarbonImmutable::instance($from)->setTimezone($tz), false, false, $tz);
        } catch (Throwable) {
            return []; // impossible dates like 30 Feb
        }

        return array_map(fn ($d) => CarbonImmutable::instance($d)->utc(), $dates);
    }

    public static function describe(string $expr): string 
    {
        try {
            return CronTranslator::translate($expr);
        } catch (Throwable) {
            return $expr;
        }
    }
}