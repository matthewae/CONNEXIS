const LIFETIME = 3 * 24 * 60 * 60 * 1000;

/**
 * Keeps what someone typed into a daily sheet on this device until it is saved.
 *
 * @param {string} key  storage key, which contains the user so that nobody sees another's draft
 */
export const keepDraft = (key) => ({
    /**
     * Bring back what was typed, unless someone else has saved that row since.
     *
     * @param {Array<{id: number, saved: ?object}>} rows
     * @param {(one: ?object, other: ?object) => boolean} isSame
     * @param {(row: object, entry: ?object) => void} apply
     * @returns {boolean} whether anything came back
     */
    restore(rows, isSame, apply) {
        const stored = JSON.parse(localStorage.getItem(key) ?? 'null');

        if (!stored || Date.now() - stored.at > LIFETIME) {
            this.forget();

            return false;
        }

        const own = rows.filter((row) => stored.rows[row.id] && isSame(stored.rows[row.id].before, row.saved));
        own.forEach((row) => apply(row, stored.rows[row.id].after));

        return own.length > 0;
    },

    /** @param {Array<{id: number, before: ?object, after: ?object}>} changes */
    remember(changes) {
        try {
            if (changes.length) {
                localStorage.setItem(key, JSON.stringify({ at: Date.now(), rows: Object.fromEntries(changes.map(({ id, before, after }) => [id, { before, after }])) }));
            } else {
                this.forget();
            }
        } catch {
            // Private windows may refuse storage. Saving still works.
        }
    },

    forget() {
        localStorage.removeItem(key);
    },
});
