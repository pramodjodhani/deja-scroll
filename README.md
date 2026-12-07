# Déjà Scroll

A personal "social media" feed for breaking the infinite-scroll habit. Instead of strangers' posts, it resurfaces things **you** already decided were worth keeping:

| Source | How it gets in | Status |
| --- | --- | --- |
| Notion journal | Notion API, synced twice a day | ✅ |
| X bookmarks | X API (OAuth 2.0), synced daily | ✅ |
| Kindle highlights | Browser extension reads your Kindle notebook page | ✅ |
| Instagram saves | Import from Instagram's "Download your information" export | ⏳ next |

The feed isn't newest-first. Every item gets a weight — things you haven't seen in a long time weigh more, things you saw today almost nothing, starred items a bit more, and journal entries from **this day in earlier years** a lot more — and the feed draws a weighted random sample. After 30 cards (configurable) it tells you to stop.

## Stack

- **Laravel** (12 on PHP 8.2, 13 on PHP 8.3+) with **SQLite** — one file, no database server.
- **React + Vite** for the UI. The built files in `public/build` are committed, so the server needs no Node.js.
- **`extension/`** — a Manifest V3 browser extension (Chrome, Firefox, Safari) for Kindle sync and the X redirect. See [extension/README.md](extension/README.md).

## Run it locally

```sh
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan deja:user you@example.com     # creates your login
php artisan serve
```

Working on the UI: `npm install`, then `npm run dev` alongside `php artisan serve`. **Run `npm run build` and commit `public/build` before deploying.**

Tests: `php artisan test` (also run by GitHub Actions on every PR, on PHP 8.2 and 8.3).

## Connect the sources

All settings live in `.env`; the **Sources** screen in the app shows what's connected and has "Sync now" buttons.

### Notion journal

1. Create an internal integration at <https://www.notion.so/my-integrations> and copy its token.
2. Open your journal database in Notion → `•••` → **Connections** → add the integration.
3. Copy the database ID from its URL (the 32-character part before `?v=`).
4. Set `NOTION_TOKEN`, `NOTION_DATABASE_ID`, and optionally `NOTION_DATE_PROPERTY` (the name of your date column; otherwise the page's created time is used).
5. `php artisan deja:sync notion`

Each page becomes one card: title, date, and its text (paragraphs, headings, lists, to-dos, quotes; images are skipped).

### X bookmarks

1. At <https://developer.x.com>, create an app **on your own account** (that's what gets you the cheaper "owned read" rate, about $0.001 per bookmark) and buy a small amount of credit. Set a spending limit.
2. In the app's settings enable **OAuth 2.0**, type **Web App**, callback URL `https://YOUR-DOMAIN/connect/x/callback`.
3. Set `X_CLIENT_ID` and `X_CLIENT_SECRET`.
4. In Déjà Scroll → Sources → **Connect X**, then **Sync now**.

The first sync pulls all bookmarks the API returns; later syncs stop at the first page that has a bookmark already stored, so a daily sync costs cents a month.

**Free alternative (no API credits):** open <https://x.com/i/bookmarks>, paste [tools/x-bookmarks-export.js](tools/x-bookmarks-export.js) into the browser console, and let it scroll to the end. It downloads `x-bookmarks.txt`. Then run:

```sh
php artisan deja:import-x-urls ~/Downloads/x-bookmarks.txt
```

Each tweet is fetched from X's free oEmbed endpoint (text, author, date, and the embed HTML in `meta.oembed_html`). There are no images, and tweets that were deleted or are from private accounts are skipped. Run it again after a new export: tweets already stored are skipped. Tweets imported this way and tweets from the API sync share the same IDs, so they never duplicate.

### Kindle highlights

1. `php artisan deja:token` and put the value in `DEJA_INGEST_TOKEN`.
2. Install the extension from `extension/` and enter your server URL and the same token in its options.

## Deploying on Bluehost (shared hosting)

Rough plan, to be confirmed when we deploy:

1. PHP 8.2+ for the domain (cPanel → MultiPHP Manager). 8.3 is better: Laravel 12 gets security fixes only until early 2027.
2. Upload the repo (git over SSH, or zip) **outside** `public_html`, run `composer install --no-dev --optimize-autoloader`.
3. Point the domain/subdomain's **document root at the repo's `public/` folder**, so `.env` and `database/database.sqlite` aren't reachable from the web.
4. `.env`: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://…`, then `php artisan key:generate`, `php artisan migrate --force`, `php artisan deja:user …`, `php artisan config:cache`.
5. One cron job (cPanel → Cron Jobs), every minute:
   `cd /home/USER/deja-scroll && php artisan schedule:run >> /dev/null 2>&1`

## On your phone

Open the site in Safari → Share → **Add to Home Screen**. It opens full-screen like an app.

To get redirected here when you open the X app: Shortcuts → Automation → **App** → X → "Is Opened" → Run Immediately → action **Open URLs** with your Déjà Scroll URL.
