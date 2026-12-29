<?php

namespace App\Modules\Logistics\Models;

use App\Core\Approval\Approvable;
use App\Core\Audit\Concerns\RecordsChanges;
use App\Core\Catalog\Models\Vendor;
use App\Core\Documents\Attachable;
use App\Core\Documents\AttachmentKind;
use App\Core\Documents\Concerns\HasAttachments;
use App\Core\Projects\Models\Project;
use App\Models\User;
use App\Modules\Logistics\Database\Factories\TransportOrderFactory;
use App\Modules\Logistics\LogisticsAccess;
use App\Modules\Logistics\PaymentState;
use App\Modules\Logistics\TransportStatus;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One transport for a project, from the request until it is paid. Its amounts are internal prices: check
 * logistics.rates.view before passing them to a screen.
 *
 * @property int $id
 * @property string $number
 * @property int $project_id
 * @property int $transport_type_id
 * @property ?int $vendor_id null for a vehicle of the company, and as long as nobody has chosen
 * @property string $origin
 * @property string $destination
 * @property Carbon $transported_on as planned
 * @property ?string $vehicle_number
 * @property string $responsible_name
 * @property ?string $purchase_order_reference a number to read, not a link to a purchase
 * @property ?string $notes for the driver
 * @property string $estimated_total what was approved
 * @property TransportStatus $status
 * @property ?Carbon $completed_on day on which the costs count
 * @property ?string $actual_total
 * @property ?string $completion_notes
 * @property ?int $completed_by
 * @property int $created_by
 * @property Carbon $created_at
 * @property ?string $paid_total only when loaded with withPaid()
 * @property-read Project $project
 * @property-read TransportType $type
 * @property-read ?Vendor $vendor
 * @property-read User $author
 * @property-read ?User $finisher
 * @property-read Collection<int, TransportLine> $lines
 * @property-read Collection<int, TransportPayment> $payments
 */
#[Fillable([
    'number', 'project_id', 'transport_type_id', 'vendor_id', 'origin', 'destination', 'transported_on', 'vehicle_number', 'responsible_name',
    'purchase_order_reference', 'notes', 'estimated_total', 'status', 'completed_on', 'actual_total', 'completion_notes', 'completed_by', 'created_by',
])]
#[UseFactory(TransportOrderFactory::class)]
class TransportOrder extends Model implements Approvable, Attachable
{
    public const APPROVAL_TYPE = 'transport-order';

    /** @use HasFactory<TransportOrderFactory> */
    use HasAttachments, HasFactory, RecordsChanges;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'transported_on' => 'date',
            'estimated_total' => 'decimal:2',
            'status' => TransportStatus::class,
            'completed_on' => 'date',
            'actual_total' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Project, $this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<TransportType, $this>
     */
    public function type(): BelongsTo
    {
        return $this->belongsTo(TransportType::class, 'transport_type_id');
    }

    /**
     * @return BelongsTo<Vendor, $this>
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function finisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'completed_by');
    }

    /**
     * @return HasMany<TransportLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(TransportLine::class)->orderBy('id');
    }

    /**
     * Also those that were cancelled.
     *
     * @return HasMany<TransportPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(TransportPayment::class);
    }

    /**
     * Adds what was paid in the same query, for lists.
     *
     * @param  Builder<TransportOrder>  $query
     */
    #[Scope]
    protected function withPaid(Builder $query): void
    {
        $query->withSum(['payments as paid_total' => fn (Builder $payments) => $payments->whereNull('cancelled_at')], 'amount');
    }

    /**
     * Completed orders of which a part still has to be paid.
     *
     * @param  Builder<TransportOrder>  $query
     */
    #[Scope]
    protected function unpaidOnly(Builder $query): void
    {
        $query->where('status', TransportStatus::Completed)
            ->whereRaw('actual_total > (SELECT COALESCE(ROUND(SUM(amount), 2), 0) FROM transport_payments WHERE transport_payments.transport_order_id = transport_orders.id AND transport_payments.cancelled_at IS NULL)');
    }

    /**
     * What was paid, less what came back.
     */
    public function paid(): BigDecimal
    {
        $paid = array_key_exists('paid_total', $this->attributes)
            ? $this->attributes['paid_total']
            : $this->payments()->whereNull('cancelled_at')->sum('amount');

        return BigDecimal::of((string) ($paid ?? 0))->toScale(2, RoundingMode::HalfUp);
    }

    /**
     * What the order costs: the approved estimate, until the real quantities are known.
     */
    public function price(): BigDecimal
    {
        return BigDecimal::of($this->actual_total ?? $this->estimated_total);
    }

    /**
     * What may still be paid. Negative when too much was paid.
     */
    public function unpaid(): BigDecimal
    {
        return $this->price()->minus($this->paid());
    }

    /**
     * What may come back: everything as long as nothing was moved, and afterwards only what was too much.
     */
    public function refundable(): BigDecimal
    {
        $refundable = $this->paid()->minus($this->status === TransportStatus::Completed ? $this->price() : '0');

        return $refundable->isPositive() ? $refundable : BigDecimal::zero();
    }

    /**
     * Null before completion, because until then nothing has to be paid.
     */
    public function paymentState(): ?PaymentState
    {
        return match (true) {
            $this->status !== TransportStatus::Completed => $this->status === TransportStatus::Approved && $this->paid()->isPositive() ? PaymentState::Partial : null,
            $this->unpaid()->isNegative() => PaymentState::Overpaid,
            $this->unpaid()->isZero() => PaymentState::Settled,
            $this->paid()->isZero() => PaymentState::Unpaid,
            default => PaymentState::Partial,
        };
    }

    /**
     * Who carries it, in words. A request does not know that yet.
     */
    public function carrier(): string
    {
        return match (true) {
            $this->vendor !== null => $this->vendor->name,
            $this->status === TransportStatus::Requested => 'Belum ditentukan',
            default => 'Kendaraan sendiri',
        };
    }

    /**
     * The planned day is over, but nobody recorded what was moved.
     */
    public function isLate(): bool
    {
        return $this->status === TransportStatus::Approved && $this->transported_on->lt(today());
    }

    public function approvalType(): string
    {
        return self::APPROVAL_TYPE;
    }

    public function approvalLabel(): string
    {
        return "Order angkutan {$this->number}";
    }

    public function approvalUrl(): string
    {
        return route('logistics.orders.show', [$this->loadMissing('project')->project, $this->id], absolute: false);
    }

    public function canBeOpenedBy(User $user): bool
    {
        return $user->can(LogisticsAccess::VIEW, $this->loadMissing('project')->project);
    }

    public function attachmentKinds(): array
    {
        return [
            AttachmentKind::DeliveryNote, AttachmentKind::SitePhoto, AttachmentKind::Receipt, AttachmentKind::PaymentReceipt,
            AttachmentKind::Quotation, AttachmentKind::TaxInvoice, AttachmentKind::Agreement, AttachmentKind::Other,
        ];
    }

    public function attachmentLabel(): string
    {
        return $this->approvalLabel();
    }

    public function attachmentUrl(): string
    {
        return $this->approvalUrl();
    }

    /**
     * Finance attaches the proof of a payment, so approvers may add files as well.
     */
    public function acceptsAttachmentsFrom(User $user): bool
    {
        return $this->status !== TransportStatus::Cancelled
            && app(LogisticsAccess::class)->canComplete($user, $this->loadMissing('project')->project);
    }

    public function keepsAttachments(): bool
    {
        return ! $this->status->isEditable();
    }

    public function auditLabel(): string
    {
        return $this->number;
    }

    public function auditProjectId(): int
    {
        return $this->project_id;
    }

    public function auditVisibleWith(): string
    {
        return LogisticsAccess::SEE_RATES;
    }

    /**
     * @return array<string, array{class-string<Model>, string}>
     */
    protected function auditReferences(): array
    {
        return ['vendor_id' => [Vendor::class, 'name'], 'transport_type_id' => [TransportType::class, 'name']];
    }

    /**
     * Submissions, decisions, completions, and cancellations are recorded as such.
     *
     * @return list<string>
     */
    protected function auditIgnores(): array
    {
        return ['project_id', 'number', 'status', 'completed_on', 'actual_total', 'completion_notes', 'completed_by'];
    }
}
