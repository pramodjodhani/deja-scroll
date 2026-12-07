import { useLayoutEffect, useRef, useState } from 'react';
import { api } from '../api.js';
import TweetEmbed from './TweetEmbed.jsx';

const LONG_TEXT = 600;

function formatDate(iso) {
    if (!iso) return null;
    return new Date(iso).toLocaleDateString(undefined, { day: 'numeric', month: 'short', year: 'numeric' });
}

export default function Card({ item, onHidden }) {
    const [starred, setStarred] = useState(item.starred);
    const [expanded, setExpanded] = useState(false);
    const [leaving, setLeaving] = useState(false);
    const [overflowing, setOverflowing] = useState(false);
    const [embedded, setEmbedded] = useState(false);
    const bodyRef = useRef(null);

    useLayoutEffect(() => {
        const el = bodyRef.current;
        if (el) setOverflowing(el.scrollHeight > el.clientHeight + 4);
    }, [item.body]);

    const toggleStar = async () => {
        setStarred((s) => !s);
        try {
            const data = await api(`/items/${item.id}/star`, { method: 'POST' });
            setStarred(data.starred);
        } catch {
            setStarred((s) => !s);
        }
    };

    const hide = async () => {
        if (!window.confirm('Never show this again?')) return;
        setLeaving(true);
        await api(`/items/${item.id}/hide`, { method: 'POST' }).catch(() => setLeaving(false));
        setTimeout(() => onHidden(item.id), 250);
    };

    const isQuote = item.source === 'kindle';
    const tweetId = item.source === 'x' ? item.url?.match(/\/status\/(\d+)/)?.[1] : null;
    const clamp = !expanded && (item.body?.length ?? 0) > LONG_TEXT;

    return (
        <article className={`card card--${item.source}${leaving ? ' card--leaving' : ''}`}>
            <div className="card__meta">
                <span className={`badge badge--${item.source}`}>{item.source_label}</span>
                {item.on_this_day && <span className="badge badge--otd">On this day</span>}
                {item.original_at && (
                    <time dateTime={item.original_at} title={formatDate(item.original_at)}>
                        {formatDate(item.original_at)} · {item.age}
                    </time>
                )}
            </div>

            {item.title && !isQuote && <h2 className="card__title">{item.title}</h2>}

            {tweetId && <TweetEmbed tweetId={tweetId} onLoaded={() => setEmbedded(true)} />}

            {/* Once the X embed is on screen it already shows all of this. */}
            {!embedded && <>
                {item.media_url && (
                    <img className="card__media" src={item.media_url} alt="" loading="lazy" referrerPolicy="no-referrer" />
                )}

                {item.body && (
                    <div ref={bodyRef} className={`card__body${isQuote ? ' card__body--quote' : ''}${clamp ? ' card__body--clamped' : ''}`}>
                        {item.body}
                    </div>
                )}
                {clamp && overflowing && (
                    <button className="link" onClick={() => setExpanded(true)}>Read more</button>
                )}

                {item.note && <p className="card__note"><strong>Your note:</strong> {item.note}</p>}

                {(isQuote ? item.title || item.author : item.author) && (
                    <p className="card__source">
                        {isQuote ? <>— <em>{item.title}</em>{item.author ? `, ${item.author}` : ''}</> : item.author}
                    </p>
                )}
            </>}

            <div className="card__actions">
                <button className={`icon${starred ? ' icon--on' : ''}`} onClick={toggleStar} aria-label={starred ? 'Unstar' : 'Star'}>
                    {starred ? '★' : '☆'}
                </button>
                {item.url && (
                    <a className="icon" href={item.url} target="_blank" rel="noreferrer" aria-label="Open original">↗</a>
                )}
                <button className="icon icon--quiet" onClick={hide} aria-label="Never show again">✕</button>
            </div>
        </article>
    );
}
