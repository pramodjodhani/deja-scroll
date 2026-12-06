import { useCallback, useEffect, useState } from 'react';
import { api } from '../api.js';

function timeAgo(iso) {
    if (!iso) return 'never';
    const minutes = Math.round((Date.now() - new Date(iso).getTime()) / 60000);
    if (minutes < 60) return `${minutes} min ago`;
    if (minutes < 60 * 24) return `${Math.round(minutes / 60)} h ago`;
    return `${Math.round(minutes / 1440)} days ago`;
}

function SourceRow({ name, count, status, children }) {
    return (
        <section className="source">
            <div className="source__head">
                <h3>{name}</h3>
                <span className="muted">{count ?? 0} items</span>
            </div>
            <p className="muted small">{status}</p>
            {children && <div className="source__actions">{children}</div>}
        </section>
    );
}

export default function Settings({ onLogout, onOpenFeed }) {
    const [data, setData] = useState(null);
    const [message, setMessage] = useState(null);
    const [syncing, setSyncing] = useState(null);

    const load = useCallback(() => api('/settings').then(setData).catch((e) => setMessage({ type: 'error', text: e.message })), []);

    useEffect(() => {
        load();
        // Messages handed back by the X OAuth redirect.
        const params = new URLSearchParams(window.location.search);
        if (params.get('status')) setMessage({ type: 'ok', text: params.get('status') });
        if (params.get('error')) setMessage({ type: 'error', text: params.get('error') });
        if (params.toString()) window.history.replaceState({}, '', '/settings');
    }, [load]);

    const sync = async (source) => {
        setSyncing(source);
        setMessage(null);
        try {
            const result = await api(`/sync/${source}`, { method: 'POST' });
            setMessage({ type: 'ok', text: result.message });
            load();
        } catch (e) {
            setMessage({ type: 'error', text: e.message });
        } finally {
            setSyncing(null);
        }
    };

    if (!data) return <main className="settings"><p className="muted">Loading…</p></main>;

    const c = data.counts || {};

    return (
        <main className="settings">
            <h1>Sources</h1>

            {message && <p className={message.type === 'error' ? 'error' : 'ok'}>{message.text}</p>}

            <SourceRow name="Notion journal" count={c.journal}
                status={data.notionConfigured
                    ? `Last synced ${timeAgo(data.notionLastSync)}. Syncs automatically twice a day.`
                    : 'Not set up: add NOTION_TOKEN and NOTION_DATABASE_ID to .env.'}>
                {data.notionConfigured && (
                    <button onClick={() => sync('notion')} disabled={!!syncing}>
                        {syncing === 'notion' ? 'Syncing…' : 'Sync now'}
                    </button>
                )}
            </SourceRow>

            <SourceRow name="X bookmarks" count={c.x}
                status={!data.xConfigured
                    ? 'Not set up: add X_CLIENT_ID and X_CLIENT_SECRET to .env.'
                    : data.xConnected
                        ? `Connected as @${data.xUsername}. Syncs once a day (paid API, ~$0.001 per new bookmark).`
                        : 'Ready to connect.'}>
                {data.xConfigured && !data.xConnected && <a className="button" href="/connect/x">Connect X</a>}
                {data.xConnected && (
                    <>
                        <button onClick={() => sync('x')} disabled={!!syncing}>
                            {syncing === 'x' ? 'Syncing…' : 'Sync now'}
                        </button>
                        <a className="button secondary" href="/connect/x">Reconnect</a>
                    </>
                )}
            </SourceRow>

            <SourceRow name="Kindle highlights" count={c.kindle}
                status={data.ingestConfigured
                    ? 'Synced by the browser extension on your computer (see extension/README.md).'
                    : 'Not set up: run `php artisan deja:token` and add DEJA_INGEST_TOKEN to .env.'} />

            <SourceRow name="Instagram saves" count={c.instagram}
                status="Coming next: import from Instagram's “Download your information” export." />

            <section className="stats muted small">
                {data.starred} starred · {data.hidden} hidden
            </section>

            <div className="settings__footer">
                <button className="secondary" onClick={onOpenFeed}>Back to feed</button>
                <button className="secondary" onClick={onLogout}>Log out</button>
            </div>
        </main>
    );
}
