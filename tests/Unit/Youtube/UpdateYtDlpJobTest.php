<?php

namespace Tests\Unit\Youtube;

use App\Exceptions\YoutubeException;
use App\Jobs\UpdateYtDlpJob;
use App\Support\PythonBinaryResolver;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class UpdateYtDlpJobTest extends TestCase
{
    public function test_it_runs_pip_upgrade_without_cache_and_records_last_success(): void
    {
        Cache::flush();
        config()->set('youtube.yt_dlp_auto_update_enabled', true);
        config()->set('youtube.yt_dlp_update_min_interval_hours', 0);
        config()->set('youtube.yt_dlp_update_timeout_seconds', 1200);

        $createdVenv = false;
        $venvDirectory = base_path('python/venv');
        $stubPython = $venvDirectory . '/bin/python';

        if (PythonBinaryResolver::resolveVenv() === null) {
            File::ensureDirectoryExists(dirname($stubPython));
            File::put($stubPython, '');
            $createdVenv = true;
        }

        $expectedPython = PythonBinaryResolver::resolveVenvOrFail();

        Process::fake(fn() => Process::result(output: '2026.12.06'));
        Process::preventStrayProcesses();

        try {
            (new UpdateYtDlpJob('manual-command', false))->handle();

            Process::assertRan(function (PendingProcess $process) use ($expectedPython): bool {
                return $process->command === [
                    $expectedPython,
                    '-m',
                    'pip',
                    'install',
                    '--upgrade',
                    '--no-cache-dir',
                    '--disable-pip-version-check',
                    'yt-dlp[default,deno]',
                ];
            });

            $this->assertNotNull(Cache::get('youtube:yt-dlp:last-successful-update-at'));
        } finally {
            if ($createdVenv) {
                File::deleteDirectory($venvDirectory);
            }
        }
    }

    public function test_it_throws_semantic_error_code_when_pip_upgrade_fails(): void
    {
        Cache::flush();
        config()->set('youtube.yt_dlp_auto_update_enabled', true);
        config()->set('youtube.yt_dlp_update_min_interval_hours', 0);

        $createdVenv = false;
        $venvDirectory = base_path('python/venv');
        $stubPython = $venvDirectory . '/bin/python';

        if (PythonBinaryResolver::resolveVenv() === null) {
            File::ensureDirectoryExists(dirname($stubPython));
            File::put($stubPython, '');
            $createdVenv = true;
        }

        Process::fake([
            '*' => Process::sequence()
                ->push(Process::result(output: '2026.03.17'))
                ->push(Process::result(errorOutput: 'PermissionError: denied', exitCode: 1)),
        ]);
        Process::preventStrayProcesses();

        try {
            $this->expectException(YoutubeException::class);
            $this->expectExceptionMessage('youtube.yt_dlp.update_failed');

            (new UpdateYtDlpJob('manual-command', false))->handle();
        } finally {
            if ($createdVenv) {
                File::deleteDirectory($venvDirectory);
            }
        }
    }
}
