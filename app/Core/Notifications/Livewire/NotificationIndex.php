<?php

namespace App\Core\Notifications\Livewire;

use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class NotificationIndex extends Component
{
    use WithPagination;

    /**
     * Mark a message as read and open the page it is about.
     */
    public function open(string $id): void
    {
        $notification = auth()->user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        $this->redirect($notification->data['path']);
    }

    public function markAllAsRead(): void
    {
        auth()->user()->unreadNotifications()->update(['read_at' => now()]);

        session()->flash('toast', 'Semua notifikasi ditandai sudah dibaca.');
        $this->redirectRoute('notifications.index');
    }

    public function render(): View
    {
        return view('notifications.index', [
            'notifications' => auth()->user()->notifications()->paginate(20),
            'hasUnread' => auth()->user()->unreadNotifications()->exists(),
        ])->title('Notifikasi');
    }
}
