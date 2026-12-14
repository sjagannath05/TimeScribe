<?php

declare(strict_types=1);

namespace App\Settings;

use Spatie\LaravelSettings\Settings;

class GeneralSettings extends Settings
{
    public const array AUTOMATIC_TIMER_APPS = [
        'com.apple.Terminal' => 'start',
        'com.apple.ScreenSharing' => 'start',
        'com.macromates.TextMate' => 'start',
        'com.electron.dockerdesktop' => 'start',
        'com.electron.sdm' => 'start',
        'com.electron.fellow' => 'start',
        'com.microsoft.teams2' => 'start',
        'com.google.Chrome.app.kjgfgldnnfoeklkmfkjfagphfepbbdan' => 'start',
        'com.google.Chrome' => 'resume',
        'com.apple.finder' => 'resume',
        'io.tailscale.ipn.macsys' => 'resume',
    ];

    public string $id;

    public string $locale;

    public ?string $timezone = null;

    public bool $showTimerOnUnlock;

    public ?string $holidayRegion = null;

    public ?string $stopBreakAutomatic = null;

    public ?string $stopBreakAutomaticActivationTime = null;

    public ?int $stopWorkTimeReset = null;

    public ?int $stopBreakTimeReset = null;

    public bool $appActivityTracking;

    public bool $terminalFolderTracking = false;

    public bool $wizard_completed;

    public string $theme;

    public string $default_overview = 'week';

    public string $timeline_display = 'detailed';

    public bool $automaticTimer = false;

    public int $automaticTimerIdleMinutes = 15;

    /** @var array<string, string> */
    public array $automaticTimerApps = self::AUTOMATIC_TIMER_APPS;

    public static function group(): string
    {
        return 'general';
    }
}
