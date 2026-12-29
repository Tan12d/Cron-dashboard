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

    /**
     * First slot after $from whose local wall-clock time is later than $previous's (UTC; null if none).
     * On DST fall-back the clock repeats an hour; without this a daily 01:30 job would fire twice.
     * shortcut: interval jobs (e.g. every 30 min) also skip the repeated hour, once a year; fine for v1.
     */
    public static function nextAfter(string $expr, string $tz, CarbonInterface $from, ?CarbonInterface $previous = null): ?CarbonImmutable
    {
        $candidate = self::nextRuns($expr, $tz, $from)[0] ?? null;

        if ($previous === null) {
            return $candidate;
        }

        $lastWall = CarbonImmutable::instance($previous)->setTimezone($tz)->format('Y-m-d H:i');

        for ($i = 0; $candidate && $i < 120 && $candidate->setTimezone($tz)->format('Y-m-d H:i') <= $lastWall; $i++) {
            $candidate = self::nextRuns($expr, $tz, $candidate)[0] ?? null;
        }

        return $candidate;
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