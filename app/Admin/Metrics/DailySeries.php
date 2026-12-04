<?php

namespace App\Admin\Metrics;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use InvalidArgumentException;

/**
 * The day-by-day series the admin charts draw, read from timestamps the app already keeps (P5-R8): no tracking column is added for a chart.
 * Days are UTC calendar days (the app's timezone is UTC), the last one today, every day present and zero when nothing happened on it.
 */
final class DailySeries
{
    /**
     * The timestamps a series is read from, each as the SQL that gives its UTC day. The column is the one part of the query that is not bound,
     * so it is one of these, never a string that came from elsewhere.
     */
    private const DAYS = [
        'created_at' => "to_char(created_at, 'YYYY-MM-DD')",
        'handled_at' => "to_char(handled_at, 'YYYY-MM-DD')",
        'reviewed_at' => "to_char(reviewed_at, 'YYYY-MM-DD')",
        'started_at' => "to_char(started_at, 'YYYY-MM-DD')",
        'updated_at' => "to_char(updated_at, 'YYYY-MM-DD')",
        'verified_at' => "to_char(verified_at, 'YYYY-MM-DD')",
    ];

    /**
     * How many rows of the query have `$column` on each of the last `$days` days, oldest first. The query is cloned, never changed, and the
     * column is one of DAYS.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return array<string, int> Y-m-d => count
     */
    public static function count(Builder $query, string $column, int $days = 30): array
    {
        if (! array_key_exists($column, self::DAYS)) {
            throw new InvalidArgumentException("[{$column}] is not a timestamp a series is read from.");
        }

        $series = self::days($days);
        $first = Carbon::parse(array_key_first($series), 'UTC')->startOfDay();

        $base = $query->clone()->reorder()->where($column, '>=', $first)->where($column, '<', now('UTC')->addDay()->startOfDay())->toBase();
        $base->columns = null;

        $rows = $base->selectRaw(self::DAYS[$column].' as day, count(*) as total')->groupByRaw('1')->pluck('total', 'day');

        foreach ($rows as $day => $total) {
            if (array_key_exists((string) $day, $series)) {
                $series[(string) $day] = (int) $total;
            }
        }

        return $series;
    }

    /**
     * How many items were waiting at the end of each day, worked back from the number waiting now: the day before holds what this day ended
     * with, less what opened on it, plus what was resolved on it. So the last day always equals the real count, whatever happened before the
     * window began.
     *
     * @param  array<string, int>  $opened  Y-m-d => items that arrived that day, oldest first
     * @param  array<string, int>  $resolved  Y-m-d => items settled that day
     * @return array<string, int> Y-m-d => items waiting at the end of the day, oldest first
     */
    public static function backlog(int $current, array $opened, array $resolved): array
    {
        $series = [];
        $running = $current;

        foreach (array_reverse(array_keys($opened)) as $day) {
            $series[$day] = $running;
            $running -= ($opened[$day] ?? 0) - ($resolved[$day] ?? 0);
        }

        return array_reverse($series, true);
    }

    /**
     * The window's days with nothing counted yet, oldest first.
     *
     * @return array<string, int>
     */
    public static function days(int $days = 30): array
    {
        $today = now('UTC')->startOfDay();
        $series = [];

        for ($back = $days - 1; $back >= 0; $back--) {
            $series[$today->copy()->subDays($back)->toDateString()] = 0;
        }

        return $series;
    }
}
