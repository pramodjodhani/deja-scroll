// Settings shared by the popup, options page and background worker.
// Plain script (no modules) so it loads everywhere, Safari included.

const DEJA_DEFAULTS = {
    serverUrl: '',          // e.g. https://deja.example.com
    token: '',              // DEJA_INGEST_TOKEN from the server's .env
    amazonDomain: 'read.amazon.in',
    autoSyncDays: 7,        // 0 = only sync when you press the button
    redirectEnabled: true,
    redirectDelay: 5,       // seconds on X before redirecting
};

async function dejaSettings() {
    return { ...DEJA_DEFAULTS, ...(await chrome.storage.sync.get(Object.keys(DEJA_DEFAULTS))) };
}

// #deja-sync tells kindle.js to start; "-auto" means close the tab afterwards.
function dejaNotebookUrl(domain, auto = false) {
    return `https://${domain}/notebook#deja-sync${auto ? '-auto' : ''}`;
}

function dejaOriginPattern(serverUrl) {
    const url = new URL(serverUrl);
    return `${url.protocol}//${url.host}/*`;
}
