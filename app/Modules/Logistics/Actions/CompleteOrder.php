<?php

namespace App\Modules\Logistics\Actions;

use App\Core\Costing\CostLabel;
use App\Core\Costing\CostLine;
use App\Core\Costing\CostRecorder;
use App\Core\Settings\Settings;
use App\Core\Support\BusinessRuleViolation;
use App\Core\Support\IndonesianNumber;
use App\Models\User;
use App\Modules\Logistics\LogisticsAccess;
use App\Modules\Logistics\LogisticsModule;
use App\Modules\Logistics\Models\TransportLine;
use App\Modules\Logistics\Models\TransportOrder;
use App\Modules\Logistics\TransportStatus;
use Brick\Math\BigDecimal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Records what was really moved. From then on the order costs the project money, so this is the only
 * place where transport reaches the project costs.
 */
final class CompleteOrder
{
    public const TOLERANCE = 'logistics.volume.tolerance';

    public function __construct(
        private readonly LogisticsAccess $access,
        private readonly CostRecorder $costs,
        private readonly Settings $settings,
    ) {}

    /**
     * @param  array<int, string>  $quantities  what was moved per line, zero when nothing was
     */
    public function handle(User $actor, TransportOrder $order, Carbon $on, array $quantities, ?string $vehicleNumber, ?string $notes): TransportOrder
    {
        return DB::transaction(function () use ($actor, $order, $on, $quantities, $vehicleNumber, $notes): TransportOrder {
            $order = TransportOrder::query()->with('project', 'lines.unit')->lockForUpdate()->findOrFail($order->id);

            if (! $this->access->canComplete($actor, $order->project)) {
                throw new AuthorizationException;
            }

            if ($order->status !== TransportStatus::Approved) {
                throw new BusinessRuleViolation($order->status === TransportStatus::Completed
                    ? 'Volume order ini sudah dicatat orang lain. Muat ulang halaman.'
                    : 'Volume baru bisa dicatat setelah ordernya disetujui.');
            }

            if ($on->isAfter(today())) {
                throw new BusinessRuleViolation('Tanggal ini belum lewat.');
            }

            $total = BigDecimal::zero();

            foreach ($order->lines as $line) {
                $quantity = $quantities[$line->id] ?? throw new BusinessRuleViolation("Isi volume {$line->description} dulu. Tulis 0 bila tidak jadi diangkut.");
                $line->fill(['actual_quantity' => $quantity, 'total' => (string) SaveOrder::price($quantity, (string) $line->rate)]);
                $total = $total->plus((string) $line->total);
            }

            if ($order->lines->every(fn (TransportLine $line): bool => BigDecimal::of((string) $line->actual_quantity)->isZero())) {
                throw new BusinessRuleViolation('Tidak ada yang diangkut. Batalkan saja ordernya.');
            }

            $this->ensureWithinApproval($actor, $order, $total, $notes);
            $order->lines->each->save();
            $order->update([
                'status' => TransportStatus::Completed,
                'completed_on' => $on,
                'actual_total' => (string) $total,
                'vehicle_number' => $vehicleNumber,
                'completion_notes' => $notes,
                'completed_by' => $actor->id,
            ]);
            $this->costs->record($actor, $order->project, LogisticsModule::KEY, $order, $on, array_values($order->lines
                ->map(fn (TransportLine $line): CostLine => new CostLine(CostLabel::of($line->description, $line->unit->symbol), (string) $line->actual_quantity, (string) $line->total))
                ->all()));
            $order->recordAudit('completed', after: ['completed_on' => $on->toDateString(), 'loads' => $this->describe($order), 'actual_total' => $order->actual_total], note: $notes);

            return $order;
        }, attempts: 3);
    }

    /**
     * Takes the recorded quantities back because they were wrong. The costs are reversed, not deleted.
     */
    public function reopen(User $actor, TransportOrder $order, string $reason): void
    {
        DB::transaction(function () use ($actor, $order, $reason): void {
            $order = TransportOrder::query()->with('project', 'lines.unit')->lockForUpdate()->findOrFail($order->id);
            $this->access->ensure($actor, LogisticsAccess::APPROVE, $order->project);

            if ($order->status !== TransportStatus::Completed || $order->completed_on === null) {
                throw new BusinessRuleViolation('Volume order ini belum dicatat, atau sudah dibatalkan orang lain.');
            }

            $before = ['completed_on' => $order->completed_on->toDateString(), 'loads' => $this->describe($order), 'actual_total' => $order->actual_total];
            $this->costs->reverse($actor, $order, $order->completed_on);
            $order->lines->each(fn (TransportLine $line) => $line->update(['actual_quantity' => null, 'total' => null]));
            $order->update(['status' => TransportStatus::Approved, 'completed_on' => null, 'actual_total' => null, 'completion_notes' => null, 'completed_by' => null]);
            $order->recordAudit('reopened', $before, note: $reason);
        }, attempts: 3);
    }

    /**
     * Small differences are normal on site. A large one costs more than was approved, so an approver decides.
     */
    private function ensureWithinApproval(User $actor, TransportOrder $order, BigDecimal $total, ?string $notes): void
    {
        $approved = BigDecimal::of($order->estimated_total);

        if ($total->isLessThanOrEqualTo($approved)) {
            return;
        }

        $tolerance = (string) $this->settings->get(self::TOLERANCE, $order->project);
        $limit = $approved->multipliedBy(BigDecimal::of($tolerance)->plus(100))->dividedByExact(100);

        if ($total->isGreaterThan($limit) && ! $this->access->holds($actor, LogisticsAccess::APPROVE, $order->project)) {
            throw new BusinessRuleViolation('Volumenya lebih dari '.IndonesianNumber::format($tolerance).'% di atas yang disetujui. Minta penyetuju angkutan yang mencatatnya.');
        }

        if (blank($notes)) {
            throw new BusinessRuleViolation('Volumenya melebihi yang disetujui. Tulis alasannya di keterangan.');
        }
    }

    /**
     * @return list<string>
     */
    private function describe(TransportOrder $order): array
    {
        return array_values($order->lines
            ->map(fn (TransportLine $line): string => "{$line->description}: ".IndonesianNumber::format((string) $line->actual_quantity)." {$line->unit->symbol}")
            ->all());
    }
}
