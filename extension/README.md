# Déjà Scroll browser extension

Two jobs:

1. **Kindle sync.** Amazon has no API for highlights. The extension opens your Kindle notebook page (`read.amazon.in/notebook` or another region), reads every book's highlights and notes using your logged-in session, and sends them to your Déjà Scroll server. It can do this automatically every few days in a background tab.
2. **X redirect.** When you open x.com on this computer, a small bar counts down a few seconds, then takes you to your feed. "Stay 5 min" snoozes it.

Each Kindle highlight links to `kindle://book?action=open&asin=…&location=…`, so tapping ↗ on the card in your phone's feed opens that book at that spot in the Kindle app.

## Install

### Chrome / Edge / Brave

1. Go to `chrome://extensions`, turn on **Developer mode**.
2. **Load unpacked** → choose this `extension/` folder.
3. Open the extension's **Options**: server URL, the `DEJA_INGEST_TOKEN` from your server's `.env`, your Kindle region. Save, and allow access to your server when asked.
4. Click the toolbar icon → **Sync Kindle highlights now**. Sign in to Amazon if it asks, then run it again.

### Safari (Mac)

Safari needs the extension wrapped in a tiny app, which Xcode does for you:

```sh
xcrun safari-web-extension-converter extension/ --app-name "Deja Scroll" --macos-only
```

Open the generated Xcode project, press Run, then enable it in Safari → Settings → Extensions (you may need Develop → Allow Unsigned Extensions).

### Firefox

`about:debugging` → This Firefox → **Load Temporary Add-on** → pick `manifest.json`. (Firefox may ask for `background.scripts` instead of `service_worker`; we'll adjust if you use Firefox.)

## Good to know

- The sync reads Amazon's own notebook HTML. If Amazon changes it, the selectors at the top of `kindle.js` are the place to fix.
- Highlights from personal documents you emailed to your Kindle aren't in the notebook, so they can't be synced.
- If an automatic sync finds you signed out, it leaves the Amazon sign-in tab open; sign in and press **Sync now**.
- The extension only talks to Amazon's `read.amazon.*` pages, X (for the redirect), and the server URL you allow.
