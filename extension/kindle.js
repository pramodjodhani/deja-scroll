/*
 * Runs on your Kindle notebook page (read.amazon.com/notebook, .in, …).
 *
 * Amazon has no API for highlights, so this reads the same pages you see,
 * using your logged-in session, and sends the highlights to Déjà Scroll.
 * It only starts when the URL ends in #deja-sync (the extension adds that).
 *
 * The notebook's HTML is Amazon's, not a public format: if Amazon changes
 * it, the selectors below are the place to fix.
 */
(() => {
    const hash = window.location.hash;
    if (!hash.startsWith('#deja-sync')) return;

    const auto = hash === '#deja-sync-auto';
    const origin = window.location.origin;

    // ---------- tiny status overlay ----------
    const box = document.createElement('div');
    box.style.cssText = 'position:fixed;z-index:2147483647;right:16px;bottom:16px;max-width:340px;'
        + 'background:#1f1c17;color:#ece6da;font:14px/1.45 -apple-system,sans-serif;padding:14px 16px;'
        + 'border-radius:14px;box-shadow:0 8px 30px rgba(0,0,0,.35)';
    document.documentElement.appendChild(box);
    const status = (text) => { box.textContent = `Déjà Scroll · ${text}`; };

    const send = (message) => new Promise((resolve, reject) => {
        chrome.runtime.sendMessage(message, (response) => {
            if (chrome.runtime.lastError) return reject(new Error(chrome.runtime.lastError.message));
            return response?.ok ? resolve(response.result) : reject(new Error(response?.error || 'No answer from extension'));
        });
    });

    const text = (root, selector) => root.querySelector(selector)?.textContent.trim() || '';
    const value = (root, selector) => root.querySelector(selector)?.value?.trim() || '';
    const parse = (html) => new DOMParser().parseFromString(html, 'text/html');
    const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

    // ---------- books ----------
    function readBooks(doc) {
        return [...doc.querySelectorAll('.kp-notebook-library-each-book')].map((el) => ({
            asin: el.id,
            title: text(el, 'h2'),
            author: text(el, 'p').replace(/^By:\s*/i, ''),
        })).filter((b) => b.asin);
    }

    // ---------- highlights of one book (paged) ----------
    async function readHighlights(book) {
        const highlights = [];
        let token = '';
        let limitState = '';

        for (let page = 0; page < 50; page++) {
            const url = `${origin}/notebook?asin=${encodeURIComponent(book.asin)}`
                + `&contentLimitState=${encodeURIComponent(limitState)}&token=${encodeURIComponent(token)}`;
            const response = await fetch(url, { credentials: 'include' });
            if (!response.ok) throw new Error(`Amazon answered ${response.status} for “${book.title}”`);
            const doc = parse(await response.text());

            for (const row of doc.querySelectorAll('#kp-notebook-annotations > .a-row')) {
                const highlight = text(row, '#highlight');
                const note = text(row, '#note');
                if (!highlight && !note) continue;

                const location = value(row, '#kp-annotation-location');
                highlights.push({
                    external_id: row.id || `${book.asin}-${location}-${highlight.slice(0, 40)}`,
                    title: book.title,
                    author: book.author,
                    body: highlight || null,
                    note: note || null,
                    // Opens the book at this spot in the Kindle app on your phone.
                    url: `kindle://book?action=open&asin=${book.asin}${location ? `&location=${location}` : ''}`,
                    meta: { asin: book.asin, location, header: text(row, '#annotationHighlightHeader') },
                });
            }

            token = value(doc, '.kp-notebook-annotations-next-page-start');
            limitState = value(doc, '.kp-notebook-content-limit-state');
            if (!token) break;
            await sleep(400); // be gentle with Amazon
        }

        return highlights;
    }

    async function run() {
        // The library list loads with the page; wait for it briefly.
        let books = [];
        for (let i = 0; i < 20 && books.length === 0; i++) {
            books = readBooks(document);
            if (!books.length) await sleep(500);
        }

        if (!books.length) {
            throw new Error('No books found. Are you signed in to Amazon on this page?');
        }

        let total = 0;
        let created = 0;

        for (const [index, book] of books.entries()) {
            status(`Book ${index + 1} of ${books.length}: ${book.title}`);
            const items = await readHighlights(book);
            if (items.length) {
                const result = await send({ type: 'ingest', source: 'kindle', items });
                total += result.received;
                created += result.created;
            }
            await sleep(400);
        }

        return { books: books.length, highlights: total, created };
    }

    status('Starting Kindle sync…');

    run()
        .then(async (result) => {
            status(`Done: ${result.highlights} highlights from ${result.books} books (${result.created} new).`);
            await send({ type: 'kindle-sync-finished', auto, result });
        })
        .catch(async (error) => {
            status(`Sync failed: ${error.message}`);
            // Keep the tab open on failure so you can see what happened.
            await send({ type: 'kindle-sync-finished', auto: false, result: { error: error.message } }).catch(() => {});
        });
})();
