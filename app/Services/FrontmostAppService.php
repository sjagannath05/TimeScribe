<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Process;
use Throwable;

class FrontmostAppService
{
    private const int TIMEOUT_SECONDS = 3;

    /**
     * Bundle identifier of the macOS app in front.
     */
    public function identifier(): ?string
    {
        try {
            $front = trim(Process::timeout(self::TIMEOUT_SECONDS)->run(['/usr/bin/lsappinfo', 'front'])->output());
            if (! str_starts_with($front, 'ASN:')) {
                return null;
            }

            $info = Process::timeout(self::TIMEOUT_SECONDS)
                ->run(['/usr/bin/lsappinfo', 'info', '-only', 'bundleID', '-app', $front])
                ->output();
        } catch (Throwable) {
            return null;
        }

        return preg_match('/(?:bundleID|"CFBundleIdentifier")\s*=\s*"([^"]+)"/', $info, $matches) ? $matches[1] : null;
    }
}
