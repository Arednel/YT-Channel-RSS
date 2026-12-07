# Architecture

This document describes how YT-Channel RSS works at runtime and how its major application pieces fit together.

For installation, environment variables, Options settings, recovery commands, and other configuration, see [CONFIGURATION.md](CONFIGURATION.md).  
For test commands and the test inventory, see [TESTING.md](TESTING.md).

## Main Application Flows

### Channels

`GET /` is the main Channels page.

1. `YoutubeChannelController@index` renders `resources/views/Index.blade.php`.
2. `app/Livewire/YoutubeRssChannels.php` owns the shared search input and passes it to the table through Livewire model binding.
3. `app/Livewire/YoutubeRssChannelsTable.php` owns table behavior:
   - add channel
   - delete channel
   - search
   - sorting
   - pagination
   - synchronization status and progress display
   - RSS link copy feedback
4. `YoutubeRssChannelsTable` normalizes search and sort state, builds the `youtube_channels` query, and reads the saved page size through `Option::channelsPerPage()`.
5. Blade renders the paginated or unlimited result set.

The Channels table uses `wire:poll.500ms` so queued and background status changes appear without a manual page refresh.

Search and sort state is kept in the URL query string (`search` on `YoutubeRssChannels`; `sort` and `dir` on `YoutubeRssChannelsTable`), and changing search or sorting resets pagination to page 1. Search can match stored channel names, preferred and stable YouTube identifiers, status, `updated_at`, pasted YouTube URLs, and local feed URLs.

The delete modal loads its channel choices independently from the current table page so any stored channel can be selected for deletion even when it is not on the visible page.

RSS links can be copied only while the channel is `idle`. `YoutubeRssChannelsTable` dispatches a browser event with the generated feed URL, and `public/js/rss-copy-to-clipboard.js` copies it using the Clipboard API or a fallback textarea path.

### Add Channel and Synchronize

Adding a channel creates the local record and starts the background synchronization pipeline.

1. `YoutubeRssChannelsTable` validates the submitted HTTPS YouTube channel URL.
2. `YoutubeChannelReference` normalizes the reference into `youtube_id` (preferred route and display identity) and `youtube_channel_id` (stable `UC...` identity when already known).
3. `YoutubeChannel::matchingReference()` prevents duplicates across handle and stable-ID forms that are already known locally.
4. A `youtube_channels` row is created with the default `idle` status.
5. `DispatchSyncYoutubeChannelJobAction` acquires the `SyncYoutubeChannelJob` Laravel unique lock, marks the channel `queued`, and dispatches the job. If dispatch throws, previous status, error, and progress values are restored and the lock is released.
6. `SyncYoutubeChannelJob` dispatches an ordered Laravel job chain:
   - `FetchYoutubeChannelInfoAndVideoListJob`
   - `DispatchYoutubeVideoSyncPhaseJob`
7. `FetchYoutubeChannelInfoAndVideoListJob` calls `RunYoutubeChannelSyncAction::fetchChannelInfoAndVideoList()`, which marks the channel `fetching video list` and runs `ChannelFetchRunner`.
8. `ChannelFetchRunner` runs `python/yt-dlp/channel_fetch.py`, writing `channel.json` and `videos.jsonl`.
9. Laravel reads `channel.json`, updates the channel name and stable identity, and reconciles duplicate channel records.
10. `DispatchYoutubeVideoSyncPhaseJob` calls `RunYoutubeChannelSyncAction::dispatchVideoPhase()`, where `VideoChunkPlanner` reads `videos.jsonl` and prepares chunk jobs for videos that need detail metadata.

When detail work is required:

1. `DispatchYoutubeVideoChunkBatchAction` marks the channel `fetching videos`, dispatches a Laravel batch of `FetchYoutubeVideoChunkJob` jobs, and stores the batch ID and progress totals on the channel.
2. Chunk jobs run independently and upsert usable video metadata into `youtube_videos`.
3. The batch `finally` callback invokes `FinalizeYoutubeVideoChunkBatchAction`.
4. On a successful batch, Laravel clears the active batch ID, marks the channel `building feed`, and dispatches `BuildYoutubeFeedJob`.
5. `BuildYoutubeFeedJob` reconciles the preferred identifier from persisted metadata, rebuilds the feed, and marks the channel `idle`.

When no detail work is required:

1. `last_video_id` is updated if the planner resolved one.
2. Identifier reconciliation runs with handle promotion enabled.
3. `FinalizeYoutubeChannelSyncWithoutBatchAction` marks the channel `building feed` if the feed file for the current `youtube_id` is missing, or `idle` if the existing feed can remain unchanged.
4. `BuildYoutubeFeedJob` is dispatched only when the feed file is missing.

The normal synchronization status flow is:

```text
idle
  -> queued
  -> fetching video list
  -> fetching videos       (when detail work exists)
  -> building feed         (when a feed build is required)
  -> idle
```

`YoutubeChannelStatus` also defines `syncing` as a busy state, though the current queue pipeline does not transition through it.

### Channel Identity Resolution

YT-Channel RSS treats a stable channel ID (`UC...`) and a user-facing handle (`@handle`) as two representations of the same YouTube channel:

- `youtube_channel_id` - stable `UC...` identity
- `youtube_id` - preferred route, display, feed, and artifact identity

Stable-ID input initially stores the `UC...` value in both columns; handle input starts with a `null` stable ID.

During synchronization, `YoutubeChannelReference` resolves:
- preferred handle from `uploader_id`, then handle-bearing `uploader_url` or `channel_url`
- stable ID from `channel_id`, then `id`

The initial channel-fetch phase stores the stable ID with handle updates disabled so the artifact directory path remains stable while `channel_fetch.py` and `VideoChunkPlanner` use it. Handle promotion runs later, either after a no-batch video phase or right before feed generation in `BuildYoutubeFeedJob`.

If synchronization discovers multiple local rows representing the same channel, `RunYoutubeChannelSyncAction` keeps the older local row as canonical and deletes newer duplicates. When a newer duplicate deletes itself during `fetchChannelInfoAndVideoList()`, its fetched artifact directory is removed immediately. Identifier updates are skipped if another surviving channel already owns the candidate value.

### Video Detail Fetching

`VideoChunkPlanner` turns `videos.jsonl` into bounded queued detail work:

1. Streams `videos.jsonl`, ignoring blank or invalid rows and duplicate video IDs.
2. Resolves `last_video_id` from the newest available timestamp or date, falling back to the first valid video ID.
3. Groups entries using `YOUTUBE_VIDEO_CHUNK_SIZE` and loads existing database state for each chunk's video IDs.
4. Skips videos already stored as normal (non-upcoming) rows and requeues stored `is_upcoming=true` rows so scheduled and live metadata can refresh.
5. Writes compact source chunks to `video_id_chunks/*.jsonl` and builds one `FetchYoutubeVideoChunkJob` per nonempty chunk.

`DispatchYoutubeVideoChunkBatchAction` creates a Laravel batch with `allowFailures()`, stores the channel ID in batch options, and links the channel to Laravel's `job_batches` record through `active_video_batch_id`.

Each `FetchYoutubeVideoChunkJob`:

1. Verifies that the channel still exists and still matches the expected `youtube_id`.
2. Runs `python/yt-dlp/video_fetch_chunk.py` with the configured worker thread count, retry delay, source and output paths, channel ID, and Python log file.
3. Parses the compact JSONL output, resolves UTC published, updated, and scheduled timestamps, and upserts usable rows into `youtube_videos`.
4. Increments persisted channel progress by the chunk's planned size.

Python fetches videos concurrently with `ThreadPoolExecutor`. `video_detail.py` classifies yt-dlp errors as `rate_limited`, `restricted`, `upcoming`, or `failed`. Restricted and upcoming videos can fall back to source-list metadata so they do not automatically fail the chunk.

Script exit codes handled by Laravel:
- `29` - rate limit detected; Laravel redispatches the chunk after the configured cooldown with one fewer Python worker thread (down to 1), adding the retry job to the same batch when applicable, up to the configured retry limit
- `30` - one or more hard failures remained; fails the queue job (along with other nonzero exits or missing output files)

Published dates prefer timestamp metadata and fall back to `release_date` and `upload_date`, with upcoming and live videos preferring release timing. Persisted video timestamps are UTC.

`SkipIfYoutubeBatchCancelled` prevents cancelled batch jobs from running. `YoutubeBatchManager` resolves and cancels tracked batches inside a transaction using `lockForUpdate()`.

### Feed

`GET /feeds/{youtubeChannel:youtube_id}.xml` serves the generated Atom feed. Feed generation and HTTP serving are separate.

`BuildYoutubeFeedJob`:

1. Loads the channel and exits early if it was deleted or is being deleted.
2. Reconciles identifiers from persisted `channel.json` with handle promotion enabled, then reloads the channel.
3. Marks the channel `building feed` and calls `YoutubeFeedXmlBuilder`.
4. Marks the channel `idle` when the channel still exists and is not deleting.

`YoutubeFeedXmlBuilder` streams persisted videos ordered by descending `published_date` and descending `youtube_video_id` through `XMLWriter` using an Eloquent cursor. The generated Atom feed (with YouTube and Media RSS namespaces) is written to a `.tmp` file first and moved to `storage/app/public/feeds/{youtube_id}.xml`.

If generation throws, the temporary file is removed and the exception propagates. Exhausted feed-build retries mark the channel `feed failed` and record the error in `last_error`.

`YoutubeChannelController@feed` serves the prebuilt file directly from Laravel's `public` disk without calling YouTube or regenerating XML, returning `404` when missing. Responses use `application/atom+xml; charset=UTF-8`, explicit no-cache headers, and remove `ETag` and `Last-Modified` so RSS readers always receive the current feed rather than a `304` response.

### Delete Channel

Channel deletion is queued.

1. `YoutubeRssChannelsTable::deleteSelected()` cancels any active video batch through `YoutubeBatchManager`, marks the channel `deleting`, and dispatches `DeleteYoutubeChannelJob`.
2. `DeleteYoutubeChannelJob` loads the channel and defensively repeats active-batch cancellation.
3. It removes `storage/app/public/feeds/{youtube_id}.xml` and `python/yt-dlp_jsons/{youtube_id}`.
4. It deletes the `youtube_channels` row, cascading to related `youtube_videos` rows.

If the queued delete job fails while the row still exists, the channel is marked `failed` and the error is recorded in `last_error` and the YouTube log.

### Options

`GET /options` renders `resources/views/Options.blade.php` with a single `Pagination` section powered by `ChannelPaginationSettings`.

The current application setting is `channels_per_page`, stored in the `options` table and normalized by `Option` to a positive integer or `unlimited` (default `100`).

Available values and behavior are documented in [Pagination](CONFIGURATION.md#pagination).

### Scheduled Maintenance and yt-dlp Updates

Scheduled work is registered in `routes/console.php` and executed by `php artisan schedule:work`.

Channel maintenance runs `youtube:maintenance --scheduled` every 30 minutes with scheduler overlap protection. The command checks a cache-backed interval gate controlled by `YOUTUBE_MAINTENANCE_INTERVAL_MINUTES`; larger values reduce maintenance frequency, while values below 30 do not make the scheduler run more often.

`YoutubeMaintenanceCommand` selects either a requested local channel ID or all non-busy channels, skips channels with an active video batch or busy status, and dispatches synchronization through `DispatchSyncYoutubeChannelJobAction` (skipping channels whose unique sync lock is already held).

The scheduler also dispatches `UpdateYtDlpJob('weekly-schedule')` on the configured weekday and UTC time while automatic updates are enabled.

`YtDlpAutoUpdateManager` tracks consecutive qualifying failures separately for channel fetches and video detail chunks:
- a successful run clears that job type's failure counter
- rate-limit errors clear the counter and do not count toward an update trigger
- when consecutive failures exceed the configured threshold and the dispatch cooldown gate can be acquired, the counter is cleared and `UpdateYtDlpJob` is dispatched

`UpdateYtDlpJob` uses `WithoutOverlapping('yt-dlp-update')`, respects the auto-update toggle and minimum interval unless forced, requires the project Python virtual environment, runs `python -m pip install --upgrade --no-cache-dir --disable-pip-version-check yt-dlp[default,deno]`, stores the last successful update time in cache, and logs before/after versions.

How to run maintenance and manual or queued updates is documented in [Recovery and Maintenance](CONFIGURATION.md#recovery-and-maintenance) and [yt-dlp Auto-Update](CONFIGURATION.md#yt-dlp-auto-update).

## Application Structure

### Stack

- Backend: Laravel 12 on PHP 8.3
- Frontend: Blade, Livewire 4, plain CSS, and plain JavaScript
- Database: MySQL 8
- Background work: Laravel database queues, job chains, job batches, and scheduler
- YouTube metadata: Python scripts using `yt-dlp`
- Feed output: generated Atom XML on Laravel storage

Laravel is the application boundary: it owns state, validation, persistence, HTTP handling, queue coordination, and feed publication. Livewire handles interactive UI state, Blade renders views, and JavaScript is limited to browser-side interactions.

Python retrieves channel lists and video metadata through `yt-dlp`. It runs as a subprocess invoked by Laravel rather than as an independent web service and does not access the application database.

### Docker Startup

`compose.yaml` is the published runtime definition. Release automation publishes it as the `ghcr.io/arednel/yt-channel-rss` OCI Compose application, and it references the pre-built application and web images in GHCR. `compose.dev.yaml` is the standalone local source-build definition used to build those images from the checked-out repository.

Before MySQL starts, `secrets-init` runs `docker/init-secrets.php` to save `APP_KEY`, `DB_PASSWORD`, and a complete `laravel.env` in the `secrets` volume.

The app, queue, and scheduler containers mount `secrets` read-only at `/run/youtube-rss-secrets`, and their project `.env` symlink points to `laravel.env`. MySQL (and optional phpMyAdmin in `compose.dev.yaml`) mounts only `db_password` through `volume.subpath` and reads it through `_FILE` environment variables.

After MySQL is healthy, `app` runs `docker/docker-app-entrypoint.sh` (`php artisan migrate` followed by PHP-FPM). The `queue` (`php artisan queue:work`) and `scheduler` (`php artisan schedule:work`) containers start once secrets, the database, and the app are ready. Application containers share persistent volumes for `python/yt-dlp_jsons`, `storage/app`, `storage/framework`, and `storage/logs`.

The test services use the same flow with separate `secrets_test` and `dbdata_test` volumes behind the Compose `test` profile. For generation, overrides, and upgrades, see [Docker Secrets](CONFIGURATION.md#docker-secrets).

### Routes and Controllers

Web routes are defined in `routes/web.php`:
- `GET /` -> `YoutubeChannelController@index`
- `GET /feeds/{youtubeChannel:youtube_id}.xml` -> `YoutubeChannelController@feed`
- `GET /options` -> `OptionsController@index`

Main controllers:
- `app/Http/Controllers/YoutubeChannelController.php`
- `app/Http/Controllers/OptionsController.php`

Scheduled work is registered in `routes/console.php`.

### Livewire Components

Core application components:
- `YoutubeRssChannels`
- `YoutubeRssChannelsTable`
- `ChannelPaginationSettings`

### Support Classes

Important application boundaries include:

Synchronization actions (`app/Actions/Youtube`):
- `DispatchSyncYoutubeChannelJobAction`
- `RunYoutubeChannelSyncAction`
- `DispatchYoutubeVideoChunkBatchAction`
- `FinalizeYoutubeVideoChunkBatchAction`
- `FinalizeYoutubeChannelSyncWithoutBatchAction`
- `HandleYoutubeChannelSyncFailureAction`

Queued jobs (`app/Jobs`):
- `SyncYoutubeChannelJob` (`ShouldBeUnique`)
- `FetchYoutubeChannelInfoAndVideoListJob`
- `DispatchYoutubeVideoSyncPhaseJob`
- `FetchYoutubeVideoChunkJob`
- `BuildYoutubeFeedJob`
- `DeleteYoutubeChannelJob`
- `UpdateYtDlpJob`

Queue middleware (`app/Jobs/Middleware`):
- `PreventOverlappingYoutubeChannel`
- `PreventOverlappingYoutubeFeedBuild`
- `RateLimitYoutubeSync`
- `RateLimitYoutubeVideoChunk`
- `SkipIfYoutubeBatchCancelled`

`AppServiceProvider` defines the `youtube-sync` and `youtube-video-chunk` rate limiters. Setting either limit to `0` or lower disables it with `Limit::none()`.

Channel, batch, localization, and process support (`app/Support`, `app/Support/Youtube`, and `app/Support/Localization`):
- `YoutubeChannelReference`
- `ChannelFetchRunner`
- `VideoChunkPlanner`
- `YoutubeBatchManager`
- `YtDlpAutoUpdateManager`
- `PythonBinaryResolver`
- `YoutubeFeedXmlBuilder`
- `ErrorMessage`

Python scripts (`python/yt-dlp`):
- `channel_fetch.py`
- `video_fetch_chunk.py`
- `lib/common.py`
- `lib/channel_list.py`
- `lib/video_detail.py`
- `lib/weekly_logging.py`

`YoutubeChannelStatus` defines status values, busy states, and copy-link eligibility. `YoutubeException` carries semantic `errors.*` codes for expected YouTube workflow failures so queue failure handlers can distinguish them from unexpected system exceptions. `YoutubeChannel` owns persisted state-transition helpers so synchronization and deletion code update status and progress fields consistently.

## Data Model

### Channels

`youtube_channels` stores channel identity and synchronization state:
- `youtube_id` (unique) - route, display, feed, and artifact identity; normally promoted to `@handle` when resolved
- `youtube_channel_id` (unique, nullable) - stable YouTube `UC...` ID
- `channel_name`
- `status` (cast through `YoutubeChannelStatus`)
- `last_sync_at`
- `last_video_id`
- `last_error` - semantic error code resolved through `lang/{locale}/errors.php` via `ErrorMessage::display()` (`YoutubeChannel::displayLastError()`), falling back verbatim for legacy or unknown text
- `active_video_batch_id`
- `video_fetch_progress_current`
- `video_fetch_progress_total`

Busy statuses are `queued`, `syncing`, `fetching video list`, `fetching videos`, `building feed`, and `deleting`. Non-busy failure states are `failed` and `feed failed`.

`last_sync_at` is set by `markIdle()`, representing the last successful return to `idle`.

`active_video_batch_id` links a channel to Laravel's `job_batches` table. `YoutubeBatchManager` clears stale pointers when a referenced batch is missing, finished, or cancelled where appropriate.

### Videos

`youtube_videos` stores normalized video metadata used to build channel feeds:
- `youtube_video_id` (unique)
- `youtube_channel_id` (foreign key to `youtube_channels.id`, cascade delete)
- `video_title`
- `published_date`
- `updated_date`
- `is_upcoming`
- `scheduled_start_at`
- `media_title`
- `media_content_url`
- `media_thumbnail_url`
- `media_description`
- timestamps

Indexes:
- `(youtube_channel_id, published_date)`
- `is_upcoming`
- `scheduled_start_at`

### Queue, Batch, Cache, and Session State

The application uses Laravel's database-backed queue, cache, and session stores.

Relevant Laravel tables:
- `jobs`
- `failed_jobs`
- `job_batches`
- `cache`
- `cache_locks`
- `sessions`

These back queued synchronization jobs, unique-job locks, queue rate limits, video batches, maintenance and update interval gates, and `yt-dlp` failure counters.

## Storage and External Process Boundary

MySQL is the canonical store for saved channels, normalized videos, and Options.

Generated Atom feeds are published on Laravel's `public` disk and derived from database state:

```text
storage/app/public/feeds/{youtube_id}.xml
```

Per-channel Python synchronization artifacts are stored under:

```text
python/yt-dlp_jsons/{youtube_id}/
  channel.json
  videos.jsonl
  video_id_chunks/*.jsonl
  video_chunks/*.jsonl
```

- `channel.json` holds normalized channel metadata used for name and identity reconciliation
- `videos.jsonl` holds flat video list entries consumed by `VideoChunkPlanner`
- `video_id_chunks/*.jsonl` holds planner input chunks with fallback list metadata
- `video_chunks/*.jsonl` holds compact detail and fallback output consumed by `FetchYoutubeVideoChunkJob`

`VideoChunkPlanner` clears `video_id_chunks/` and `video_chunks/` before writing a new plan. `video_fetch_chunk.py` writes temporary per-video JSON payloads under `tmp/` and cleans them up after combining the chunk output.

`channel_list.py` fetches the channel root for identity metadata, then merges and deduplicates entries across:
- `/videos`
- `/streams`
- `/shorts`
- the `UUMO...` members-only playlist when a `UC...` channel ID is available

Normal Python subprocesses use `PythonBinaryResolver::resolve()` (project virtual environment first, falling back to system `python`). `UpdateYtDlpJob` uses `resolveVenvOrFail()` so `pip` always targets the project virtual environment.

When `youtube_id` is promoted from a `UC...` ID to an `@handle`, previously written files under the old `UC...` identifier are not automatically renamed.

## UI

The main application views are:
- `resources/views/Index.blade.php`
- `resources/views/Options.blade.php`

The Channels page uses Livewire for server-owned interaction and small browser scripts for client-only behavior:
- `public/js/app-ui.js` - theme persistence in `localStorage` and mobile sidebar navigation
- `public/js/rss-copy-to-clipboard.js` - Clipboard API and fallback copy listener for Livewire copy events
- `public/js/localize-datetime.js` - converts UTC timestamps prepared by Livewire into local browser time (including after DOM updates)

Stylesheets are split into `public/css/shared.css`, `public/css/index.css`, and `public/css/options.css`. Public CSS and JS assets use `filemtime()` query strings for cache busting.

## Logging

Laravel and the Python YouTube scripts use matching weekly UTC log rotation.

- Laravel handler: `app/Logging/WeeklyRotatingFileHandler.php`
- Python handler: `python/yt-dlp/lib/weekly_logging.py`

Laravel passes `LOG_RETENTION_DAYS` to Python subprocesses so both handlers enforce the same retention period. Configuration of log files and retention belongs in [Logs](CONFIGURATION.md#logs).

## Maintenance Commands

Project-specific Artisan commands are implemented under `app/Console/Commands`:

- `youtube:maintenance`
- `youtube:yt-dlp:update`

How and when to run them is documented in [Recovery and Maintenance](CONFIGURATION.md#recovery-and-maintenance).
