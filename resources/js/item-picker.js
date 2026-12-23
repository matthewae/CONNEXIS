/**
 * Finds an item while typing. The whole list is already on the page, so typing sends no requests.
 * Dispatches "item-chosen" with the option. Options come from a JSON script tag with the given id.
 */
export default (source, limit = 40) => ({
    options: [],
    query: '',
    group: '',
    isOpen: false,
    active: 0,

    init() {
        this.options = JSON.parse(document.getElementById(source).textContent).map((option) => ({
            ...option,
            haystack: normalize([option.name, option.code, option.detail, option.group].join(' ')),
        }));
    },

    get groups() {
        return [...new Set(this.options.map((option) => option.group))].sort((a, b) => a.localeCompare(b, 'id'));
    },

    get found() {
        const words = normalize(this.query).split(' ').filter(Boolean);

        return this.options.filter(
            (option) => (!this.group || option.group === this.group) && words.every((word) => option.haystack.includes(word)),
        );
    },

    get shown() {
        return this.found.slice(0, limit);
    },

    open() {
        this.isOpen = true;
        this.active = 0;
    },

    close() {
        this.isOpen = false;
    },

    move(step) {
        if (!this.isOpen) {
            return this.open();
        }

        this.active = Math.max(0, Math.min(this.shown.length - 1, this.active + step));
        this.$nextTick(() => document.getElementById(`${source}-option-${this.active}`)?.scrollIntoView({ block: 'nearest' }));
    },

    choose(option) {
        if (!option) {
            return;
        }

        this.query = '';
        this.close();
        this.$dispatch('item-chosen', option);
    },
});

const normalize = (text) => text.toLowerCase().normalize('NFKD').replace(/[^\p{L}\p{N}.,/]+/gu, ' ').trim();
