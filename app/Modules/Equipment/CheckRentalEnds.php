<?php

namespace App\Modules\Equipment;

use App\Core\Access\PermissionHolders;
use App\Core\Notifications\UserNotice;
use App\Core\Settings\Settings;
use App\Core\System\NightlyCheck;
use App\Modules\Equipment\Models\EquipmentRental;
use Illuminate\Support\Facades\Notification;

/**
 * Reminds people that a rental is about to end, once for every end date. Equipment that stays too long
 * keeps costing money, and equipment that leaves too early stops the work.
 */
final class CheckRentalEnds implements NightlyCheck
{
    public function __construct(private readonly Settings $settings, private readonly PermissionHolders $holders) {}

    public function run(): ?UserNotice
    {
        $rentals = EquipmentRental::query()
            ->where('status', RentalStatus::Running)
            ->whereNull('reminded_on')
            ->with('project')
            ->orderBy('id')
            ->get();

        foreach ($rentals as $rental) {
            $days = (int) $this->settings->get('equipment.rental.reminder_days', $rental->project);

            if ($rental->ends_on->copy()->subDays($days)->isAfter(today())) {
                continue;
            }

            $rental->updateQuietly(['reminded_on' => today()]);
            $people = $this->holders->of(EquipmentAccess::MANAGE_RENTALS, $rental->project)
                ->merge($this->holders->of(EquipmentAccess::MANAGE, $rental->project)->filter->can(EquipmentAccess::VIEW_RENTALS, $rental->project));

            Notification::send($people, new UserNotice(
                "Sewa alat {$rental->number} berakhir {$rental->ends_on->translatedFormat('j F Y')}",
                "Siapkan pengembalian alatnya, atau minta perpanjangan sebelum tanggal itu. Proyek {$rental->project->name}.",
                $rental->approvalUrl(),
            ));
        }

        return null;
    }
}
