const ISO_DATE = /^(\d{4})-(\d{2})-(\d{2})$/;
const pad = (number) => String(number).padStart(2, '0');

/**
 * Browsers draw date inputs in the language of the device. This field always reads day/month/year
 * and gives Livewire the ISO value. Text that is not a date is passed on, so the server can reject it.
 * A year such as 0226 or 2206 is a slip of the finger, and a transaction in it would be in no report.
 */
export default (initial = '') => ({
    value: initial,
    text: '',

    init() {
        this.text = this.format(this.value);
        this.$watch('value', (value) => {
            if (this.parse(this.text) !== value) {
                this.text = this.format(value);
            }
        });
    },

    commit() {
        this.value = this.parse(this.text);
        this.text = this.format(this.value);
    },

    pick(event) {
        this.value = event.target.value;
        this.text = this.format(this.value);
    },

    open() {
        this.$refs.native.showPicker?.();
    },

    isoOrEmpty() {
        return ISO_DATE.test(this.value ?? '') ? this.value : '';
    },

    format(value) {
        const parts = ISO_DATE.exec(value ?? '');

        return parts ? `${parts[3]}/${parts[2]}/${parts[1]}` : (value ?? '');
    },

    parse(text) {
        const parts = /^(\d{1,2})[/.\-\s](\d{1,2})[/.\-\s]((?:19|20)\d{2})$/.exec(text.trim());

        if (!parts) {
            return text.trim();
        }

        const [, day, month, year] = parts.map(Number);
        const date = new Date(year, month - 1, day);

        return date.getMonth() === month - 1 && date.getDate() === day ? `${year}-${pad(month)}-${pad(day)}` : text.trim();
    },
});
