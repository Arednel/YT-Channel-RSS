<?php

namespace Tests\Unit\Youtube;

use App\Exceptions\YoutubeException;
use App\Models\YoutubeChannel;
use App\Support\Youtube\ChannelFetchRunner;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class ChannelFetchRunnerTest extends TestCase
{
    public function test_it_passes_normalized_retention_to_the_python_process(): void
    {
        config()->set('logging.retention_days', '45');
        $channel = new YoutubeChannel([
            'youtube_id' => '@retention-' . uniqid(),
        ]);
        $outputDirectory = base_path('python/yt-dlp_jsons/' . $channel->youtube_id);

        Process::fake(fn() => Process::result());
        Process::preventStrayProcesses();

        try {
            app(ChannelFetchRunner::class)->run($channel);

            Process::assertRan(function (PendingProcess $process): bool {
                return $process->environment === ['LOG_RETENTION_DAYS' => '45']
                    && is_array($process->command)
                    && in_array(base_path('python/yt-dlp/channel_fetch.py'), $process->command, true);
            });
        } finally {
            File::deleteDirectory($outputDirectory);
        }
    }

    public function test_it_throws_semantic_error_codes_when_channel_fetch_process_fails(): void
    {
        $channel = new YoutubeChannel([
            'youtube_id' => '@fetch-fail-' . uniqid(),
        ]);
        $outputDirectory = base_path('python/yt-dlp_jsons/' . $channel->youtube_id);

        Process::fake([
            '*' => Process::sequence()
                ->push(Process::result(errorOutput: 'ERROR: HTTP Error 429: Too Many Requests', exitCode: 1))
                ->push(Process::result(errorOutput: 'ERROR: Unable to extract uploader id', exitCode: 1)),
        ]);
        Process::preventStrayProcesses();

        try {
            try {
                app(ChannelFetchRunner::class)->run($channel);
                $this->fail('Expected rate-limit failure to throw.');
            } catch (YoutubeException $exception) {
                $this->assertSame('youtube.channel.rate_limited', $exception->getMessage());
            }

            try {
                app(ChannelFetchRunner::class)->run($channel);
                $this->fail('Expected generic fetch failure to throw.');
            } catch (YoutubeException $exception) {
                $this->assertSame('youtube.channel.fetch_failed', $exception->getMessage());
            }
        } finally {
            File::deleteDirectory($outputDirectory);
        }
    }
}
