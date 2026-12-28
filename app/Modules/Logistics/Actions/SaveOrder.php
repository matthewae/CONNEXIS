<?php

namespace App\Modules\Logistics\Actions;

use App\Core\Access\PermissionHolders;
use App\Core\Catalog\Models\Vendor;
use App\Core\Notifications\UserNotice;
use App\Core\Numbering\DocumentNumberer;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Core\Support\IndonesianNumber;
use App\Models\User;
use App\Modules\Logistics\LogisticsAccess;
use App\Modules\Logistics\Models\TransportLine;
use App\Modules\Logistics\Models\TransportOrder;
use App\Modules\Logistics\Models\TransportType;
use App\Modules\Logistics\TransportStatus;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Stores an order, or corrects one that has not been submitted or was rejected. Someone who cannot see
 * rates asks for transport this way: what, where, and when. Whoever knows the rates completes it.
 */
final class SaveOrder
{
    public const NUMBER_CODE = 'ANGKUT';

    /** Far above any real transport, and well inside the columns of the database. */
    private const LARGEST_TOTAL = '9999999999999';

    public function __construct(
        private readonly LogisticsAccess $access,
        private readonly DocumentNumberer $numberer,
        private readonly ChangeOrder $change,
        private readonly PermissionHolders $holders,
    ) {}

    /**
     * @param  array{transport_type_id: int, vendor_id: ?int, origin: string, destination: string, transported_on: Carbon, vehicle_number: ?string, responsible_name: string, purchase_order_reference: ?string, notes: ?string}  $data  a vendor of someone who cannot see rates is ignored
     * @param  non-empty-list<array{description: string, unit_id: int, quantity: string, rate: ?string}>  $lines
     * @param  bool  $submit  also ask for approval; when that fails, nothing is stored
     */
    public function handle(User $actor, Project $project, ?TransportOrder $order, array $data, array $lines, bool $submit = false): TransportOrder
    {
        $this->access->ensure($actor, LogisticsAccess::MANAGE, $project);
        $knowsRates = $this->access->holds($actor, LogisticsAccess::SEE_RATES, $project);

        if (! $project->status->isOpen()) {
            throw new BusinessRuleViolation('Proyek ini sudah selesai atau dibatalkan, jadi tidak menerima angkutan baru.');
        }

        if ($knowsRates && in_array(null, array_column($lines, 'rate'), true)) {
            throw new BusinessRuleViolation('Isi tarif setiap muatan dulu.');
        }

        $isNew = $order === null;
        $order = DB::transaction(function () use ($actor, $project, $order, $data, $lines, $submit, $knowsRates): TransportOrder {
            if ($order !== null) {
                $order = TransportOrder::query()->whereBelongsTo($project)->lockForUpdate()->findOrFail($order->id);

                if (! $order->status->isEditable()) {
                    throw new BusinessRuleViolation('Order ini sudah diajukan, jadi tidak bisa diubah. Tarik pengajuannya dulu.');
                }

                if (! $this->access->canEdit($actor, $order, $project)) {
                    throw new AuthorizationException;
                }
            }

            $this->ensureChoicesAreActive($order, $data);
            $order ??= new TransportOrder([
                'number' => $this->numberer->next(self::NUMBER_CODE, $project, today()),
                'project_id' => $project->id,
                'created_by' => $actor->id,
                'status' => TransportStatus::Requested,
            ]);

            if ($knowsRates && $order->status === TransportStatus::Requested) {
                $order->status = TransportStatus::Draft;
            }

            $this->write($order, $knowsRates ? $data : [...$data, 'vendor_id' => null], $knowsRates ? $lines : array_map(fn (array $line): array => [...$line, 'rate' => null], $lines));

            if ($submit) {
                $this->change->submit($actor, $order);
                $order->refresh();
            }

            return $order;
        }, attempts: 3);

        if ($isNew && $order->status === TransportStatus::Requested) {
            $this->askForRates($order);
        }

        return $order;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function ensureChoicesAreActive(?TransportOrder $order, array $data): void
    {
        if ($order?->transport_type_id !== $data['transport_type_id'] && ! TransportType::query()->whereKey($data['transport_type_id'])->where('is_active', true)->exists()) {
            throw new BusinessRuleViolation('Jenis angkutan ini tidak aktif. Pilih jenis lain.');
        }

        if ($data['vendor_id'] !== null && $order?->vendor_id !== $data['vendor_id'] && ! Vendor::query()->whereKey($data['vendor_id'])->where('is_active', true)->exists()) {
            throw new BusinessRuleViolation('Vendor ini tidak aktif. Pilih vendor lain.');
        }
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  non-empty-list<array{description: string, unit_id: int, quantity: string, rate: ?string}>  $lines
     */
    private function write(TransportOrder $order, array $data, array $lines): void
    {
        $estimate = BigDecimal::zero();

        foreach ($lines as $line) {
            $estimate = $estimate->plus(self::price($line['quantity'], $line['rate'] ?? '0'));
        }

        if ($estimate->isGreaterThan(self::LARGEST_TOTAL)) {
            throw new BusinessRuleViolation('Nilai angkutannya terlalu besar. Periksa lagi volume dan tarifnya.');
        }

        $isNew = ! $order->exists;
        $order->fill([...$data, 'estimated_total' => (string) $estimate->toScale(2)])->save();
        $before = $this->describe($order);
        $order->lines()->delete();

        foreach ($lines as $line) {
            $order->lines()->create(['description' => $line['description'], 'unit_id' => $line['unit_id'], 'planned_quantity' => $line['quantity'], 'rate' => $line['rate']]);
        }

        $after = $this->describe($order);

        if (! $isNew && $before !== $after) {
            $order->recordAudit('updated', ['loads' => $before], ['loads' => $after]);
        }
    }

    /**
     * What a quantity costs, in whole cents.
     */
    public static function price(string $quantity, string $rate): BigDecimal
    {
        return BigDecimal::of($quantity)->multipliedBy($rate)->toScale(2, RoundingMode::HalfUp);
    }

    private function askForRates(TransportOrder $order): void
    {
        $project = $order->loadMissing('project')->project;
        $people = $this->holders->of(LogisticsAccess::MANAGE, $project)->filter->can(LogisticsAccess::SEE_RATES, $project);

        Notification::send($people, new UserNotice(
            "Permintaan angkutan {$order->number} menunggu tarif",
            "{$order->loadMissing('author')->author->name} meminta angkutan untuk {$order->transported_on->translatedFormat('j F Y')}. Isi pelaksana dan tarifnya, lalu ajukan. Proyek {$project->name}.",
            $order->approvalUrl(),
        ));
    }

    /**
     * @return list<string>
     */
    private function describe(TransportOrder $order): array
    {
        return array_values($order->lines()->with('unit')->get()
            ->map(fn (TransportLine $line): string => "{$line->description}: ".IndonesianNumber::format($line->planned_quantity)." {$line->unit->symbol}".($line->rate === null ? '' : ' x '.IndonesianNumber::rupiah($line->rate)))
            ->all());
    }
}
