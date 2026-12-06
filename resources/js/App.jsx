import { useCallback, useEffect, useState } from 'react';
import { api } from './api.js';
import Login from './components/Login.jsx';
import Feed from './components/Feed.jsx';
import Settings from './components/Settings.jsx';

// Two screens only, so a tiny pushState router is enough.
function usePath() {
    const [path, setPath] = useState(window.location.pathname);

    useEffect(() => {
        const onPop = () => setPath(window.location.pathname);
        window.addEventListener('popstate', onPop);
        return () => window.removeEventListener('popstate', onPop);
    }, []);

    const navigate = useCallback((to) => {
        window.history.pushState({}, '', to);
        setPath(new URL(to, window.location.origin).pathname);
        window.scrollTo(0, 0);
    }, []);

    return [path, navigate];
}

export default function App() {
    const [user, setUser] = useState(undefined); // undefined = still checking
    const [path, navigate] = usePath();

    useEffect(() => {
        api('/me')
            .then((data) => setUser(data.user))
            .catch(() => setUser(null));
    }, []);

    if (user === undefined) {
        return <div className="splash">Déjà Scroll</div>;
    }

    if (!user) {
        return <Login onLogin={setUser} />;
    }

    const logout = async () => {
        await api('/logout', { method: 'POST' }).catch(() => {});
        // The session (and its CSRF token) was replaced, so start clean.
        window.location.href = '/';
    };

    return (
        <div className="shell">
            <header className="topbar">
                <a href="/" className="brand" onClick={(e) => { e.preventDefault(); navigate('/'); }}>
                    Déjà Scroll
                </a>
                <nav>
                    {path.startsWith('/settings') ? (
                        <a href="/" onClick={(e) => { e.preventDefault(); navigate('/'); }}>Feed</a>
                    ) : (
                        <a href="/settings" onClick={(e) => { e.preventDefault(); navigate('/settings'); }}>Sources</a>
                    )}
                </nav>
            </header>

            {path.startsWith('/settings')
                ? <Settings onLogout={logout} onOpenFeed={() => navigate('/')} />
                : <Feed onOpenSettings={() => navigate('/settings')} />}
        </div>
    );
}
