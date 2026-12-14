<?php

declare(strict_types=1);

use App\Console\Commands\ActiveApp;
use App\Models\ActivityHistory;
use App\Settings\GeneralSettings;
use Illuminate\Support\Facades\Date;
use Inertia\Testing\AssertableInertia as Assert;

function recordActivity(?string $detail): void
{
    $method = new ReflectionMethod(ActiveApp::class, 'updateActivity');
    $method->invoke(new ActiveApp, [
        'identifier' => 'com.apple.Terminal',
        'name' => 'Terminal',
        'category' => null,
        'icon' => 'terminal.png',
        'detail' => $detail,
    ]);
}

it('starts a new activity when the terminal folder changes', function (): void {
    $this->travelTo(Date::parse('2026-01-05 10:00:00'));
    recordActivity('web-shop');
    $this->travel(4)->seconds();
    recordActivity('web-shop');
    $this->travel(3)->seconds();
    recordActivity('personal');

    expect(ActivityHistory::orderBy('id')->get()->map->only(['detail', 'duration'])->all())->toBe([
        ['detail' => 'web-shop', 'duration' => 6],
        ['detail' => 'personal', 'duration' => 4],
    ]);
});

it('lists folder totals under their app', function (): void {
    foreach ([['web-shop', 3600], ['personal', 600], ['web-shop', 1800], [null, 300]] as $index => [$detail, $duration]) {
        $startedAt = Date::parse('2026-01-05 08:00:00')->addHours($index * 2);
        ActivityHistory::create([
            'app_name' => 'Terminal',
            'app_identifier' => 'com.apple.Terminal',
            'app_icon' => 'terminal.png',
            'detail' => $detail,
            'started_at' => $startedAt,
            'ended_at' => $startedAt->copy()->addSeconds($duration),
            'duration' => $duration,
        ]);
    }

    $this->get(route('app-activity.index', ['startDate' => '2026-01-05', 'endDate' => '2026-01-05']))
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('historyApp.0.sum', 6300)
            ->where('historyApp.0.details', [
                ['name' => 'web-shop', 'sum' => 5400],
                ['name' => 'personal', 'sum' => 600],
                ['name' => null, 'sum' => 300],
            ])
        );
});

it('has no folder list for apps without folders', function (): void {
    ActivityHistory::create([
        'app_name' => 'Slack',
        'app_identifier' => 'com.tinyspeck.slackmacgap',
        'app_icon' => 'slack.png',
        'started_at' => Date::parse('2026-01-05 08:00:00'),
        'ended_at' => Date::parse('2026-01-05 08:10:00'),
        'duration' => 600,
    ]);

    $this->get(route('app-activity.index', ['startDate' => '2026-01-05', 'endDate' => '2026-01-05']))
        ->assertInertia(fn (Assert $page): Assert => $page->where('historyApp.0.details', []));
});

it('keeps folder tracking off until it is switched on', function (): void {
    $settings = resolve(GeneralSettings::class);
    expect($settings->terminalFolderTracking)->toBeFalse();

    $this->patch(route('settings.general.update'), [
        'openAtLogin' => false,
        'theme' => $settings->theme,
        'showTimerOnUnlock' => $settings->showTimerOnUnlock,
        'holidayRegion' => $settings->holidayRegion,
        'locale' => 'en_US',
        'appActivityTracking' => true,
        'terminalFolderTracking' => true,
        'timezone' => 'UTC',
        'default_overview' => 'week',
        'timeline_display' => 'detailed',
    ])->assertRedirect(route('settings.general.edit'));

    expect($settings->refresh()->terminalFolderTracking)->toBeTrue();
});
