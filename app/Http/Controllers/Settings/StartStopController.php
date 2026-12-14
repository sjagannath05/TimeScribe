<?php

declare(strict_types=1);

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateStartStopSettingsRequest;
use App\Models\ActivityHistory;
use App\Settings\GeneralSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Redirector;
use Inertia\Inertia;

class StartStopController extends Controller
{
    private const array COMMON_APPS = [
        'com.apple.Terminal' => 'Terminal',
        'com.apple.ScreenSharing' => 'Screen Sharing',
        'com.apple.finder' => 'Finder',
        'com.macromates.TextMate' => 'TextMate',
        'com.electron.dockerdesktop' => 'Docker Desktop',
        'com.electron.sdm' => 'SDM',
        'com.electron.fellow' => 'Fellow',
        'com.microsoft.teams2' => 'Microsoft Teams',
        'com.google.Chrome.app.kjgfgldnnfoeklkmfkjfagphfepbbdan' => 'Google Meet',
        'io.tailscale.ipn.macsys' => 'Tailscale',
        'com.googlecode.iterm2' => 'iTerm',
        'com.microsoft.VSCode' => 'Visual Studio Code',
        'com.google.Chrome' => 'Google Chrome',
        'com.apple.Safari' => 'Safari',
        'org.mozilla.firefox' => 'Firefox',
    ];

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(GeneralSettings $settings)
    {
        return Inertia::render('Settings/StartStop/Edit', [
            'stopBreakAutomatic' => $settings->stopBreakAutomatic,
            'stopBreakAutomaticActivationTime' => $settings->stopBreakAutomaticActivationTime,
            'stopWorkTimeReset' => $settings->stopWorkTimeReset,
            'stopBreakTimeReset' => $settings->stopBreakTimeReset,
            'automaticTimer' => $settings->automaticTimer,
            'automaticTimerIdleMinutes' => $settings->automaticTimerIdleMinutes,
            'automaticTimerApps' => (object) $settings->automaticTimerApps,
            'apps' => $this->knownApps(),
        ]);
    }

    /**
     * @return list<array{identifier: string, name: string}>
     */
    private function knownApps(): array
    {
        return ActivityHistory::query()
            ->selectRaw('app_identifier, MAX(app_name) as app_name')
            ->groupBy('app_identifier')
            ->pluck('app_name', 'app_identifier')
            ->union(self::COMMON_APPS)
            ->sort(SORT_NATURAL | SORT_FLAG_CASE)
            ->map(fn (string $name, string $identifier): array => ['identifier' => $identifier, 'name' => $name])
            ->values()
            ->all();
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(UpdateStartStopSettingsRequest $request, GeneralSettings $settings): Redirector|RedirectResponse
    {
        $data = $request->validated();

        $settings->stopBreakAutomatic = $data['stopBreakAutomatic'] ?? null;
        $settings->stopBreakAutomaticActivationTime = $data['stopBreakAutomaticActivationTime'] ?? null;
        $settings->stopWorkTimeReset = ((int) $data['stopWorkTimeReset']) ?? null;
        $settings->stopBreakTimeReset = ((int) $data['stopBreakTimeReset']) ?? null;
        $settings->automaticTimer = $data['automaticTimer'] ?? $settings->automaticTimer;
        $settings->automaticTimerIdleMinutes = (int) ($data['automaticTimerIdleMinutes'] ?? $settings->automaticTimerIdleMinutes);
        $settings->automaticTimerApps = $data['automaticTimerApps'] ?? $settings->automaticTimerApps;
        $settings->save();

        return to_route('settings.start-stop.edit');
    }
}
