<?php

declare(strict_types=1);

use Spatie\LaravelSettings\Migrations\SettingsMigration;

return new class extends SettingsMigration
{
    public function up(): void
    {
        if (! $this->migrator->exists('general.terminalFolderTracking')) {
            $this->migrator->add('general.terminalFolderTracking', false);
        }
    }

    public function down(): void
    {
        $this->migrator->delete('general.terminalFolderTracking');
    }
};
