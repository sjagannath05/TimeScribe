<?php

declare(strict_types=1);

use App\Services\TerminalFolderService;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

uses(TestCase::class);

beforeEach(function (): void {
    Process::preventStrayProcesses();
    $this->root = storage_path('framework/testing/terminal-folder-'.uniqid());
    File::ensureDirectoryExists($this->root);
});

afterEach(function (): void {
    File::deleteDirectory($this->root);
});

function fakeTerminal(string $folder, string $tty = "/dev/ttys004\n"): void
{
    Process::fake([
        '*osascript*' => Process::result($tty),
        '*ps*' => Process::result("  100   100   300\n  301   300   300\n  300   300   300\n"),
        '*lsof*' => Process::result("p300\nfcwd\nn{$folder}\n"),
    ]);
}

it('returns the folder of the foreground process in the selected tab', function (string $identifier): void {
    fakeTerminal('/outside-any-repository/notes');

    expect(resolve(TerminalFolderService::class)->currentFolder($identifier))->toBe('notes');

    Process::assertRan(fn ($process): bool => $process->command === ['/usr/sbin/lsof', '-a', '-p', '300', '-d', 'cwd', '-Fn']);
})->with(['com.apple.Terminal', 'com.googlecode.iterm2']);

it('uses the repository name inside a subfolder', function (): void {
    File::ensureDirectoryExists($this->root.'/web-shop/.git');
    File::ensureDirectoryExists($this->root.'/web-shop/src/deep');
    fakeTerminal($this->root.'/web-shop/src/deep');

    expect(resolve(TerminalFolderService::class)->currentFolder('com.apple.Terminal'))->toBe('web-shop');
});

it('uses the main repository name inside a linked worktree', function (): void {
    File::ensureDirectoryExists($this->root.'/fix-login');
    File::put($this->root.'/fix-login/.git', "gitdir: {$this->root}/web-shop/.git/worktrees/fix-login\n");
    fakeTerminal($this->root.'/fix-login');

    expect(resolve(TerminalFolderService::class)->currentFolder('com.apple.Terminal'))->toBe('web-shop');
});

it('ignores other apps without starting a process', function (): void {
    Process::fake();

    expect(resolve(TerminalFolderService::class)->currentFolder('com.google.Chrome'))->toBeNull();

    Process::assertNothingRan();
});

it('returns null when the tab cannot be read', function (string $tty): void {
    fakeTerminal($this->root, $tty);

    expect(resolve(TerminalFolderService::class)->currentFolder('com.apple.Terminal'))->toBeNull();

    Process::assertDidntRun(fn ($process): bool => in_array('/usr/sbin/lsof', (array) $process->command));
})->with(['', "missing value\n", "/dev/ttys004; whoami\n"]);
