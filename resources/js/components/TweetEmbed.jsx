import { useEffect, useRef } from 'react';

/*
 * Shows a tweet as X's own embed (text, photos, video), inside an X card.
 *
 * Card.jsx renders it for every "x" item. It waits until the card is close
 * to the screen, then asks X's widgets.js to draw the tweet. onLoaded is
 * called only when the embed really appeared, so the card can hide its
 * plain-text copy. Deleted or private tweets never load, and the card just
 * keeps showing the text.
 *
 * Why: bookmarks imported through oEmbed have no image, and the X API sync
 * keeps only one picture. The embed shows the tweet the way it looks on X.
 */

let widgetsPromise = null;

function loadWidgets() {
    widgetsPromise ??= new Promise((resolve, reject) => {
        const script = document.createElement('script');
        script.src = 'https://platform.twitter.com/widgets.js';
        script.async = true;
        script.onload = () => window.twttr.ready(resolve);
        script.onerror = () => {
            widgetsPromise = null; // let a later card try again
            reject(new Error('widgets.js failed to load'));
        };
        document.head.appendChild(script);
    });
    return widgetsPromise;
}

export default function TweetEmbed({ tweetId, onLoaded }) {
    const ref = useRef(null);

    useEffect(() => {
        const el = ref.current;
        let cancelled = false;

        const observer = new IntersectionObserver(([entry]) => {
            if (!entry.isIntersecting) return;
            observer.disconnect();

            loadWidgets()
                .then((twttr) => {
                    if (cancelled) return null;
                    el.replaceChildren();
                    const theme = window.matchMedia('(prefers-color-scheme: light)').matches ? 'light' : 'dark';
                    return twttr.widgets.createTweet(tweetId, el, { dnt: true, theme, align: 'center' });
                })
                .then((embed) => {
                    if (!cancelled && embed) onLoaded();
                })
                .catch(() => {});
        }, { rootMargin: '800px 0px' });

        observer.observe(el);

        return () => {
            cancelled = true;
            observer.disconnect();
        };
    }, [tweetId]);

    return <div ref={ref} className="card__embed" />;
}
