import { useState } from 'react';
import { api } from '../api.js';

export default function Login({ onLogin }) {
    const [email, setEmail] = useState('');
    const [password, setPassword] = useState('');
    const [error, setError] = useState('');
    const [busy, setBusy] = useState(false);

    const submit = async (e) => {
        e.preventDefault();
        setBusy(true);
        setError('');

        try {
            const data = await api('/login', { method: 'POST', body: { email, password } });
            onLogin(data.user);
        } catch (err) {
            setError(err.message);
        } finally {
            setBusy(false);
        }
    };

    return (
        <main className="login">
            <h1>Déjà Scroll</h1>
            <p className="muted">Scroll through what you already know is good.</p>

            <form onSubmit={submit}>
                <input type="email" placeholder="Email" autoComplete="username" required
                    value={email} onChange={(e) => setEmail(e.target.value)} />
                <input type="password" placeholder="Password" autoComplete="current-password" required
                    value={password} onChange={(e) => setPassword(e.target.value)} />
                {error && <p className="error">{error}</p>}
                <button type="submit" disabled={busy}>{busy ? 'Signing in…' : 'Sign in'}</button>
            </form>
        </main>
    );
}
