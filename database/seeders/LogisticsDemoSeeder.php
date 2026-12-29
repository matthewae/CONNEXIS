<?php

namespace Database\Seeders;

use App\Core\Approval\Actions\DecideApproval;
use App\Core\Approval\Models\ApprovalRequest;
use App\Core\Catalog\Models\Unit;
use App\Core\Catalog\Models\Vendor;
use App\Core\Projects\Models\Project;
use App\Core\Support\BusinessRuleViolation;
use App\Models\User;
use App\Modules\Logistics\Actions\CompleteOrder;
use App\Modules\Logistics\Actions\SaveOrder;
use App\Modules\Logistics\Actions\SettleOrder;
use App\Modules\Logistics\Models\TransportLine;
use App\Modules\Logistics\Models\TransportOrder;
use App\Modules\Logistics\Models\TransportType;
use App\Modules\Logistics\PaymentMethod;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Sample transport in every stage. Everything goes through the same actions as on the screen, on the day
 * on which it would have been recorded.
 */
class LogisticsDemoSeeder extends Seeder
{
    private const SITE = 'Ruko Taman Sari, gerbang belakang';

    private Project $project;

    private User $officer;

    private User $supervisor;

    private User $manager;

    private User $finance;

    public function run(): void
    {
        if (TransportOrder::query()->exists()) {
            return;
        }

        $this->project = Project::query()->where('code', 'RUKO-TS')->firstOrFail();
        $this->officer = $this->user('logistik');
        $this->supervisor = $this->user('pengawas');
        $this->manager = $this->user('manajer');
        $this->finance = $this->user('keuangan');

        try {
            DB::transaction(function (): void {
                $this->finishedAndPaid();
                $this->finishedAndPartlyPaid();
                $this->finishedWithOwnVehicle();
                $this->waitingWork();
            });
        } catch (BusinessRuleViolation $e) {
            $this->command->warn("Contoh angkutan dilewati: {$e->getMessage()}");
        } finally {
            Carbon::setTestNow();
        }
    }

    /**
     * An advance, fewer trips than planned, and the rest.
     */
    private function finishedAndPaid(): void
    {
        $this->on(13);
        $order = $this->order('Buang tanah', self::SITE, 'Lahan urug Jatiasih', 1, [['Tanah galian pondasi', 'rit', '20', '425000']]);
        $this->approve($order);
        app(SettleOrder::class)->pay($this->finance, $order, '4000000', today(), PaymentMethod::Transfer, 'Uang muka');

        $this->on(12);
        $this->complete($order, 'B 9123 KLM, B 9456 KLM', '18');

        $this->on(10);
        app(SettleOrder::class)->pay($this->finance, $order, '3650000', today(), PaymentMethod::Transfer, 'Pelunasan 18 rit');
    }

    /**
     * Loads that are counted in different ways, and slightly more than planned.
     */
    private function finishedAndPartlyPaid(): void
    {
        $this->on(8);
        $order = $this->order('Angkut material', 'Gudang TB Contoh Jaya', self::SITE, 1, [['Besi beton', 'ton', '6', '175000'], ['Pasir cor', 'm³', '14', '65000']]);
        $this->approve($order);

        $this->on(7);
        $this->complete($order, 'B 9789 KLM', '6', '15');
        app(SettleOrder::class)->pay($this->officer, $order, '1000000', today(), PaymentMethod::Cash, null);
    }

    private function finishedWithOwnVehicle(): void
    {
        $this->on(5);
        $order = $this->order('Angkut alat', 'Gudang perusahaan', self::SITE, 0, [['Molen dan stamper', 'rit', '1', '350000']], hasVendor: false);
        $this->approve($order);
        $this->complete($order, 'B 1234 CNX', '1');
    }

    /**
     * Something to do for everyone: a quantity to record, an order to approve, and a request without rates.
     */
    private function waitingWork(): void
    {
        $this->on(2);
        $this->approve($this->order('Buang puing', self::SITE, 'TPS Contoh', 1, [['Puing bobokan', 'rit', '4', '375000']]));

        $this->on(1);
        $this->order('Angkut material', 'Gudang TB Contoh Jaya', self::SITE, 3, [['Bata ringan', 'm³', '24', '55000']]);

        $this->on(0);
        app(SaveOrder::class)->handle($this->supervisor, $this->project, null, $this->facts('Buang tanah', self::SITE, 'Lahan urug Jatiasih', 2, null), [
            ['description' => 'Tanah galian septic tank', 'unit_id' => $this->unit('rit'), 'quantity' => '6', 'rate' => null],
        ]);
    }

    /**
     * @param  non-empty-list<array{string, string, string, string}>  $loads  description, unit, quantity, and rate
     */
    private function order(string $type, string $from, string $to, int $inDays, array $loads, bool $hasVendor = true): TransportOrder
    {
        $vendor = $hasVendor ? Vendor::query()->where('name', 'Contoh Trans')->firstOrFail()->id : null;

        return app(SaveOrder::class)->handle($this->officer, $this->project, null, $this->facts($type, $from, $to, $inDays, $vendor), array_map(
            fn (array $load): array => ['description' => $load[0], 'unit_id' => $this->unit($load[1]), 'quantity' => $load[2], 'rate' => $load[3]],
            $loads,
        ), submit: true);
    }

    /**
     * @return array{transport_type_id: int, vendor_id: ?int, origin: string, destination: string, transported_on: Carbon, vehicle_number: ?string, responsible_name: string, purchase_order_reference: ?string, notes: ?string}
     */
    private function facts(string $type, string $from, string $to, int $inDays, ?int $vendor): array
    {
        return [
            'transport_type_id' => TransportType::query()->where('name', $type)->firstOrFail()->id,
            'vendor_id' => $vendor,
            'origin' => $from,
            'destination' => $to,
            'transported_on' => today()->addDays($inDays),
            'vehicle_number' => null,
            'responsible_name' => $this->supervisor->name,
            'purchase_order_reference' => null,
            'notes' => 'Lapor ke pos jaga sebelum masuk.',
        ];
    }

    private function complete(TransportOrder $order, string $vehicle, string ...$quantities): void
    {
        $lines = $order->lines()->get()->map(fn (TransportLine $line): int => $line->id)->all();

        app(CompleteOrder::class)->handle($this->supervisor, $order, today(), array_combine($lines, $quantities), $vehicle, 'Sesuai surat jalan.');
        $order->refresh();
    }

    private function approve(TransportOrder $order): void
    {
        $request = ApprovalRequest::query()->whereMorphedTo('approvable', $order)->latest('id')->firstOrFail();

        foreach ([$this->manager, $this->finance] as $index => $approver) {
            if ($index < count($request->steps)) {
                app(DecideApproval::class)->approve($approver, $request->id, $index + 1);
            }
        }

        $order->refresh();
    }

    private function unit(string $symbol): int
    {
        return Unit::query()->where('symbol', $symbol)->firstOrFail()->id;
    }

    private function on(int $daysAgo): void
    {
        Carbon::setTestNow();
        Carbon::setTestNow(today()->subDays($daysAgo)->setTime(16, 45));
    }

    private function user(string $name): User
    {
        return User::query()->where('email', "{$name}@connexis.test")->firstOrFail();
    }
}
