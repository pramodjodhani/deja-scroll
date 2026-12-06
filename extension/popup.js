const $ = (id) => document.getElementById(id);

function ask(message) {
    return new Promise((resolve) => chrome.runtime.sendMessage(message, resolve));
}

(async () => {
    const settings = await dejaSettings();
    const { lastKindleSync } = await chrome.storage.local.get('lastKindleSync');

    $('options').onclick = (e) => { e.preventDefault(); chrome.runtime.openOptionsPage(); };

    if (!settings.serverUrl || !settings.token) {
        $('status').textContent = 'Not set up yet. Open Options to add your server and token.';
        $('sync').disabled = true;
        return;
    }

    $('open').href = settings.serverUrl;

    if (lastKindleSync) {
        $('last').textContent = lastKindleSync.error
            ? `Last sync failed: ${lastKindleSync.error}`
            : `Last sync ${new Date(lastKindleSync.at).toLocaleString()}: ${lastKindleSync.highlights} highlights, ${lastKindleSync.created} new.`;
    }

    const ping = await ask({ type: 'ping' });
    $('status').textContent = ping?.ok
        ? `Connected · ${ping.result.items} items in your feed`
        : `Can't reach server: ${ping?.error ?? 'unknown error'}`;

    $('sync').onclick = async () => {
        await ask({ type: 'kindle-sync-now' });
        window.close();
    };
})();
