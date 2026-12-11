# SoundCloud Telegram Bot

A Telegram bot written in PHP that searches SoundCloud and sends tracks and playlists to users.
It runs on plain shared hosting (cPanel).
Sample Bot : [@SoundCloudHub_Bot](https://t.me/SoundCloudHub_Bot)

[فارسی](README.fa.md)

## About this project

This is my first project. I started it in March 2025 while learning PHP and Telegram bots, so some design choices reflect that.

The most unusual one is the split between two bots that share the same token. The Bot API webhook answers users quickly, but uploading a large audio file through it blocks the request until Telegram has received the file. I added MadelineProto as a second process to take over the slow part: it receives the same updates, downloads and uploads the track in the background, and the webhook stays free to serve other users. In other words, it is a makeshift way of making the bot asynchronous.

I know this is not the cleanest design. MadelineProto could upload the files itself and replace the webhook entirely. I did not do that because on the shared hosting this bot runs on, MadelineProto used too much RAM when it handled the uploads. Keeping it as a small helper was the compromise that worked for me.

If you have a VPS or more memory, a single MadelineProto bot is probably the better architecture, and I would welcome pull requests in that direction.

## How it works

Two bot processes share one bot token and one database:

| Folder | Role |
|---|---|
| `webhook/` | Bot API webhook: menus, search, settings, cached audio |
| `madeline/` | [MadelineProto](https://docs.madelineproto.xyz) event handler: downloads and sends new tracks |
| `internal/` | Scripts only the bot may call (protected by `INTERNAL_KEY`): SoundCloud lookups, download, upload |
| `scripts/` | One-off command line tools |
| `lang/` | Translations (en, fa, ru) |
| `storage/` | Runtime files (token, temporary audio). Never served over HTTP |

## Requirements

- PHP 8.3+ (64-bit) with `gmp`, `fileinfo`, `curl`, `mbstring`, `pdo_mysql`, `gd`
- MySQL / MariaDB
- A Telegram bot token from [@BotFather](https://t.me/BotFather)
- SoundCloud API credentials (client id and secret). Registering an app requires a Old working account

## Installation

1. Upload the project **outside** the web root if you can. Otherwise keep the included `.htaccess` files.
2. Copy `.env.example` to `.env` and fill it in. Generate `INTERNAL_KEY` with
   `php -r "echo bin2hex(random_bytes(24));"`. `PUBLIC_URL` is the public address of this folder, with a trailing slash.
3. Create the tables: `php scripts/create-tables.php`
4. Optional : Register the bot commands: `php scripts/set-commands.php`
5. Set the webhook (replace the values):
   `https://api.telegram.org/bot<TOKEN>/setWebhook?url=https://example.com/soundcloud/webhook/index.php`
6. Create app for your telegram account to get API ID & API Hash using @RailBot or Official Telegram page
7. Start the downloader: open `madeline/index.php` once in a browser, or run `php madeline/index.php`.
   On first run it downloads MadelineProto automatically. Run only **one** instance.

If you change `.env`, restart the madeline process.

## Configuration

| Variable | Description |
|---|---|
| `BOT_TOKEN` | Telegram bot token |
| `ADMIN` | Telegram username or id that receives error reports |
| `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASS` | MySQL connection |
| `SOUNDCLOUD_CLIENT_ID`, `SOUNDCLOUD_CLIENT_SECRET` | SoundCloud API app |
| `INTERNAL_KEY` | Shared secret between the bot and `internal/` scripts |
| `PUBLIC_URL` | Public URL of this folder, trailing slash |
| `REQUIRED_CHANNELS` | Optional, comma separated channels users must join |

## Limits

- Tracks larger than 30 MB (about 31 minutes) are refused before anything is downloaded.
- Audio is downloaded as SoundCloud's 128 kbps MP3 HLS stream.

## Sample

Sample Bot : [@SoundCloudHub_Bot](https://t.me/SoundCloudHub_Bot)

## Legal

The [SoundCloud API Terms of Use](https://developers.soundcloud.com/docs/api/terms-of-use) restrict downloading and copying content.
This project is provided for educational purposes. You are responsible for how you use it and for respecting artists' rights.

## License

[AGPL-3.0-or-later](LICENSE)
