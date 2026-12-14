<?php

declare(strict_types=1);

use App\Events\TimerStarted;
use App\Events\TimerStopped;
use App\Listeners\StandbyOrLocked;
use App\Listeners\Unlocked;
use App\Models\Project;
use App\Models\Timestamp;
use App\Services\AutomaticTimerService;
use App\Services\FrontmostAppService;
use App\Services\TimestampService;
use App\Settings\GeneralSettings;
use App\Settings\ProjectSettings;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Native\Desktop\Events\PowerMonitor\ScreenLocked;
use Native\Desktop\Events\PowerMonitor\ScreenUnlocked;
use Native\Desktop\Facades\PowerMonitor;

const START_APP = 'com.apple.Terminal';
const RESUME_APP = 'com.google.Chrome';

beforeEach(function (): void {
    Event::fake([TimerStarted::class, TimerStopped::class]);
    Queue::fake();
    $this->travelTo(Date::parse('2026-01-06 10:00:00'));

    $settings = resolve(GeneralSettings::class);
    $settings->automaticTimer = true;
    $settings->automaticTimerIdleMinutes = 10;
    $settings->automaticTimerApps = [START_APP => 'start', RESUME_APP => 'resume'];
    $settings->showTimerOnUnlock = false;
    $settings->save();
});

function tick(?string $app = START_APP, int $idleSeconds = 0): void
{
    PowerMonitor::shouldReceive('getSystemIdleTime')->andReturn($idleSeconds)->byDefault();
    test()->mock(FrontmostAppService::class)->shouldReceive('identifier')->andReturn($app)->byDefault();
    resolve(AutomaticTimerService::class)->tick();
}

/** @return list<string> */
function entries(): array
{
    return Timestamp::orderBy('started_at')->orderBy('id')->get()->map(fn (Timestamp $timestamp): string => implode(' ', [
        $timestamp->type->value,
        $timestamp->started_at->format('H:i'),
        $timestamp->ended_at?->format('H:i') ?? 'running',
    ]))->all();
}

it('starts the day with a start app but not with a resume app', function (): void {
    tick(RESUME_APP);
    expect(entries())->toBe([]);

    tick('com.apple.finder');
    expect(entries())->toBe([]);

    tick(START_APP);
    expect(entries())->toBe(['work 10:00 running']);
});

it('does not start from an app that runs while nobody uses the computer', function (): void {
    tick(START_APP, idleSeconds: 300);

    expect(entries())->toBe([]);
});

it('does nothing when it is switched off', function (): void {
    $settings = resolve(GeneralSettings::class);
    $settings->automaticTimer = false;
    $settings->save();

    tick(START_APP);

    expect(entries())->toBe([]);
});

it('starts a break from the last input after the idle limit and resumes with the project', function (): void {
    $project = Project::create(['name' => 'web-shop', 'color' => '#000000']);
    $projectSettings = resolve(ProjectSettings::class);
    $projectSettings->currentProject = $project->id;
    $projectSettings->save();
    TimestampService::startWork();

    $this->travelTo(Date::parse('2026-01-06 10:39:00'));
    tick(START_APP, idleSeconds: 9 * 60);
    expect(entries())->toBe(['work 10:00 running']);

    $this->travelTo(Date::parse('2026-01-06 10:40:00'));
    tick(START_APP, idleSeconds: 10 * 60);
    expect(entries())->toBe(['work 10:00 10:30', 'break 10:30 running']);

    $this->travelTo(Date::parse('2026-01-06 10:50:00'));
    tick(RESUME_APP);
    expect(entries())->toBe(['work 10:00 10:30', 'break 10:30 10:50', 'work 10:50 running'])
        ->and(Timestamp::latest('id')->first()->project_id)->toBe($project->id);
});

it('breaks on lock and resumes on unlock', function (): void {
    TimestampService::startWork();
    $this->travelTo(Date::parse('2026-01-06 11:00:00'));
    resolve(StandbyOrLocked::class)->handle(new ScreenLocked);
    $this->travelTo(Date::parse('2026-01-06 11:20:00'));
    resolve(Unlocked::class)->handle(new ScreenUnlocked);

    expect(entries())->toBe(['work 10:00 11:00', 'break 11:00 11:20', 'work 11:20 running']);
});

it('resumes a break the user forgot to end, but not in the first minutes', function (): void {
    TimestampService::startWork();
    $this->travelTo(Date::parse('2026-01-06 11:00:00'));
    TimestampService::startBreak();

    $this->travelTo(Date::parse('2026-01-06 11:04:00'));
    tick(START_APP);
    expect(entries())->toBe(['work 10:00 11:00', 'break 11:00 running']);

    $this->travelTo(Date::parse('2026-01-06 11:30:00'));
    tick('com.apple.finder');
    expect(entries())->toBe(['work 10:00 11:00', 'break 11:00 running']);

    tick(RESUME_APP);
    expect(entries())->toBe(['work 10:00 11:00', 'break 11:00 11:30', 'work 11:30 running']);
});

it('stays stopped when the user stops during an automatic break', function (): void {
    TimestampService::startWork();
    $this->travelTo(Date::parse('2026-01-06 18:00:00'));
    resolve(StandbyOrLocked::class)->handle(new ScreenLocked);
    $this->travelTo(Date::parse('2026-01-06 18:10:00'));
    TimestampService::stop();
    resolve(Unlocked::class)->handle(new ScreenUnlocked);
    tick(START_APP);

    expect(entries())->toBe(['work 10:00 18:00', 'break 18:00 18:10']);
});

it('stays stopped until the next day after the user stops', function (): void {
    $this->travelTo(Date::parse('2026-01-06 23:20:00'));
    TimestampService::startWork();
    $this->travelTo(Date::parse('2026-01-06 23:28:00'));
    TimestampService::stop();

    $this->travelTo(Date::parse('2026-01-07 00:30:00'));
    tick(START_APP);
    expect(entries())->toBe(['work 23:20 23:28']);

    $this->travelTo(Date::parse('2026-01-07 08:00:00'));
    tick(START_APP);
    expect(entries())->toBe(['work 23:20 23:28', 'work 08:00 running']);
});

it('does not count a night away and waits for a start app', function (): void {
    TimestampService::startWork();
    $this->travelTo(Date::parse('2026-01-06 22:00:00'));
    resolve(StandbyOrLocked::class)->handle(new ScreenLocked);

    $this->travelTo(Date::parse('2026-01-07 05:30:00'));
    TimestampService::ping();
    resolve(Unlocked::class)->handle(new ScreenUnlocked);
    tick(RESUME_APP);
    expect(entries())->toBe(['work 10:00 22:00', 'break 22:00 22:00']);

    $this->travelTo(Date::parse('2026-01-07 06:00:00'));
    tick(START_APP);
    expect(entries())->toBe(['work 10:00 22:00', 'work 06:00 running']);
});

it('turns time asleep without a lock event into a break', function (): void {
    $settings = resolve(GeneralSettings::class);
    $settings->stopWorkTimeReset = 10;
    $settings->save();
    TimestampService::startWork();

    $this->travelTo(Date::parse('2026-01-06 10:45:00'));
    TimestampService::ping();
    tick(START_APP);

    expect(entries())->toBe(['work 10:00 10:00', 'break 10:00 10:45', 'work 10:45 running']);
});

it('offers every default app by name', function (): void {
    $this->get(route('settings.start-stop.edit'))
        ->assertInertia(fn (Assert $page): Assert => $page->where(
            'apps',
            fn ($apps): bool => collect(GeneralSettings::AUTOMATIC_TIMER_APPS)->keys()->diff(collect($apps)->pluck('identifier'))->isEmpty()
        ));
});

it('saves the automatic timer settings', function (): void {
    $this->patch(route('settings.start-stop.update'), [
        'stopWorkTimeReset' => '0',
        'stopBreakTimeReset' => '0',
        'automaticTimer' => true,
        'automaticTimerIdleMinutes' => '20',
        'automaticTimerApps' => [START_APP => 'resume'],
    ])->assertRedirect(route('settings.start-stop.edit'));

    $settings = resolve(GeneralSettings::class)->refresh();
    expect($settings->automaticTimerIdleMinutes)->toBe(20)
        ->and($settings->automaticTimerApps)->toBe([START_APP => 'resume']);

    $this->patch(route('settings.start-stop.update'), [
        'stopWorkTimeReset' => '0',
        'stopBreakTimeReset' => '0',
        'automaticTimerApps' => [START_APP => 'explode'],
    ])->assertSessionHasErrors();
});
