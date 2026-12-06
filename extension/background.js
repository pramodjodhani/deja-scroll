/* Background worker: talks to your Déjà Scroll server and schedules Kindle syncs. */
importScripts('shared.js');

const ALARM = 'deja-kindle-sync';

async function serverFetch(path, options = {}) {
    const { serverUrl, token } = await dejaSettings();
    if (!serverUrl || !token) throw new Error('Set the server URL and token in the extension options first.');

    const response = await fetch(`${serverUrl.replace(/\/+$/, '')}/api${path}`, {
        ...options,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            Authorization: `Bearer ${token}`,
        },
    });

    const data = await response.json().catch(() => ({}));
    if (!response.ok) throw new Error(data.message || `Server answered ${response.status}`);
    return data;
}

async function scheduleAlarm() {
    const { autoSyncDays } = await dejaSettings();
    await chrome.alarms.clear(ALARM);
    if (autoSyncDays > 0) {
        chrome.alarms.create(ALARM, { delayInMinutes: 1, periodInMinutes: 60 * 6 });
    }
}

// The alarm fires every 6 hours; it only syncs when the last sync is older than autoSyncDays.
async function maybeAutoSync() {
    const { autoSyncDays, amazonDomain, serverUrl, token } = await dejaSettings();
    if (!autoSyncDays || !serverUrl || !token) return;

    const { lastKindleSync } = await chrome.storage.local.get('lastKindleSync');
    const last = lastKindleSync?.at ? new Date(lastKindleSync.at).getTime() : 0;
    if (Date.now() - last < autoSyncDays * 86400000) return;

    chrome.tabs.create({ url: dejaNotebookUrl(amazonDomain, true), active: false });
}

chrome.runtime.onInstalled.addListener(scheduleAlarm);
chrome.runtime.onStartup.addListener(scheduleAlarm);
chrome.storage.onChanged.addListener((changes) => {
    if (changes.autoSyncDays) scheduleAlarm();
});
chrome.alarms.onAlarm.addListener((alarm) => {
    if (alarm.name === ALARM) maybeAutoSync();
});

chrome.runtime.onMessage.addListener((message, sender, sendResponse) => {
    (async () => {
        switch (message.type) {
            case 'ping':
                return serverFetch('/ping');

            case 'ingest':
                return serverFetch('/ingest', {
                    method: 'POST',
                    body: JSON.stringify({ source: message.source, items: message.items }),
                });

            case 'kindle-sync-now': {
                const { amazonDomain } = await dejaSettings();
                await chrome.tabs.create({ url: dejaNotebookUrl(amazonDomain), active: true });
                return { ok: true };
            }

            case 'kindle-sync-finished': {
                await chrome.storage.local.set({ lastKindleSync: { at: new Date().toISOString(), ...message.result } });
                // Close tabs we opened in the background for automatic syncs.
                if (message.auto && sender.tab?.id) chrome.tabs.remove(sender.tab.id);
                return { ok: true };
            }

            default:
                throw new Error(`Unknown message ${message.type}`);
        }
    })()
        .then((result) => sendResponse({ ok: true, result }))
        .catch((error) => sendResponse({ ok: false, error: error.message }));

    return true; // keep the channel open for the async answer
});
