<?php

namespace App\Modules\Workforce\Models;

use App\Core\Approval\Approvable;
use App\Core\Documents\Attachable;
use App\Core\Documents\AttachmentKind;
use App\Core\Documents\Concerns\HasAttachments;
use App\Core\Projects\Models\Project;
use App\Core\Support\IndonesianNumber;
use App\Models\User;
use App\Modules\Workforce\CashAdvanceStatus;
use App\Modules\Workforce\WorkerAccess;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Wages that a worker receives early. What is still to be repaid is always counted from the
 * repayments and never stored.
 *
 * @property int $id
 * @property string $number
 * @property int $project_id the project that pays it. Any project may deduct it.
 * @property int $worker_id
 * @property string $amount
 * @property string $purpose
 * @property Carbon $requested_on
 * @property Carbon $pay_on the first payday from the request on
 * @property CashAdvanceStatus $status
 * @property ?Carbon $paid_on
 * @property ?int $paid_by
 * @property int $created_by
 * @property-read Project $project
 * @property-read Worker $worker
 * @property-read User $author
 * @property-read ?User $payer
 * @property-read Collection<int, CashAdvanceRepayment> $repayments
 */
#[Fillable(['number', 'project_id', 'worker_id', 'amount', 'purpose', 'requested_on', 'pay_on', 'status', 'paid_on', 'paid_by', 'created_by'])]
class CashAdvance extends Model implements Approvable, Attachable
{
    use HasAttachments;

    public const APPROVAL_TYPE = 'cash_advance';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'requested_on' => 'date',
            'pay_on' => 'date',
            'paid_on' => 'date',
            'status' => CashAdvanceStatus::class,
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
     * @return BelongsTo<Worker, $this>
     */
    public function worker(): BelongsTo
    {
        return $this->belongsTo(Worker::class);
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
    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    /**
     * Also those that were cancelled.
     *
     * @return HasMany<CashAdvanceRepayment, $this>
     */
    public function repayments(): HasMany
    {
        return $this->hasMany(CashAdvanceRepayment::class);
    }

    /**
     * Adds what was repaid in the same query, for lists.
     *
     * @param  Builder<CashAdvance>  $query
     */
    #[Scope]
    protected function withRepaid(Builder $query): void
    {
        $query->withSum(['repayments as repaid_total' => fn (Builder $query) => $query->whereNull('cancelled_at')], 'amount');
    }

    public function repaid(): BigDecimal
    {
        $sum = array_key_exists('repaid_total', $this->attributes)
            ? $this->attributes['repaid_total']
            : $this->repayments()->whereNull('cancelled_at')->sum('amount');

        return BigDecimal::of((string) ($sum ?? 0))->toScale(2, RoundingMode::HalfUp);
    }

    /**
     * Nothing is owed before the money is handed over.
     */
    public function outstanding(): BigDecimal
    {
        return $this->status === CashAdvanceStatus::Paid ? BigDecimal::of($this->amount)->minus($this->repaid()) : BigDecimal::zero();
    }

    public function isSettled(): bool
    {
        return $this->status === CashAdvanceStatus::Paid && $this->outstanding()->isZero();
    }

    public function statusLabel(): string
    {
        return $this->isSettled() ? 'Lunas' : $this->status->label();
    }

    public function statusTone(): string
    {
        return $this->isSettled() ? 'good' : $this->status->tone();
    }

    public function approvalType(): string
    {
        return self::APPROVAL_TYPE;
    }

    public function approvalLabel(): string
    {
        return "Kasbon {$this->loadMissing('worker')->worker->name}, ".IndonesianNumber::rupiah($this->amount);
    }

    public function approvalUrl(): string
    {
        return route('workforce.cash-advances.show', [$this->loadMissing('project')->project, $this->id], absolute: false);
    }

    public function canBeOpenedBy(User $user): bool
    {
        return $user->can(WorkerAccess::SEE_WAGES, $this->loadMissing('project')->project);
    }

    public function auditVisibleWith(): string
    {
        return WorkerAccess::SEE_WAGES;
    }

    public function attachmentKinds(): array
    {
        return [AttachmentKind::PaymentReceipt, AttachmentKind::Other];
    }

    public function attachmentLabel(): string
    {
        return "Kasbon {$this->number}";
    }

    public function attachmentUrl(): string
    {
        return $this->approvalUrl();
    }

    public function acceptsAttachmentsFrom(User $user): bool
    {
        return $this->status !== CashAdvanceStatus::Cancelled && $user->canAny([WorkerAccess::SET_WAGES, WorkerAccess::APPROVE_WAGES], $this->loadMissing('project')->project);
    }

    public function keepsAttachments(): bool
    {
        return ! $this->status->isEditable();
    }
}
