import { useCallback, useEffect, useRef, useState } from 'react';
import { api } from '../api.js';
import Card from './Card.jsx';

export default function Feed({ onOpenSettings }) {
    const [items, setItems] = useState([]);
    const [loading, setLoading] = useState(false);
    const [error, setError] = useState('');
    const [total, setTotal] = useState(null);
    const [sessionLimit, setSessionLimit] = useState(0);
    const [allowance, setAllowance] = useState(null); // cards allowed this round
    const [exhausted, setExhausted] = useState(false);
    const seen = useRef(new Set());
    const sentinel = useRef(null);
    const busy = useRef(false);

    const atLimit = allowance !== null && items.length >= allowance;

    const loadMore = useCallback(async () => {
        if (busy.current || exhausted || atLimit) return;
        busy.current = true;
        setLoading(true);
        setError('');

        try {
            const data = await api('/feed/next', { method: 'POST', body: { exclude: [...seen.current] } });
            setTotal(data.total);
            setSessionLimit(data.session_limit);
            setAllowance((a) => a ?? (data.session_limit > 0 ? data.session_limit : Infinity));

            const fresh = data.items.filter((i) => !seen.current.has(i.id));
            fresh.forEach((i) => seen.current.add(i.id));

            if (fresh.length === 0) {
                setExhausted(true);
            } else {
                setItems((prev) => [...prev, ...fresh]);
            }
        } catch (err) {
            setError(err.message);
        } finally {
            busy.current = false;
            setLoading(false);
        }
    }, [exhausted, atLimit]);

    // Load the next batch when the bottom sentinel comes into view.
    // Re-observing after every batch also catches "still in view after loading".
    useEffect(() => {
        const el = sentinel.current;
        if (!el) return undefined;

        const observer = new IntersectionObserver(
            (entries) => entries[0].isIntersecting && loadMore(),
            { rootMargin: '800px 0px' },
        );
        observer.observe(el);
        return () => observer.disconnect();
    }, [loadMore, items.length]);

    const removeItem = (id) => setItems((prev) => prev.filter((i) => i.id !== id));

    const oneMoreRound = () => setAllowance((a) => a + sessionLimit);

    const startOver = () => {
        seen.current = new Set();
        setItems([]);
        setExhausted(false);
        setAllowance(sessionLimit > 0 ? sessionLimit : Infinity);
        window.scrollTo(0, 0);
    };

    if (total === 0) {
        return (
            <main className="feed">
                <div className="empty">
                    <h2>Nothing to resurface yet</h2>
                    <p className="muted">Connect a source and run your first sync.</p>
                    <button onClick={onOpenSettings}>Set up sources</button>
                </div>
            </main>
        );
    }

    const visible = allowance === null ? items : items.slice(0, allowance);

    return (
        <main className="feed">
            {visible.map((item) => <Card key={item.id} item={item} onHidden={removeItem} />)}

            {error && (
                <div className="end">
                    <p className="error">{error}</p>
                    <button onClick={loadMore}>Try again</button>
                </div>
            )}

            {atLimit && !error && (
                <div className="end">
                    <h2>That's {visible.length} for now.</h2>
                    <p className="muted">Close the app while it still feels good.</p>
                    <button className="secondary" onClick={oneMoreRound}>One more round</button>
                </div>
            )}

            {exhausted && !atLimit && !error && (
                <div className="end">
                    <h2>You've seen everything once.</h2>
                    <p className="muted">Start over and older ones will come back first.</p>
                    <button className="secondary" onClick={startOver}>Start over</button>
                </div>
            )}

            <div ref={sentinel} className="sentinel">{loading && <span className="muted">Loading…</span>}</div>
        </main>
    );
}
