<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\TimestampTypeEnum;
use App\Models\Timestamp;
use App\Settings\GeneralSettings;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Native\Desktop\Facades\PowerMonitor;
use Throwable;

class AutomaticTimerService
{
    public const string START = 'start';

    public const string RESUME = 'resume';

    /** Longer absences end the work period instead of counting as a break */
    private const int MAX_BREAK_MINUTES = 120;

    /** A break started by the user is left alone for this long */
    private const int USER_BREAK_GRACE_MINUTES = 5;

    private const int RECENT_INPUT_SECONDS = 20;

    private const int DAY_START_HOUR = 5;

    public function __construct(
        private readonly GeneralSettings $settings,
        private readonly FrontmostAppService $frontmostApp,
    ) {}

    public function tick(): void
    {
        $this->exclusively(function (): void {
            try {
                $idleSeconds = PowerMonitor::getSystemIdleTime();
            } catch (Throwable) {
                return;
            }

            $type = TimestampService::getCurrentType();
            if ($type === TimestampTypeEnum::WORK) {
                if ($idleSeconds >= $this->settings->automaticTimerIdleMinutes * 60) {
                    TimestampService::startAutomaticBreak(Date::now()->subSeconds($idleSeconds));
                }

                return;
            }

            if ($idleSeconds > self::RECENT_INPUT_SECONDS) {
                return;
            }

            $mode = $this->settings->automaticTimerApps[$this->frontmostApp->identifier() ?? ''] ?? null;
            if ($mode !== null) {
                $this->continueWork($mode);
            }
        });
    }

    public function locked(): void
    {
        $this->exclusively(function (): void {
            if (TimestampService::getCurrentType() === TimestampTypeEnum::WORK) {
                TimestampService::startAutomaticBreak(Date::now());
            }
        });
    }

    public function unlocked(): void
    {
        $this->exclusively(function (): void {
            if (TimestampService::getCurrentType() !== TimestampTypeEnum::WORK) {
                $this->continueWork(self::RESUME);
            }
        });
    }

    private function continueWork(string $mode): void
    {
        $userBreak = Timestamp::whereNull('ended_at')->where('type', TimestampTypeEnum::BREAK)->whereNull('source')->first();
        if ($userBreak) {
            $minutes = $userBreak->started_at->diffInMinutes(Date::now());
            if ($minutes >= self::USER_BREAK_GRACE_MINUTES && ($mode === self::START || $minutes < self::MAX_BREAK_MINUTES)) {
                TimestampService::startWork();
            }

            return;
        }

        $breaks = $this->latestAutomaticBreaks();

        if ($breaks->isEmpty()) {
            if ($mode === self::START && ! $this->isRunning() && ! $this->hasEntriesSinceDayStart()) {
                TimestampService::startWork();
            }

            return;
        }

        $first = $breaks->last();
        if ($first->started_at->diffInMinutes(Date::now()) < self::MAX_BREAK_MINUTES) {
            TimestampService::startWork();

            return;
        }

        if ($mode === self::START) {
            $breaks->each->delete();
            TimestampService::startWork();

            return;
        }

        // Keep an empty break, so a start app can still continue later
        $breaks->reject(fn (Timestamp $break): bool => $break->is($first))->each->delete();
        $first->update(['ended_at' => $first->started_at, 'last_ping_at' => $first->started_at]);
    }

    /**
     * The automatic break at the end of the timeline, newest part first. A break is split at midnight.
     *
     * @return Collection<int, Timestamp>
     */
    private function latestAutomaticBreaks(): Collection
    {
        $breaks = collect();
        foreach ($this->recorded()->latest('started_at')->latest('id')->limit(10)->get() as $timestamp) {
            $isNext = $breaks->isEmpty() || $timestamp->ended_at?->diffInSeconds($breaks->last()->started_at, true) <= 2;
            if ($timestamp->source !== Timestamp::SOURCE_AUTOMATIC || ! $isNext) {
                break;
            }
            $breaks->push($timestamp);
        }

        return $breaks;
    }

    private function isRunning(): bool
    {
        return Timestamp::whereNull('ended_at')->exists();
    }

    private function hasEntriesSinceDayStart(): bool
    {
        return $this->recorded()->where('ended_at', '>=', $this->dayStart())->exists();
    }

    private function dayStart(): CarbonInterface
    {
        $start = Date::today()->setTime(self::DAY_START_HOUR, 0);

        return Date::now()->lessThan($start) ? $start->subDay() : $start;
    }

    /**
     * Entries from the timer, without imported ones.
     */
    private function recorded(): Builder
    {
        return Timestamp::query()->where(
            fn ($query) => $query->whereNull('source')->orWhere('source', Timestamp::SOURCE_AUTOMATIC)
        );
    }

    private function exclusively(callable $callback): void
    {
        if ($this->settings->automaticTimer) {
            Cache::lock('automatic-timer', 10)->get($callback);
        }
    }
}
