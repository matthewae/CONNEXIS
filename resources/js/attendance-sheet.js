import { keepDraft } from './sheet-draft';

const AT_WORK = ['present', 'half_day'];
const HALF_DAY_ENDS = '12.00';

/**
 * The attendance of one day. Rows stay in the browser until they are saved, so filling them in needs no
 * connection. What is not saved yet survives a closed page in the storage of this device.
 *
 * @param {object} config
 * @param {string} config.source  id of the JSON script tag with the groups
 * @param {string} config.draft   storage key, which contains the user so that nobody sees another's draft
 */
export default ({ source, draft }) => ({
    groups: [],
    query: '',
    reason: '',
    reasonError: '',
    isBusy: false,
    isRestored: false,
    storage: keepDraft(draft),

    init() {
        this.groups = JSON.parse(document.getElementById(source).textContent).map((group) => ({
            ...group,
            from: group.from.replace(':', '.'),
            until: group.until.replace(':', '.'),
            rows: group.rows.map((row) => ({ ...row, ...fields(row.saved), error: '', showsNote: Boolean(row.saved?.note) })),
        }));
        this.isRestored = this.storage.restore(this.rows, isSame, (row, entry) => Object.assign(row, fields(entry), { showsNote: Boolean(entry?.note) }));
        this.$watch('groups', () => this.storage.remember(this.pending()));
    },

    get rows() {
        return this.groups.flatMap((group) => group.rows);
    },

    get changed() {
        return this.rows.filter((row) => !isSame(entryOf(row), row.saved));
    },

    pending() {
        return this.changed.map((row) => ({ id: row.id, before: row.saved, after: entryOf(row) }));
    },

    get saveLabel() {
        if (this.isBusy) {
            return 'Menyimpan';
        }

        return !this.changed.length && this.rows.some((row) => row.saved) ? 'Sudah tersimpan' : 'Simpan absensi';
    },

    isShown(row) {
        return !this.query || row.name.toLowerCase().includes(this.query.trim().toLowerCase());
    },

    count(status) {
        return this.rows.filter((row) => row.status === status).length;
    },

    choose(group, row, status) {
        const usual = (value) => value === '' || [group.from, group.until, HALF_DAY_ENDS].includes(value);

        row.status = status;
        row.error = '';

        if (!AT_WORK.includes(status)) {
            row.in = row.out = '';
        } else {
            // Hours that someone typed are kept. Only empty and usual ones follow the choice.
            row.in = usual(row.in) ? group.from : row.in;
            row.out = usual(row.out) ? (status === 'half_day' ? HALF_DAY_ENDS : group.until) : row.out;
        }
    },

    clear(row) {
        Object.assign(row, fields(null), { error: '', showsNote: false });
    },

    /** Everyone without a choice was present, except people who were already recorded on another project. */
    fillRest() {
        for (const group of this.groups) {
            group.rows.filter((row) => !row.status && !row.elsewhere).forEach((row) => this.choose(group, row, 'present'));
        }
    },

    isAtWork(row) {
        return AT_WORK.includes(row.status);
    },

    needsNote(row) {
        return row.showsNote || ['leave', 'sick', 'absent'].includes(row.status);
    },

    /** Accepts 7, 700, 7:00, and 07.00. */
    tidyTime(row, field) {
        const parts = /^(\d{1,2})(?:[.:\s]?(\d{2}))?$/.exec(row[field].trim());

        row[field] = parts && Number(parts[1]) < 24 && Number(parts[2] ?? 0) < 60 ? `${parts[1].padStart(2, '0')}.${parts[2] ?? '00'}` : row[field].trim();
        row.error = '';
    },

    async submit(send) {
        const sent = this.pending();

        if (!sent.length || this.isBusy) {
            return;
        }

        this.isBusy = true;

        try {
            const result = await send(sent);

            // Without a result, a message on the screen already explains what went wrong.
            if (!result) {
                return;
            }

            this.reasonError = result.reason ?? '';
            this.rows.forEach((row) => (row.error = result.errors?.[row.id] ?? ''));

            if (!this.reasonError && !this.rows.some((row) => row.error)) {
                sent.forEach(({ id, after }) => (this.rows.find((row) => row.id === id).saved = after));
                this.isRestored = false;
                this.storage.forget();
            } else {
                this.showProblem();
            }
        } finally {
            this.isBusy = false;
        }
    },

    showProblem() {
        const row = this.rows.find((row) => row.error);

        this.query = '';
        this.$nextTick(() => document.getElementById(row ? `row-${row.id}` : 'reason')?.scrollIntoView({ block: 'center', behavior: 'smooth' }));
    },

    save() {
        return this.submit((rows) => this.$wire.save(rows));
    },

    requestCorrection() {
        return this.submit((rows) => this.$wire.requestCorrection(rows, this.reason));
    },

    discard() {
        this.rows.forEach((row) => Object.assign(row, fields(row.saved), { error: '', showsNote: Boolean(row.saved?.note) }));
        this.isRestored = false;
    },
});

/** What the inputs show for a stored record. */
const fields = (saved) => ({
    status: saved?.status ?? '',
    in: saved?.in?.replace(':', '.') ?? '',
    out: saved?.out?.replace(':', '.') ?? '',
    note: saved?.note ?? '',
});

/** What is stored for the inputs, in the form in which the server gives it. */
const entryOf = (row) =>
    row.status
        ? {
              status: row.status,
              in: row.in.trim().replace('.', ':') || null,
              out: row.out.trim().replace('.', ':') || null,
              note: row.note.trim() || null,
          }
        : null;

const isSame = (one, other) => (one && other ? ['status', 'in', 'out', 'note'].every((key) => (one[key] ?? null) === (other[key] ?? null)) : !one && !other);
