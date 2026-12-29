<?php

namespace App\Core\Navigation;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

final class NavigationComposer
{
    public function __construct(private readonly Navigation $navigation) {}

    public function compose(View $view): void
    {
        $user = Auth::user();

        if (! $user instanceof User) {
            return;
        }

        $project = $this->navigation->currentProject($user)?->loadMissing('folder');
        $companyLinks = $this->navigation->companyLinks($user);

        $view->with([
            'navUser' => $user,
            'navProject' => $project,
            'navProjects' => $this->navigation->switcherProjects($user),
            'projectLinks' => $project === null ? [] : $this->navigation->projectLinks($user, $project),
            'companyLinks' => $companyLinks,
            'unreadCount' => array_sum(array_column($companyLinks, 'unread')),
        ]);
    }
}
