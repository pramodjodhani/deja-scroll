/*
 * On X/Twitter: after a few seconds, send you to your Déjà Scroll feed instead.
 * "Stay 5 min" snoozes it when you really need X (to post something, say).
 */
(async () => {
    if (window.top !== window) return; // ignore embedded frames

    const settings = await chrome.storage.sync.get({ redirectEnabled: true, redirectDelay: 5, serverUrl: '' });
    const { snoozeUntil = 0 } = await chrome.storage.local.get('snoozeUntil');

    if (!settings.redirectEnabled || !settings.serverUrl || Date.now() < snoozeUntil) return;

    let seconds = Math.max(0, Number(settings.redirectDelay) || 0);
    const target = settings.serverUrl;

    const show = () => {
        const bar = document.createElement('div');
        bar.style.cssText = 'position:fixed;z-index:2147483647;left:50%;bottom:24px;transform:translateX(-50%);'
            + 'display:flex;gap:12px;align-items:center;background:#1f1c17;color:#ece6da;'
            + 'font:15px/1.4 -apple-system,sans-serif;padding:12px 16px;border-radius:999px;'
            + 'box-shadow:0 8px 30px rgba(0,0,0,.4)';

        const label = document.createElement('span');
        const go = document.createElement('button');
        const stay = document.createElement('button');
        for (const b of [go, stay]) {
            b.style.cssText = 'border:0;border-radius:999px;padding:6px 12px;font:600 13px -apple-system,sans-serif;cursor:pointer';
        }
        go.style.background = '#e0a458';
        go.style.color = '#1a1408';
        stay.style.background = '#2a261f';
        stay.style.color = '#ece6da';
        go.textContent = 'Go now';
        stay.textContent = 'Stay 5 min';

        bar.append(label, go, stay);
        document.documentElement.appendChild(bar);

        const tick = () => { label.textContent = `Déjà Scroll in ${seconds}s`; };
        tick();

        const timer = setInterval(() => {
            seconds -= 1;
            if (seconds <= 0) {
                clearInterval(timer);
                window.location.replace(target);
            } else {
                tick();
            }
        }, 1000);

        go.onclick = () => window.location.replace(target);
        stay.onclick = async () => {
            clearInterval(timer);
            await chrome.storage.local.set({ snoozeUntil: Date.now() + 5 * 60 * 1000 });
            bar.remove();
        };
    };

    if (document.body) show();
    else document.addEventListener('DOMContentLoaded', show, { once: true });
})();
