/*
 * Exports the URL of every tweet you've bookmarked on X, without the paid API.
 *
 * How to use:
 *   1. Open https://x.com/i/bookmarks in a desktop browser, logged in.
 *      (X now sends you to History; stay on its Bookmarks tab, not Likes.)
 *   2. Open the developer console (Cmd+Option+J in Chrome).
 *   3. Paste this whole file and press Enter.
 *   4. Leave the tab in front while it scrolls (about 1.5 s per screen, so a
 *      few hundred bookmarks take a few minutes). It pauses while the tab is
 *      hidden. At the end it downloads x-bookmarks.txt, one URL per line,
 *      newest bookmark first.
 *   5. Import it:  php artisan deja:import-x-urls ~/Downloads/x-bookmarks.txt
 *
 * Why it collects while scrolling: X only keeps the tweets near the screen
 * in the page, so the list has to be read bit by bit on the way down.
 *
 * Why it only stops at the bottom: X can take a while to load the next page,
 * or show a "Retry" button. Stopping after a few quiet scrolls anywhere on
 * the page ended the export early, so now it only gives up once it is at
 * the bottom and nothing new has loaded for 15 seconds.
 */
(async () => {
    const urls = new Map();
    const pause = (ms) => new Promise((resolve) => setTimeout(resolve, ms));

    const collect = () => {
        for (const time of document.querySelectorAll('article[data-testid="tweet"] a[href*="/status/"] time')) {
            // The link around the timestamp is the tweet's own permalink,
            // not a quoted tweet or a photo link.
            const match = time.closest('a').pathname.match(/^\/([^/]+)\/status\/(\d+)/);
            if (match && !urls.has(match[2])) {
                urls.set(match[2], `https://x.com/${match[1]}/status/${match[2]}`);
            }
        }
    };

    // Start from the newest bookmark, even if the page was already scrolled.
    window.scrollTo(0, 0);
    await pause(2000);

    // Stop once we're at the bottom and nothing new has loaded for 10 rounds.
    let quietRounds = 0;
    while (quietRounds < 10) {
        // Chrome stops drawing hidden tabs, so nothing new would load.
        if (document.hidden) {
            await pause(1000);
            continue;
        }

        const before = urls.size;
        collect();

        const retry = [...document.querySelectorAll('[data-testid="primaryColumn"] button')]
            .find((button) => /^\s*(retry|try again)\s*$/i.test(button.textContent));
        if (retry) retry.click();

        window.scrollBy(0, window.innerHeight * 0.8);
        await pause(1500);
        collect();

        const atBottom = window.innerHeight + window.scrollY >= document.documentElement.scrollHeight - 10;
        quietRounds = urls.size === before && atBottom ? quietRounds + 1 : 0;
        console.log(`Déjà Scroll: ${urls.size} bookmarks so far…`);
    }

    const file = new Blob([[...urls.values()].join('\n') + '\n'], { type: 'text/plain' });
    const link = Object.assign(document.createElement('a'), {
        href: URL.createObjectURL(file),
        download: 'x-bookmarks.txt',
    });
    link.click();
    console.log(`Déjà Scroll: done, ${urls.size} bookmarks saved to x-bookmarks.txt`);
})();
