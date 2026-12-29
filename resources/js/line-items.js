import { ONE, divide, format, multiply, parse, rupiah } from './decimal';

/**
 * The rows of a transaction form. Rows live in a Livewire property and are drawn by Alpine, so adding,
 * removing, and typing need no requests. Facts about each item come from the same JSON as the picker.
 *
 * @param {object} config
 * @param {string} config.source  id of the JSON script tag, or nothing for rows that people type themselves
 * @param {string} config.id      field of a row that refers to an option, for example "item_id"
 * @param {object} config.blank   fields of a new row
 */
export default ({ source, id = 'item_id', blank = {} }) => ({
    facts: {},

    init() {
        for (const option of source ? JSON.parse(document.getElementById(source).textContent) : []) {
            this.facts[option.id] = option;
        }

        // Livewire notices new validation messages only when someone asks for them after the response.
        this.$wire.$interceptMessage(({ onSuccess }) => onSuccess(({ onSync }) => onSync(() => this.$wire.$errors.any())));
    },

    get lines() {
        return this.$wire.lines;
    },

    fact(line) {
        return this.facts[line[id]] ?? { name: '', code: '', detail: '', units: [] };
    },

    add(option) {
        const existing = this.lines.findIndex((line) => String(line[id]) === String(option.id));

        if (existing === -1) {
            this.lines.push({
                key: newKey(),
                ...blank,
                unit_id: String(option.units?.[0]?.id ?? ''),
                ...(option.defaults ?? {}),
                [id]: String(option.id),
            });
        }

        this.focusOn(existing === -1 ? this.lines.length - 1 : existing);
    },

    addBlank() {
        this.lines.push({ key: newKey(), ...blank });
        this.focusOn(this.lines.length - 1);
    },

    remove(index) {
        this.lines.splice(index, 1);
        this.$wire.$errors.clear();
    },

    isUsed(optionId) {
        return this.lines.some((line) => String(line[id]) === String(optionId));
    },

    /** A suggested quantity is selected, so that typing replaces it. */
    focusOn(index) {
        this.$nextTick(() => {
            const input = this.$root.querySelector(`[data-row="${index}"] [data-first]`);
            input?.focus();
            input?.select();
        });
    },

    unit(line) {
        return this.fact(line).units.find((unit) => String(unit.id) === String(line.unit_id));
    },

    /** What the quantity means in the unit in which stock is counted, when that is another unit. */
    inBaseUnit(line) {
        const unit = this.unit(line);
        const quantity = parse(line.quantity);

        return !unit || unit.factor === '1' || quantity === null
            ? ''
            : `= ${format(multiply(quantity, parse(unit.factor)))} ${this.fact(line).units[0].symbol}`;
    },

    error(index, field) {
        return this.$wire.$errors.first(`lines.${index}.${field}`) ?? '';
    },

    clearError(index, field) {
        this.$wire.$errors.clear(`lines.${index}.${field}`);
    },

    /** Rented equipment also has a duration: 2 units for 1,5 months. */
    gross(line) {
        const quantity = parse(line.quantity) ?? 0n;

        return multiply('duration' in line ? multiply(quantity, parse(line.duration) ?? 0n) : quantity, parse(line.unit_price) ?? 0n, 2);
    },

    net(line) {
        const gross = this.gross(line);

        return gross - divide(gross * (parse(line.discount_rate) ?? 0n), 100n * ONE * 100n) * 100n;
    },

    rupiah,

    /**
     * Mirrors PurchaseTotals on the server.
     *
     * @param {{discount?: string, extra?: string, mode: string, rate: string, portion: [number, number]}} terms
     */
    totals({ discount, extra, mode, rate, portion }) {
        const lines = this.lines.reduce((sum, line) => sum + this.net(line), parse(extra) ?? 0n);
        const gross = this.lines.reduce((sum, line) => sum + this.gross(line), parse(extra) ?? 0n);
        const total = lines - (parse(discount) ?? 0n);
        const share = (parse(rate) ?? 0n) * BigInt(portion[0]);
        const whole = 100n * ONE * BigInt(portion[1]);
        const tax = { none: 0n, exclusive: divide(total * share, whole * ONE) * ONE, inclusive: divide(total * share, (whole + share) * ONE) * ONE }[mode];

        return { gross, discount: gross - total, tax, grand: mode === 'exclusive' ? total + tax : total };
    },
});

const newKey = () => crypto.randomUUID?.() ?? String(Math.random());
