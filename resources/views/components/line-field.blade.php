@props(['label', 'field', 'fieldClass' => '', 'note' => null, 'isFirst' => false])

{{-- One field of a row inside x-line-items. "note" is an Alpine expression that is shown when there is no error. --}}
<div class="grid content-start gap-1 {{ $fieldClass }}">
    <label :for="`line-${index}-{{ $field }}`" class="text-sm text-muted" style="font-weight: 560">{{ $label }}</label>
    @if ($slot->isEmpty())
        <input
            type="text"
            :id="`line-${index}-{{ $field }}`"
            x-model="line.{{ $field }}"
            x-on:input="clearError(index, '{{ $field }}')"
            :aria-invalid="error(index, '{{ $field }}') ? 'true' : null"
            :aria-describedby="`line-${index}-{{ $field }}-note`"
            @if ($isFirst) data-first @endif
            {{ $attributes->merge(['autocomplete' => 'off'])->class('control') }}
        >
    @else
        {{ $slot }}
    @endif
    <div :id="`line-${index}-{{ $field }}-note`" class="text-sm">
        <p x-show="error(index, '{{ $field }}')" x-text="error(index, '{{ $field }}')" class="text-bad" style="font-weight: 560"></p>
        @if ($note)
            <p x-show="!error(index, '{{ $field }}') && ({{ $note }})" x-text="{{ $note }}" class="text-muted"></p>
        @endif
    </div>
</div>
