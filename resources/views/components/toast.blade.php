{{-- Popover keeps the message above open dialogs. --}}
<div
    wire:ignore
    popover="manual"
    role="status"
    x-data="{
        message: @js(session('toast', '')),
        type: 'success',
        timer: null,
        show(message, type = 'success') {
            this.message = message;
            this.type = type;
            if ($el.matches(':popover-open')) $el.hidePopover();
            $el.showPopover();
            clearTimeout(this.timer);
            this.timer = setTimeout(() => $el.hidePopover(), type === 'error' ? 8000 : 4000);
        },
    }"
    x-init="message && show(message)"
    x-on:toast.window="show($event.detail.message, $event.detail.type)"
    :class="type === 'error' ? 'bg-bad-ink' : 'bg-petrol-950'"
    class="fixed inset-auto bottom-6 left-1/2 m-0 w-max max-w-[calc(100vw-28px)] -translate-x-1/2 rounded-control border-0 px-4 py-2.5 text-white max-desk:bottom-24"
    style="font-weight: 560"
><span x-text="message"></span></div>
