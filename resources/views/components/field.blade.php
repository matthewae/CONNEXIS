@props(['label', 'name', 'hint' => null, 'optional' => false, 'bag' => 'default', 'bare' => false])

{{-- The control inside the slot uses id="{name}" and aria-describedby="{name}-note". --}}
<div {{ $attributes->class('grid content-start gap-1') }}>
    <label for="{{ $name }}" class="text-sm text-muted" style="font-weight: 560">
        {{ $label }}
        @if ($optional)
            <span class="font-normal">(boleh kosong)</span>
        @endif
    </label>

    {{ $slot }}

    @unless ($bare)
        <div id="{{ $name }}-note" class="text-sm">
            @if ($errors->getBag($bag)->has($name))
                <p class="text-bad" style="font-weight: 560">{{ $errors->getBag($bag)->first($name) }}</p>
            @elseif ($hint)
                <p class="text-muted">{{ $hint }}</p>
            @endif
        </div>
    @endunless
</div>
