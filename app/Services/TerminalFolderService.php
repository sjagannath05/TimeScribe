<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\Process;
use Throwable;

class TerminalFolderService
{
    private const int TIMEOUT_SECONDS = 3;

    private const array TTY_SCRIPTS = [
        'com.apple.Terminal' => 'tell application id "com.apple.Terminal" to get tty of selected tab of front window',
        'com.googlecode.iterm2' => 'tell application id "com.googlecode.iterm2" to get tty of current session of current window',
    ];

    /**
     * Name of the project folder open in the selected tab of a terminal app.
     */
    public function currentFolder(string $appIdentifier): ?string
    {
        $script = self::TTY_SCRIPTS[$appIdentifier] ?? null;
        if ($script === null) {
            return null;
        }

        $tty = trim($this->run(['/usr/bin/osascript', '-e', $script]));
        if (! preg_match('#^/dev/(ttys\d+)$#', $tty, $matches)) {
            return null;
        }

        $processId = $this->foregroundProcessId($matches[1]);
        if ($processId === null) {
            return null;
        }

        $output = $this->run(['/usr/sbin/lsof', '-a', '-p', (string) $processId, '-d', 'cwd', '-Fn']);

        return preg_match('#^n(/.*)$#m', $output, $matches) ? $this->folderName($matches[1]) : null;
    }

    private function foregroundProcessId(string $tty): ?int
    {
        $foreground = [];
        foreach (explode("\n", $this->run(['/bin/ps', '-t', $tty, '-o', 'pid=,pgid=,tpgid='])) as $line) {
            $columns = preg_split('/\s+/', trim($line));
            if (count($columns) === 3 && $columns[1] === $columns[2]) {
                $foreground[$columns[0]] = $columns[1];
            }
        }

        // The group leader is the command that was typed; the others are its children
        $leader = array_find_key($foreground, fn (string $group, int|string $processId): bool => (string) $processId === $group);

        return $leader ?? array_key_first($foreground);
    }

    private function folderName(string $path): string
    {
        if ($path === getenv('HOME')) {
            return '~';
        }

        for ($folder = $path; $folder !== '/'; $folder = dirname($folder)) {
            $git = $folder.'/.git';
            if (@is_dir($git)) {
                return basename($folder);
            }
            if (@is_file($git)) {
                // Linked worktrees point back to the repository they belong to
                return preg_match('#^gitdir: (.+)/\.git/worktrees/#', (string) @file_get_contents($git), $matches)
                    ? basename($matches[1])
                    : basename($folder);
            }
        }

        return basename($path) ?: '/';
    }

    /**
     * @param  list<string>  $command
     */
    private function run(array $command): string
    {
        try {
            return Process::timeout(self::TIMEOUT_SECONDS)->run($command)->output();
        } catch (Throwable) {
            return '';
        }
    }
}
