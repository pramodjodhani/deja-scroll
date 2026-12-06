# Déjà Scroll: notes for Claude

Personal single-user feed that resurfaces Notion journal entries, X bookmarks, Kindle highlights and (next) Instagram saves. See README.md for setup.

## Layout

- `app/Services/FeedPicker.php`: weighted random selection of cards (weights by days since last shown, starred, "on this day").
- `app/Services/Sources/`: one class per synced source (`NotionJournal`, `XBookmarks`). Each `sync()` upserts via `Item::upsertFromSource()` and returns `['fetched' => n, 'created' => n]`.
- `app/Http/Controllers/IngestController.php`: `POST /api/ingest` for pushed sources (Kindle via the extension), Bearer `DEJA_INGEST_TOKEN`.
- `routes/web.php`: JSON for the React app lives under `/app-api` (session + CSRF via the XSRF-TOKEN cookie). Every other GET path serves the React shell.
- `resources/js/`: React app (no router library, a tiny pushState router in `App.jsx`).
- `extension/`: MV3 extension, plain JS, no build step. `shared.js` is loaded by `importScripts` and `<script>` (no ES modules, for Safari).

## Rules

- Must run on PHP 8.2 / Laravel 12 **and** PHP 8.3 / Laravel 13: don't use Laravel 13-only APIs (e.g. model attribute classes like `#[Fillable]`).
- Database is SQLite in production (shared hosting). Keep queries portable.
- After any change in `resources/`, run `npm run build` and commit `public/build`; CI fails if it's stale.
- Syncs that hit paid APIs (X) must stay incremental: stop at already-stored items unless `--full`.
