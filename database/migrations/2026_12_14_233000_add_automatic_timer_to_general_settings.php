<?php

declare(strict_types=1);

use App\Settings\GeneralSettings;
use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    private const array DEFAULTS = [
        'general.automaticTimer' => false,
        'general.automaticTimerIdleMinutes' => 15,
        'general.automaticTimerApps' => GeneralSettings::AUTOMATIC_TIMER_APPS,
    ];

    public function up(): void
    {
        foreach (self::DEFAULTS as $name => $value) {
            if (! $this->migrator->exists($name)) {
                $this->migrator->add($name, $value);
            }
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::DEFAULTS) as $name) {
            $this->migrator->delete($name);
        }
    }
};
