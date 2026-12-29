import { keepDraft } from './sheet-draft';

const WORKING = ['used', 'half_day'];

/**
 * What the equipment of a project did on one day. Rows stay in the browser until they are saved, and what
 * is not saved yet survives a closed page in the storage of this device.
 *
 * @param {object} config
 * @param {string} config.source  id of the JSON script tag with the rows
 * @param {string} config.draft   storage key, which contains the user so that nobody sees another's draft
 */
export default ({ source, draft }) => ({
    rows: [],
    query: '',
    isBusy: false,
    isRestored: false,
    storage: keepDraft(draft),

    init() {
        this.rows = JSON.parse(document.getElementById(source).textContent).map((row) => ({ ...row, ...fields(row.saved), error: '', showsNote: Boolean(row.saved?.notes) }));
        this.isRestored = this.storage.restore(this.rows, isSame, (row, entry) => Object.assign(row, fields(entry), { showsNote: Boolean(entry?.notes) }));
        this.$watch('rows', () => this.storage.remember(this.pending()));
    },

    get changed() {
        return this.rows.filter((row) => !isSame(entryOf(row), row.saved));
    },

    get saveLabel() {
        if (this.isBusy) {
            return 'Menyimpan';
        }

        return !this.changed.length && this.rows.some((row) => row.saved) ? 'Sudah tersimpan' : 'Simpan pemakaian';
    },

    pending() {
        return this.changed.map((row) => ({ id: row.id, before: row.saved, after: entryOf(row) }));
    },

    isShown(row) {
        return !this.query || `${row.name} ${row.detail}`.toLowerCase().includes(this.query.trim().toLowerCase());
    },

    isWorking(row) {
        return WORKING.includes(row.state);
    },

    needsNote(row) {
        return row.showsNote || row.state === 'broken';
    },

    count(state) {
        return this.rows.filter((row) => row.state === state).length;
    },

    choose(row, state) {
        row.state = state;
        row.error = '';
        row.hours = this.isWorking(row) ? row.hours : '';
    },

    clear(row) {
        Object.assign(row, fields(null), { error: '', showsNote: false });
    },

    /** Equipment that is away for repair did not work. */
    fillRest(state) {
        this.rows.filter((row) => !row.state).forEach((row) => this.choose(row, row.isInRepair ? 'broken' : state));
    },

    discard() {
        this.rows.forEach((row) => Object.assign(row, fields(row.saved), { error: '', showsNote: Boolean(row.saved?.notes) }));
        this.isRestored = false;
    },

    async save() {
        const sent = this.pending();
        const lacking = this.rows.filter((row) => row.needsHours && this.isWorking(row) && !row.hours.trim());

        this.rows.forEach((row) => (row.error = lacking.includes(row) ? 'Isi jam pakainya, karena alat ini dihitung per jam.' : ''));

        if (lacking.length) {
            return this.showProblem();
        }

        if (!sent.length || this.isBusy) {
            return;
        }

        this.isBusy = true;

        try {
            const result = await this.$wire.save(sent);

            // Without a result, a message on the screen already explains what went wrong.
            if (!result) {
                return;
            }

            this.rows.forEach((row) => (row.error = result.errors?.[row.id] ?? ''));

            if (this.rows.some((row) => row.error)) {
                this.showProblem();
            } else {
                sent.forEach(({ id, after }) => (this.rows.find((row) => row.id === id).saved = after));
                this.isRestored = false;
                this.storage.forget();
            }
        } finally {
            this.isBusy = false;
        }
    },

    showProblem() {
        const row = this.rows.find((row) => row.error);

        this.query = '';
        this.$nextTick(() => document.getElementById(`row-${row.id}`)?.scrollIntoView({ block: 'center', behavior: 'smooth' }));
    },
});

/** What the inputs show for a stored record. */
const fields = (saved) => ({ state: saved?.state ?? '', hours: saved?.hours ?? '', notes: saved?.notes ?? '' });

/** What is stored for the inputs, in the form in which the server gives it. */
const entryOf = (row) => (row.state ? { state: row.state, hours: row.hours.trim() || null, notes: row.notes.trim() || null } : null);

const isSame = (one, other) => (one && other ? ['state', 'hours', 'notes'].every((key) => (one[key] ?? null) === (other[key] ?? null)) : !one && !other);
