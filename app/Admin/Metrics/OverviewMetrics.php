<?php

namespace App\Admin\Metrics;

use App\Admin\AdminCounts;
use App\Enums\DuplicateStatus;
use App\Enums\IngestionStatus;
use App\Enums\ReviewStatus;
use App\Models\DuplicateCandidate;
use App\Models\ExternalSource;
use App\Models\IngestionRun;
use App\Models\Media;
use App\Models\MediaDeweyClass;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Number;

/**
 * The Overview's figures and charts (A5), from real queries only, kept for a minute like the sidebar's counts. "Active readers" is left out:
 * nothing records when a reader was last seen and this phase adds no tracking (P5-R8), so the fourth chart is sign-ups.
 */
final class OverviewMetrics
{
    public const CACHE_KEY = 'admin.overview-metrics';

    /**
     * @return array{stats: list<array{title: string, value: int|string, subtext: ?string, tone: string}>, charts: list<array{title: string, type: string, description: string, labels: list<string>, datasets: list<array{label: string, data: list<int>, stack?: string, tone?: string}>}>}
     */
    public static function get(): array
    {
        return Cache::remember(self::CACHE_KEY, 60, fn (): array => ['stats' => self::stats(), 'charts' => self::charts()]);
    }

    /**
     * @return list<array{title: string, value: int|string, subtext: ?string, tone: string}>
     */
    private static function stats(): array
    {
        $counts = AdminCounts::get();
        $month = now()->subDays(30);
        $readers = User::query()->toBase()->where('is_admin', false)->selectRaw('count(*) as total, count(*) filter (where created_at >= ?) as recent', [$month])->first();
        $lastRun = IngestionRun::query()->latest('started_at')->latest('id')->first(['status', 'started_at']);
        $waiting = $counts['duplicates'] + $counts['classifications'];

        return [
            [
                'title' => __('Stories'),
                'value' => $counts['media'],
                'subtext' => __(':count added in the last 30 days', ['count' => Number::format(Media::query()->where('created_at', '>=', $month)->count())]),
                'tone' => 'default',
            ],
            [
                'title' => __('Sources enabled'),
                'value' => $counts['sources'],
                'subtext' => __('of :count providers', ['count' => ExternalSource::providers()->count()]),
                'tone' => 'default',
            ],
            [
                'title' => __('Awaiting review'),
                'value' => $waiting,
                'subtext' => trans_choice(':count duplicate pair|:count duplicate pairs', $counts['duplicates'], ['count' => Number::format($counts['duplicates'])]).', '
                    .trans_choice(':count class|:count classes', $counts['classifications'], ['count' => Number::format($counts['classifications'])]),
                'tone' => 'default',
            ],
            [
                'title' => __('Readers'),
                'value' => (int) ($readers->total ?? 0),
                'subtext' => __(':count in the last 30 days', ['count' => Number::format((int) ($readers->recent ?? 0))]),
                'tone' => 'default',
            ],
            [
                'title' => __('Last sync'),
                'value' => $lastRun === null ? __('Never') : __(ucfirst($lastRun->status->value)),
                'subtext' => $lastRun === null ? __('No sync has run yet') : $lastRun->started_at->diffForHumans(),
                'tone' => $lastRun?->status === IngestionStatus::Failed ? 'error' : 'default',
            ],
        ];
    }

    /**
     * @return list<array{title: string, type: string, description: string, labels: list<string>, datasets: list<array{label: string, data: list<int>, stack?: string, tone?: string}>}>
     */
    private static function charts(): array
    {
        $counts = AdminCounts::get();
        $days = array_keys(DailySeries::days());

        $opened = self::sum(
            DailySeries::count(DuplicateCandidate::query(), 'created_at'),
            DailySeries::count(MediaDeweyClass::query()->where(fn ($query) => $query->where('review_status', ReviewStatus::Pending)->orWhereNotNull('reviewed_at')), 'created_at'),
        );
        $resolved = self::sum(
            DailySeries::count(DuplicateCandidate::query()->where('status', '!=', DuplicateStatus::Pending), 'updated_at'),
            DailySeries::count(MediaDeweyClass::query()->whereNotNull('reviewed_at'), 'reviewed_at'),
        );

        $runs = fn (IngestionStatus $status): array => array_values(DailySeries::count(IngestionRun::query()->where('status', $status), 'started_at'));

        return [
            [
                'title' => __('Catalog growth'),
                'type' => 'line',
                'description' => __('Stories added each day, the last 30 days.'),
                'labels' => $days,
                'datasets' => [['label' => __('Stories added'), 'data' => array_values(DailySeries::count(Media::query(), 'created_at'))]],
            ],
            [
                'title' => __('Review backlog'),
                'type' => 'line',
                'description' => __('Duplicate pairs and classes waiting at the end of each day.'),
                'labels' => $days,
                'datasets' => [['label' => __('Waiting'), 'data' => array_values(DailySeries::backlog($counts['duplicates'] + $counts['classifications'], $opened, $resolved))]],
            ],
            [
                'title' => __('Sync outcomes by day'),
                'type' => 'bar',
                'description' => __('Every sync run, by how it ended.'),
                'labels' => $days,
                'datasets' => [
                    ['label' => __('Succeeded'), 'data' => $runs(IngestionStatus::Succeeded), 'stack' => 'runs', 'tone' => 'success'],
                    ['label' => __('Partial'), 'data' => $runs(IngestionStatus::Partial), 'stack' => 'runs', 'tone' => 'subtle'],
                    ['label' => __('Failed'), 'data' => $runs(IngestionStatus::Failed), 'stack' => 'runs', 'tone' => 'muted'],
                ],
            ],
            [
                'title' => __('Sign-ups'),
                'type' => 'bar',
                'description' => __('New reader accounts each day.'),
                'labels' => $days,
                'datasets' => [['label' => __('Sign-ups'), 'data' => array_values(DailySeries::count(User::query()->where('is_admin', false), 'created_at'))]],
            ],
        ];
    }

    /**
     * @param  array<string, int>  ...$series
     * @return array<string, int>
     */
    private static function sum(array ...$series): array
    {
        $total = array_shift($series) ?? [];

        foreach ($series as $more) {
            foreach ($more as $day => $count) {
                $total[$day] = ($total[$day] ?? 0) + $count;
            }
        }

        return $total;
    }
}
