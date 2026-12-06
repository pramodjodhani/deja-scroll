const $ = (id) => document.getElementById(id);
const FIELDS = ['serverUrl', 'token', 'amazonDomain', 'autoSyncDays', 'redirectEnabled', 'redirectDelay'];

function say(text, isError = false) {
    $('message').textContent = text;
    $('message').className = isError ? 'error' : 'muted';
}

(async () => {
    const settings = await dejaSettings();
    for (const key of FIELDS) {
        const el = $(key);
        if (el.type === 'checkbox') el.checked = settings[key];
        else el.value = settings[key];
    }
})();

$('form').addEventListener('submit', async (e) => {
    e.preventDefault();

    const values = {
        serverUrl: $('serverUrl').value.trim().replace(/\/+$/, ''),
        token: $('token').value.trim(),
        amazonDomain: $('amazonDomain').value,
        autoSyncDays: Number($('autoSyncDays').value),
        redirectEnabled: $('redirectEnabled').checked,
        redirectDelay: Number($('redirectDelay').value) || 0,
    };

    // The extension may only talk to your server after you allow it.
    // (Must be requested straight from the click, before any other await.)
    let granted = false;
    try {
        granted = await chrome.permissions.request({ origins: [dejaOriginPattern(values.serverUrl)] });
    } catch (err) {
        return say(`Invalid server URL: ${err.message}`, true);
    }

    await chrome.storage.sync.set(values);
    say(granted ? 'Saved.' : 'Saved, but access to your server was not allowed, so syncing won’t work.', !granted);
});

$('test').addEventListener('click', () => {
    say('Testing…');
    chrome.runtime.sendMessage({ type: 'ping' }, (response) => {
        if (response?.ok) say(`Connected · ${response.result.items} items in your feed.`);
        else say(`Failed: ${response?.error ?? 'no answer'}. Save first if you just changed something.`, true);
    });
});
