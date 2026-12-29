<?php

namespace App\Modules\Logistics;

use App\Core\Access\AccessControl;
use App\Core\Projects\Models\Project;
use App\Models\User;
use App\Modules\Logistics\Models\TransportOrder;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Who may do what with transport. Rates have their own permission, because the logistics officer knows
 * what a truck costs without knowing any other internal price.
 */
final class LogisticsAccess
{
    public const VIEW = 'logistics.view';

    public const MANAGE = 'logistics.manage';

    public const APPROVE = 'logistics.approve';

    public const EXPORT = 'logistics.export';

    public const SEE_RATES = 'logistics.rates.view';

    public function __construct(private readonly AccessControl $access) {}

    public function holds(User $user, string $permission, Project $project): bool
    {
        return $this->access->allows($user, $permission, $project);
    }

    public function ensure(User $user, string $permission, Project $project): void
    {
        if (! $this->holds($user, $permission, $project)) {
            throw new AuthorizationException;
        }
    }

    /**
     * Someone who cannot see rates changes only a request in which nobody has entered them yet.
     */
    public function canEdit(User $user, TransportOrder $order, Project $project): bool
    {
        return $order->status->isEditable()
            && $this->holds($user, self::MANAGE, $project)
            && ($order->status === TransportStatus::Requested || $this->holds($user, self::SEE_RATES, $project));
    }

    /**
     * People in the field count what was moved. An approver may do it as well, and is needed when it is
     * far more than what was approved.
     */
    public function canComplete(User $user, Project $project): bool
    {
        return $this->holds($user, self::MANAGE, $project) || $this->holds($user, self::APPROVE, $project);
    }

    /**
     * Whoever arranges transport and whoever approves it may record payments, as long as they see the rates.
     */
    public function canPay(User $user, Project $project): bool
    {
        return $this->holds($user, self::SEE_RATES, $project) && $this->canComplete($user, $project);
    }

    /**
     * The driver needs a paper too. Without rates, people in the field may print it.
     */
    public function canPrint(User $user, Project $project): bool
    {
        return $this->holds($user, self::EXPORT, $project) || $this->holds($user, self::MANAGE, $project);
    }

    public function canPrintRates(User $user, Project $project): bool
    {
        return $this->holds($user, self::EXPORT, $project) && $this->holds($user, self::SEE_RATES, $project);
    }
}
