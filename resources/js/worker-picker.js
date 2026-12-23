/**
 * Picks several workers from a list that is already on the page, so typing sends no requests.
 * The choice goes to the Livewire property "selected".
 */
export default (source, limit = 60) => ({
    options: [],
    query: '',
    selected: [],

    init() {
        this.options = JSON.parse(document.getElementById(source).textContent).map((option) => ({
            ...option,
            haystack: normalize([option.name, option.code, option.detail].join(' ')),
        }));
        this.$watch('selected', (ids) => (this.$wire.selected = [...ids]));
    },

    get found() {
        const words = normalize(this.query).split(' ').filter(Boolean);

        return this.options.filter((option) => words.every((word) => option.haystack.includes(word)));
    },

    get shown() {
        return this.found.slice(0, limit);
    },
});

const normalize = (text) => text.toLowerCase().normalize('NFKD').replace(/[^\p{L}\p{N}]+/gu, ' ').trim();
