@props(['toggle'])

{{-- "toggle" is a call on $wire. Afterwards the switch shows the state the server rendered, also when the change was refused. --}}
<input
    type="checkbox"
    role="switch"
    x-on:change="$wire.{{ $toggle }}.catch(() => {}).then(() => $el.checked = $el.defaultChecked)"
    {{ $attributes->class('switch') }}
>
