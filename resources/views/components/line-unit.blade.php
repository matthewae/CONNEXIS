@props(['fieldClass' => ''])

{{-- The unit of a row inside x-line-items. Items with one unit show it as text. --}}
<x-line-field label="Satuan" field="unit_id" :$fieldClass>
    <select
        :id="`line-${index}-unit_id`"
        x-show="fact(line).units.length > 1"
        x-model="line.unit_id"
        x-on:change="clearError(index, 'unit_id'); clearError(index, 'quantity')"
        class="control"
    >
        <template x-for="option in fact(line).units" :key="option.id">
            <option :value="String(option.id)" x-text="option.symbol" :selected="String(option.id) === String(line.unit_id)"></option>
        </template>
    </select>
    <p x-show="fact(line).units.length < 2" class="flex min-h-10 items-center" x-text="fact(line).units[0]?.symbol"></p>
</x-line-field>
