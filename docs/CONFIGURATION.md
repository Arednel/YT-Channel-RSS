# Configuration

This document explains how to run and configure YT-Channel RSS.

For runtime architecture and data flow, see [ARCHITECTURE.md](ARCHITECTURE.md).  
For test setup, commands, and coverage, see [TESTING.md](TESTING.md).

## Run the Application

### Docker

Docker is the recommended self-hosted setup.

Requires [Docker Engine 26.0+](https://docs.docker.com/engine) and [Docker Compose 2.34.0+](https://docs.docker.com/compose).

#### Published Docker Installation

Run the latest published release with:

```bash
docker compose -f oci://ghcr.io/arednel/yt-channel-rss:latest up -d -y
```

This fetches the published Compose application and pre-built application/web images from GHCR.

This starts:
- Laravel/PHP-FPM
- Laravel queue worker
- Laravel scheduler worker
- Nginx
- MySQL 8

The app container runs migrations during startup.

**After startup**

- YT-Channel RSS is available at `http://localhost:8080`.

Re-running the same command updates a `latest` installation to the current published Compose application and referenced images.

#### Local Docker Build

To build the Docker images from the checked-out source, run from the project root:

```bash
docker compose --env-file docker/.env.docker -f compose.dev.yaml up --build -d
```

**After startup**

- YT-Channel RSS is available at `http://localhost:8080`.
- Optional phpMyAdmin is disabled/commented out by default. If enabled in `compose.dev.yaml`, it is available at `http://localhost:8888`.

`compose.dev.yaml` is used for local Docker builds from the checked-out source. It builds the application and web server images from `docker/app.dockerfile` and `docker/web.dockerfile`, and reads local Docker settings from `docker/.env.docker`.

Local builds use the `yt-channel-rss-dev` Compose project name by default, keeping their containers, volumes, and other Docker resources separate from the published `yt-channel-rss` installation.

The test database/services are behind the Compose `test` profile and do not start with the normal application command.

#### Docker Secrets

For a published Docker installation, `APP_KEY` and `DB_PASSWORD` are generated automatically on first startup. Docker saves them in the `secrets` volume and reuses them on later starts.

For a local Docker build, leave `APP_KEY` and `DB_PASSWORD` empty in `docker/.env.docker` to use the same automatic generation. Non-empty values in the environment file override and replace the saved values.

Changing `DB_PASSWORD` after first startup does not change an existing MySQL account's password.

### Run Artisan Commands in Docker

For a running published Docker installation, use its project name. The default is `yt-channel-rss`; use `docker compose ls` to check yours.

```bash
docker compose -p yt-channel-rss exec app php artisan <command>
```

For a local Docker build:

```bash
docker compose --env-file docker/.env.docker -f compose.dev.yaml exec app php artisan <command>
```

Examples (using local Docker build):

```bash
docker compose --env-file docker/.env.docker -f compose.dev.yaml exec app php artisan youtube:maintenance
docker compose --env-file docker/.env.docker -f compose.dev.yaml exec app php artisan youtube:yt-dlp:update --queued
```

### Local / Manual Setup

Requirements:
- PHP 8.3
- A web server configured to run PHP, for example Apache or Nginx
- Composer
- MySQL 8
- Python 3.14.6 (currently tested version) and pip

Manual installation is tested with WAMP on Windows. Docker serves the application through Nginx with PHP-FPM.

From the project root:

1. Copy `.env.example` to `.env`.

2. Configure the database and other environment values.

    - In `.env`, configure your MySQL database:
        ```dotenv
        DB_CONNECTION=mysql
        DB_HOST=
        DB_PORT=
        DB_DATABASE=
        DB_USERNAME=
        DB_PASSWORD=
        ```
    - See [Environment Files](#environment-files) for other settings.

3. Configure the web server:

    - Set the site's document root to the project's `public/` directory and `APP_URL` in `.env` to the site's address.
    - **Apache / WAMP:** enable `mod_rewrite` and set `AllowOverride All` for the site's directory so the bundled [`public/.htaccess`](../public/.htaccess) handles application routes.
    - **Nginx:** configure PHP-FPM and route application requests through `public/index.php`. See [`docker/vhost.conf`](../docker/vhost.conf) for the Nginx and PHP-FPM configuration.
    - Give the PHP process write access to `storage/` and `bootstrap/cache`.
    - Ensure the account running the Laravel queue worker can write to `python/yt-dlp_jsons/`.
    - If automatic `yt-dlp` updates are enabled, ensure the queue worker account can modify `python/venv/`.

4. Install PHP dependencies:

```bash
composer install
```

5. Generate the application key:

```bash
php artisan key:generate
```

6. Run migrations:

```bash
php artisan migrate
```

7. Create the YouTube Python virtual environment:

```bash
python -m venv python/venv
```

8. Activate the virtual environment:

Windows:

```bat
python\venv\Scripts\activate
```

Linux/macOS:

```bash
source python/venv/bin/activate
```

9. Install Python dependencies:

```bash
pip install -r python/requirements.txt
```

10. Keep a Laravel queue worker running for channel synchronization, video fetching, feed builds, channel deletion, and queued `yt-dlp` updates:

```bash
php artisan queue:work
```

11. Keep the Laravel scheduler running for automatic channel maintenance and `yt-dlp` updates:

```bash
php artisan schedule:work
```

**After startup**

- YT-Channel RSS is available at the site address configured in step 3.

## Recovery and Maintenance

### Channel Maintenance

Synchronize eligible channels:

```bash
php artisan youtube:maintenance
```

Docker (published):

```bash
docker compose -p yt-channel-rss exec app php artisan youtube:maintenance
```

Docker (local build):

```bash
docker compose --env-file docker/.env.docker -f compose.dev.yaml exec app php artisan youtube:maintenance
```

Synchronize one channel by local `youtube_channels.id`:

```bash
php artisan youtube:maintenance --channel-id=123
```

Docker (published):

```bash
docker compose -p yt-channel-rss exec app php artisan youtube:maintenance --channel-id=123
```

Docker (local build):

```bash
docker compose --env-file docker/.env.docker -f compose.dev.yaml exec app php artisan youtube:maintenance --channel-id=123
```

Busy channels, active video batches, and channels with an existing sync unique lock are skipped.

The scheduler invokes scheduled maintenance every 30 minutes. `YOUTUBE_MAINTENANCE_INTERVAL_MINUTES` adds an eligibility gate for scheduled runs: larger values make maintenance less frequent, while values below 30 do not make the scheduler run more often.

### yt-dlp Update

Run an update using the configured automatic-update and interval settings:

```bash
php artisan youtube:yt-dlp:update
```

Docker (published):

```bash
docker compose -p yt-channel-rss exec queue php artisan youtube:yt-dlp:update
```

Docker (local build):

```bash
docker compose --env-file docker/.env.docker -f compose.dev.yaml exec queue php artisan youtube:yt-dlp:update
```

Force an update regardless of the automatic-update and interval settings:

```bash
php artisan youtube:yt-dlp:update --force
```

Docker (published):

```bash
docker compose -p yt-channel-rss exec queue php artisan youtube:yt-dlp:update --force
```

Docker (local build):

```bash
docker compose --env-file docker/.env.docker -f compose.dev.yaml exec queue php artisan youtube:yt-dlp:update --force
```

Queue the update instead of running it synchronously:

```bash
php artisan youtube:yt-dlp:update --queued
```

Docker (published):

```bash
docker compose -p yt-channel-rss exec app php artisan youtube:yt-dlp:update --queued
```

Docker (local build):

```bash
docker compose --env-file docker/.env.docker -f compose.dev.yaml exec app php artisan youtube:yt-dlp:update --queued
```

Use `--force --queued` together to queue an update that bypasses the automatic-update and minimum-interval gates.

In Docker, run synchronous updates in the `queue` container (or pass `--queued`) so the container executing YouTube fetches is updated.

## Environment Files

Runtime files:

| File | Purpose |
| --- | --- |
| `.env` | Local/manual application runtime |
| `.env.example` | Local/manual environment template |
| `.env.testing` | Local test runtime |
| `.env.testing.example` | Local test environment template |
| `docker/.env.docker` | Local Docker source-build runtime and optional secret overrides |
| `docker/.env.testing.docker` | Local Docker test runtime and optional test secret overrides |

Testing-specific configuration is documented in [TESTING.md](TESTING.md).

### Application Environment

Important values include:

```dotenv
APP_NAME=
APP_ENV=
APP_KEY=
APP_DEBUG=
APP_URL=
```

Generate `APP_KEY` for a local/manual setup with:

```bash
php artisan key:generate
```

### Database

Relevant variables:

```dotenv
DB_CONNECTION=mysql
DB_HOST=
DB_PORT=3306
DB_DATABASE=
DB_USERNAME=
DB_PASSWORD=
```

Docker uses `database` as the application database host.

### Queue and Scheduler

Channel synchronization, video-detail fetching, feed builds, channel deletion, and queued `yt-dlp` updates use Laravel's database queue. Video-detail chunk jobs are coordinated through Laravel job batches.

Normal setting:

```dotenv
QUEUE_CONNECTION=database
```

For a local/manual installation, keep the queue worker running while background work is in use:

```bash
php artisan queue:work
```

The scheduler dispatches periodic channel maintenance and the weekly `yt-dlp` update. Keep it running for automatic maintenance:

```bash
php artisan schedule:work
```

`YOUTUBE_PYTHON_PROCESS_TIMEOUT_SECONDS` and `YOUTUBE_YT_DLP_UPDATE_TIMEOUT_SECONDS` configure Laravel Process timeouts for Python and `yt-dlp` subprocesses; they do not change the Laravel queue worker's own job timeout.

### Storage, Cache, and Session

The supplied environment templates use:

```dotenv
FILESYSTEM_DISK=local
CACHE_STORE=database
SESSION_DRIVER=database
SESSION_LIFETIME=120
```

Generated channel feeds explicitly use Laravel's named `public` disk from `config/filesystems.php` and are stored under `storage/app/public/feeds/{youtube_id}.xml`. Changing `FILESYSTEM_DISK` alone does not move generated feed files to another storage backend.

The application serves generated feeds through `/feeds/{youtube_id}.xml`.

The cache store is used for application coordination such as the scheduled-maintenance interval gate, `yt-dlp` failure and update state, and Laravel rate limiting. If `CACHE_STORE` is changed, use a shared store visible to the web, queue, and scheduler processes.

### YouTube Settings

YouTube-specific settings are mapped in `config/youtube.php`.

Values from `.env.example`:

| Variable | Default | Purpose |
| --- | ---: | --- |
| `YOUTUBE_VIDEO_CHUNK_SIZE` | `50` | Video IDs per detail-fetch chunk; minimum effective value is `1` |
| `YOUTUBE_VIDEO_FETCH_THREADS` | `8` | Python detail-fetch worker threads; minimum effective value is `1` |
| `YOUTUBE_VIDEO_RATE_LIMIT_COOLDOWN` | `300` | Rate-limit redispatch delay in seconds; minimum effective value is `1` |
| `YOUTUBE_VIDEO_RATE_LIMIT_MAX_RETRIES` | `5` | Maximum rate-limit redispatch retries; minimum effective value is `0` |
| `YOUTUBE_VIDEO_RETRY_DELAY` | `60` | Retry delay passed to the Python detail-fetch process, in seconds |
| `YOUTUBE_PYTHON_PROCESS_TIMEOUT_SECONDS` | `600` | Laravel Process timeout for Python subprocesses; minimum effective value is `60` seconds |
| `YOUTUBE_SYNC_JOBS_PER_MINUTE` | `0` | Per-channel sync job rate limit; `0` or lower is unlimited |
| `YOUTUBE_VIDEO_CHUNK_JOBS_PER_MINUTE` | `0` | Per-channel video-chunk job rate limit; `0` or lower is unlimited |
| `YOUTUBE_MAINTENANCE_INTERVAL_MINUTES` | `30` | Additional scheduled-maintenance interval gate; minimum effective value is `1` minute |

Docker override:

```dotenv
YOUTUBE_VIDEO_FETCH_THREADS=16
```

### yt-dlp Auto-Update

Values from `.env.example`:

| Variable | Default | Purpose |
| --- | ---: | --- |
| `YOUTUBE_YT_DLP_AUTO_UPDATE_ENABLED` | `true` | Enables scheduled and failure-triggered updates |
| `YOUTUBE_YT_DLP_WEEKLY_UPDATE_DAY` | `1` | Weekly update day, clamped to `0`–`6` (`0` = Sunday, `6` = Saturday) |
| `YOUTUBE_YT_DLP_WEEKLY_UPDATE_TIME` | `05:00` | Weekly update time in UTC (`HH:MM`) |
| `YOUTUBE_YT_DLP_UPDATE_TIMEOUT_SECONDS` | `1200` | Laravel Process timeout for the `pip` update subprocess; minimum effective value is `60` seconds |
| `YOUTUBE_YT_DLP_UPDATE_MIN_INTERVAL_HOURS` | `6` | Minimum interval between successful updates; `0` disables the interval gate |
| `YOUTUBE_YT_DLP_FAILURE_THRESHOLD` | `3` | Consecutive qualifying-failure threshold; minimum effective value is `0` |
| `YOUTUBE_YT_DLP_FAILURE_COOLDOWN_MINUTES` | `240` | Failure-triggered update dispatch cooldown; minimum effective value is `1` minute |

If `YOUTUBE_YT_DLP_UPDATE_MIN_INTERVAL_HOURS` or `YOUTUBE_YT_DLP_WEEKLY_UPDATE_TIME` is omitted from the environment, `config/youtube.php` falls back to `24` and `03:00`.

The weekly schedule runs only while automatic updates are enabled. Failure-triggered updates dispatch once consecutive qualifying failures exceed `YOUTUBE_YT_DLP_FAILURE_THRESHOLD` (with the default `3`, the fourth failure triggers an update); see [Scheduled Maintenance and yt-dlp Updates](ARCHITECTURE.md#scheduled-maintenance-and-yt-dlp-updates) for failure-tracking behavior.

Docker override:

```dotenv
YOUTUBE_YT_DLP_UPDATE_MIN_INTERVAL_HOURS=0
```

### Logs

Laravel and the YouTube synchronization processes write weekly logs under `storage/logs`:

```text
laravel-YYYY-MM-DD.log
youtube-YYYY-MM-DD.log
python-YYYY-MM-DD.log
yt-dlp-update-YYYY-MM-DD.log
```

Log ownership:
- `laravel-*` - general Laravel application logging
- `youtube-*` - channel synchronization and YouTube application operations
- `python-*` - Python channel and video metadata processing
- `yt-dlp-update-*` - `yt-dlp` update jobs

The filename date is the UTC Monday starting that log week.

Retention is configured with:

```dotenv
LOG_RETENTION_DAYS=90
```

Rules:
- default: `90`
- value must be a positive integer
- missing/invalid/zero/negative values fall back to `90`
- cleanup happens lazily during log writes
- current week is not deleted
- retention is based on completed whole log weeks, so a 90-day setting effectively retains an archive for 90–96 days

## Options

Application UI settings are stored in the `options` table and configured from `/options`.

### Pagination

Controls how many channels are shown per page on the Channels page.

Default: `100`

Choices:
- `10`
- `25`
- `50`
- `100`
- `250`
- `500`
- `1000`
- `unlimited`

A custom positive integer is also accepted.

`unlimited` renders every matching channel without pagination.
