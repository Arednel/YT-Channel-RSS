<h2 align="center">YT-Channel RSS</h2>

YT-Channel RSS is a self-hosted Laravel application that creates per-channel RSS feeds from YouTube using [yt-dlp](https://github.com/yt-dlp/yt-dlp).

Recommended use case: creating RSS feeds for [FreshRSS](https://github.com/FreshRSS/FreshRSS) with the [Youlag](https://github.com/civilblur/youlag) extension.

## Features

- Add YouTube channels using `@handle` or `/channel/UC...` URLs and create a separate RSS feed for each saved channel.
- Keep channel and video metadata updated using yt-dlp, including upcoming/live videos and automatic retry handling.
- Search, sort, and paginate saved channels, view synchronization status, and copy RSS feed links.

## Quick Start (requires [Git](https://git-scm.com) and [Docker Compose 2.34.0+](https://docs.docker.com/compose))

### 1) Run these commands

```bash
git clone https://github.com/Arednel/YT-Channel-RSS.git

cd YT-Channel-RSS

docker compose --env-file docker/.env.docker up --build -d
```

### 2) After startup

- YT-Channel RSS is available at: `http://localhost:8080`
- Optional phpMyAdmin: `http://localhost:8888` after enabling it in `compose.yaml` (disabled by default).

## Manual Installation Process

### Requirements

- PHP 8.3
- A web server configured to run PHP, for example Apache or Nginx
- Composer
- MySQL 8
- [Python 3.14.6](https://www.python.org/downloads/release/python-3146) (tested with this version) and [pip](https://pypi.org/project/pip)

Manual installation is tested with WAMP on Windows. Follow the [manual installation guide](docs/CONFIGURATION.md#local--manual-setup) for requirements and setup instructions.

## Running Tests

Create `.env.testing` from `.env.testing.example`, set test DB credentials, then run:

```bash
php artisan test
```

To run the test suite inside Docker with a dedicated test database:

```bash
docker compose --env-file docker/.env.docker --profile test run --rm --build tests
```

See [Testing](docs/TESTING.md) for Python tests, network tests, focused test commands, and test setup details.

## Documentation

- [Configuration](docs/CONFIGURATION.md)
- [Architecture](docs/ARCHITECTURE.md)
- [Testing](docs/TESTING.md)

## Contributing

Contributions are very welcome.
To learn more, see the [Contributor Guide](CONTRIBUTING.md).

## License

Distributed under the terms of the [MIT License](LICENSE), _YT-Channel RSS_ is free and open-source software.

## Issues

If you encounter any problems, please [file an issue](https://github.com/Arednel/YT-Channel-RSS/issues) along with a detailed description.

## Acknowledgements

- [yt-dlp](https://github.com/yt-dlp/yt-dlp) — used to retrieve YouTube channel and video metadata.
