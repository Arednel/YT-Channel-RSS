# Testing

This document describes test environment setup, test commands, automated coverage, and manual verification procedures.

For runtime architecture and data flow, see [ARCHITECTURE.md](ARCHITECTURE.md).  
For installation, environment variables, Options settings, recovery commands, and other configuration, see [CONFIGURATION.md](CONFIGURATION.md).

## Test Environment Setup

### Local

1. Copy `.env.testing.example` to `.env.testing`.

2. Configure the dedicated test database:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=
DB_USERNAME=
DB_PASSWORD=
```

`phpunit.xml` overrides several effective test settings, including:

```text
APP_ENV=testing
APP_KEY=<test key>
CACHE_STORE=array
MAIL_MAILER=array
QUEUE_CONNECTION=database
SESSION_DRIVER=array
BCRYPT_ROUNDS=4
YOUTUBE_VIDEO_CHUNK_SIZE=10
```

Feature tests use Laravel `RefreshDatabase`, so use a dedicated test database.

### Docker

Docker tests use the standalone local source-build configuration `compose.dev.yaml` and:

- `docker/.env.testing.docker`
- MySQL host `database_test`
- separate `dbdata_test` and `secrets_test` volumes
- automatically generated test `APP_KEY` and `DB_PASSWORD` values unless supplied in the test environment file
- the Compose `test` profile

The test database and secrets are separate from the application. Secret generation and reuse follow the [Docker Secrets](CONFIGURATION.md#docker-secrets) setup.

### Python

Create the project virtual environment if needed:

```bash
python -m venv python/venv
```

Activate it.

Windows:

```bat
python\venv\Scripts\activate
```

Linux/macOS:

```bash
source python/venv/bin/activate
```

Install the project runtime and test dependencies:

```bash
python -m pip install -r python/requirements.txt
python -m pip install -r python/requirements-dev.txt
```

`pytest.ini` points pytest at `python/tests`.

### Network Tests

Real YouTube integration tests use:

```text
YOUTUBE_TESTS_WITH_NETWORK
YOUTUBE_TEST_REAL_CHANNEL
YOUTUBE_TEST_REAL_FEED_URL
```

`phpunit.xml` enables the configured real-channel and real-feed integration coverage by default. Set:

```text
YOUTUBE_TESTS_WITH_NETWORK=false
```

to skip network-backed YouTube integration tests.

The Laravel and Python GitHub Actions workflows set `YOUTUBE_TESTS_WITH_NETWORK=false`, so routine push and pull-request CI runs deterministic tests without depending on live YouTube availability.

Deterministic external-process coverage continues to use Laravel process fakes where the real network boundary is not the subject of the test.

## Run Tests

### Laravel Unit + Feature

From the project root:

```bash
php artisan test
```

This command runs the Unit and Feature suites configured in `phpunit.xml`.

Docker initializer tests run on Linux and they are skipped on other operating systems.

### Weekly Logging and Python Process Focused Run

Focused command:

```bash
php artisan test tests/Unit/Logging tests/Unit/Youtube/ChannelFetchRunnerTest.php tests/Feature/Youtube/FetchYoutubeVideoChunkJobTest.php
```

### Python Tests

Run the project-owned Python pytest suite:

```bash
python -m pytest
```

Run only integration-marked Python tests:

```bash
python -m pytest -m integration
```

### Run One Laravel Test/Class/Method

Use PHPUnit/Laravel filtering:

```bash
php artisan test --filter=<TestClassOrMethod>
```

Examples:

```bash
php artisan test --filter=RunYoutubeChannelSyncActionTest
php artisan test --filter=YoutubeRssChannelsTableInputTest
php artisan test --filter=YoutubeRssChannelsTablePaginationTest
php artisan test --filter=ChannelPaginationSettingsTest
php artisan test --filter=YtDlpAutoUpdateManagerTest
```

### Docker Unit + Feature

```bash
docker compose --env-file docker/.env.docker -f compose.dev.yaml --profile test run --rm --build tests
```

The Docker `tests` service is one-off and does not start during normal application startup.

## Automated Test Inventory

### Feature Tests

`tests/Feature/ChannelPaginationSettingsTest.php`
- Covers the Channels pagination Options setting: default value, fixed choices, custom positive values, `unlimited`, persistence, and validation.

`tests/Feature/OptionsControllerTest.php`
- Covers `/options` rendering, the real pagination settings component, and route-generated navigation.

`tests/Feature/YoutubeRssChannelsPageTest.php`
- Covers the main Channels page and shared channel-search state.

`tests/Feature/Youtube/BuildYoutubeFeedJobTest.php`
- Covers generated Atom feed behavior, feed identity/namespaces/entries, feed-build failure state, and optional comparison with the configured real YouTube feed.

`tests/Feature/Youtube/DeleteYoutubeChannelJobTest.php`
- Covers queued channel deletion, active-batch cancellation, related video deletion, and delete failure handling.

`tests/Feature/Youtube/DispatchSyncYoutubeChannelJobActionTest.php`
- Covers synchronization unique-lock handling, queued-state timing, dispatch failure rollback, and lock release.

`tests/Feature/Youtube/DispatchYoutubeVideoChunkBatchActionTest.php`
- Covers video-batch creation and transaction rollback when batch dispatch fails.

`tests/Feature/Youtube/FetchYoutubeVideoChunkJobTest.php`
- Covers video-detail chunk processing, upcoming/live transitions, date fallback behavior, restricted rows, rate-limit retries, reduced retry concurrency, failure handling, and Python process environment propagation.

`tests/Feature/Youtube/FinalizeYoutubeVideoChunkBatchActionTest.php`
- Covers active-batch cleanup, successful feed-build dispatch, and failed-batch channel state.

`tests/Feature/Youtube/RunYoutubeChannelSyncActionTest.php`
- Covers the main synchronization action, including:
  - channel/list fetch output
  - queued video synchronization
  - video upserts
  - feed generation
  - stable channel identity
  - `UC...` to `@handle` promotion
  - handle/UC duplicate collapse
  - repeated synchronization/idempotency
  - optional real-channel integration coverage when network tests are enabled

`tests/Feature/Youtube/SyncYoutubeChannelJobTest.php`
- Covers centralized synchronization failure behavior for chain and job failure callbacks.

`tests/Feature/Youtube/SyncYoutubeChannelQueuedWorkflowTest.php`
- Covers the queued synchronization workflow, ordered chain execution, video batch execution, restart/retry recovery, and stale active-batch cleanup.

`tests/Feature/Youtube/YoutubeChannelFeedRouteTest.php`
- Covers generated feed routing, including handles containing dots and Atom content type.

`tests/Feature/Youtube/YoutubeChannelVideoFetchProgressTest.php`
- Covers video-fetch progress increments and clamping to the configured total.

`tests/Feature/Youtube/YoutubeMaintenanceCommandTest.php`
- Covers maintenance dispatch and skip behavior for busy/deleting channels, active batches, targeted channel IDs, and stale batch-state cleanup.

`tests/Feature/Youtube/YoutubeRssChannelsTableInputTest.php`
- Covers accepted YouTube channel URL forms, identifier normalization, and duplicate prevention across handle/UC-equivalent channels.

`tests/Feature/Youtube/YoutubeRssChannelsTablePaginationTest.php`
- Covers fixed/custom/unlimited page sizes, Livewire navigation, page resets after search/sort changes, and delete-modal channel choices independent from the current page.

### Unit Tests

#### Docker

`tests/Unit/Docker/DockerSecretsInitializerTest.php`
- Covers secret generation, reuse, overrides, and refusal to generate a new password for an existing database.

`tests/Unit/Docker/DockerRuntimeEnvironmentTest.php`
- Covers the generated Laravel environment, passwords with special characters, and missing environment files.

#### Localization

`tests/Unit/Localization/ErrorLocalizationTest.php`
- Covers `lang/en/errors.php` catalog resolution, `ErrorMessage::display()` verbatim fallback, and `YoutubeChannel::displayLastError()`.

#### Logging

`tests/Unit/Logging/LoggingConfigurationTest.php`
- Covers configured weekly Laravel log channels, shared retention, handler wiring, locked writes, and weekly file creation.

`tests/Unit/Logging/WeeklyRotatingFileHandlerTest.php`
- Covers UTC Monday filenames/boundaries, append/week switching, retention cleanup, invalid-retention fallback, concurrent removal, and non-blocking cleanup failures.

#### YouTube

`tests/Unit/Youtube/ChannelFetchRunnerTest.php`
- Covers Laravel Process configuration for `channel_fetch.py`, including log-retention environment propagation.

`tests/Unit/Youtube/SyncYoutubeChannelJobChainTest.php`
- Covers the ordered synchronization chain:
  1. `FetchYoutubeChannelInfoAndVideoListJob`
  2. `DispatchYoutubeVideoSyncPhaseJob`

`tests/Unit/Youtube/UpdateYtDlpJobTest.php`
- Covers `UpdateYtDlpJob` `pip` upgrade command flags (including `--no-cache-dir`) and recording the last successful update timestamp.

`tests/Unit/Youtube/YoutubeChannelReferenceTest.php`
- Covers channel reference parsing/normalization, supported URL forms, canonical YouTube URLs, and metadata handle fallbacks.

`tests/Unit/Youtube/YoutubeChannelStatusLabelTest.php`
- Covers channel status labels, including video-fetch progress text.

`tests/Unit/Youtube/YtDlpAutoUpdateManagerTest.php`
- Covers failure-threshold update dispatch and exclusion of rate-limit-like failures.

### Python

`python/tests/test_channel_fetch_integration.py`
- Optional real-channel integration coverage for `channel_fetch.py`, including expected output files and payload shape. The test is network-gated.

`python/tests/test_channel_list.py`
- Covers channel metadata normalization, tab URL construction, tab-entry merging, video-ID deduplication, and latest-video selection.

`python/tests/test_weekly_logging.py`
- Covers Python weekly logging parity with Laravel: UTC Monday week calculation, weekly filenames, append/week switching, retention cleanup, concurrent removal, invalid-retention fallback, and non-blocking cleanup failures.

## Test Implementation Boundaries

The suite intentionally uses framework fakes around external/destructive boundaries:

- Feature tests use `RefreshDatabase`
- storage-sensitive tests use `Storage::fake()`
- deterministic Python process tests use `Process::fake()` and `Process::preventStrayProcesses()`
- queue/bus fakes are used where dispatch behavior is the subject of the test
- the queued synchronization workflow executes database-backed queue state where that lifecycle is the subject of the test
- Livewire component tests use `Livewire::test()`

These are descriptions of the suite, not additional setup steps.

Real YouTube behavior that cannot be reproduced fully with fixtures is covered by explicitly network-gated integration tests.

The repository does not use a browser-layout automation harness. JavaScript execution, custom dialog behavior, clipboard access, browser polling, local-time conversion, local storage, and visual/responsive layout remain manual checks where the PHP/HTML contract is already covered by automated tests.

## Manual Browser Checks

These checks are manual because they depend on browser behavior, JavaScript execution, clipboard APIs, Livewire polling, local storage, or visual responsive behavior that the automated suite does not execute directly.

### Channel Management

- Open the Add channel dialog and confirm backdrop click, Escape, and the Close control behave correctly.
- Add representative supported `https://youtube.com/@handle` and `https://youtube.com/channel/UC...` URLs and confirm validation/result feedback is understandable in the browser.
- Open the Delete channel dialog and confirm selection, cancellation, backdrop click, Escape, and completion behavior.
- Confirm search, sorting, fixed/custom/unlimited pagination, and page resets remain understandable during normal interaction.

### Synchronization Status

- Start a synchronization and confirm Livewire polling updates the displayed status without a full-page reload.
- Confirm video-fetch progress updates while chunk work is active and the channel eventually returns to `idle`.
- Confirm the page remains usable while another channel is synchronizing.

### RSS Link Copying

- Use the RSS copy control in a browser with Clipboard API access and confirm the generated feed URL is copied.
- Where practical, exercise a browser/context without Clipboard API access and confirm the fallback copy path remains usable.

### Local Date and Time

- Confirm UTC timestamps render in the browser's local timezone.
- Trigger a Livewire update that changes a timestamp and confirm the localized value is refreshed after the DOM update.

### Theme and Mobile Navigation

- Toggle light/dark theme, reload the page, and confirm the saved theme is restored from browser local storage.
- At a mobile width, open the sidebar and confirm the navigation remains usable.
- Confirm clicking outside the open mobile sidebar closes it.
- Check representative narrow and desktop widths for Channels and Options layout/readability.
