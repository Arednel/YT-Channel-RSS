<?php

return [
    'youtube' => [
        'channel' => [
            'invalid_url' => 'Use a YouTube channel link like https://youtube.com/@channel or https://youtube.com/channel/UC...',
            'duplicate' => 'This channel is already added.',
            'deleted_during_sync' => 'Channel was deleted during synchronization.',
            'fetch_failed' => 'Unable to fetch channel metadata and video list from YouTube.',
            'rate_limited' => 'YouTube rate limit was reached while fetching the channel.',
            'videos_list_missing' => 'Channel fetch did not produce a video list.',
            'sync_failed' => 'Channel synchronization failed.',
        ],
        'video' => [
            'source_chunk_missing' => 'Video chunk input file is missing.',
            'output_chunk_missing' => 'Video chunk fetch did not produce an output file.',
            'partial_failure' => 'One or more videos in the chunk failed to fetch.',
            'fetch_failed' => 'Unable to fetch video metadata from YouTube.',
            'rate_limited' => 'YouTube rate limit was reached while fetching videos.',
            'rate_limit_exceeded' => 'YouTube rate limit retries were exhausted while fetching videos.',
            'batch_failed' => 'One or more video chunks failed after retries.',
        ],
        'feed' => [
            'not_found' => 'Feed XML not found. Sync the channel first.',
            'write_failed' => 'Unable to write the channel feed file.',
            'build_failed' => 'Feed build failed.',
            'copy_busy' => 'RSS is being created/updated right now. Please wait until status is idle.',
            'copy_requires_idle' => 'RSS link can be copied only when status is idle.',
        ],
        'delete' => [
            'failed' => 'Channel deletion failed.',
        ],
        'yt_dlp' => [
            'venv_missing' => 'Python virtual environment interpreter was not found.',
            'update_failed' => 'Unable to update yt-dlp.',
        ],
    ],
];
