<?php

namespace App\Modules\Workforce\Models;

use App\Core\Approval\Approvable;
use App\Core\Documents\Attachable;
use App\Core\Documents\AttachmentKind;
use App\Core\Documents\Concerns\HasAttachments;
use App\Core\Projects\Models\Project;
use App\Models\User;
use App\Modules\Workforce\PayrollStatus;
use App\Modules\Workforce\WorkerAccess;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The wages of one week in one project. Someone who worked on two projects gets a payslip from each,
 * so every project approves and carries only its own cost.
 *
 * @property int $id
 * @property string $number
 * @property int $project_id
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property Carbon $pay_on
 * @property PayrollStatus $status
 * @property int $created_by
 * @property-read Project $project
 * @property-read User $author
 * @property-read Collection<int, Payslip> $payslips
 * @property-read Collection<int, PayrollAdjustment> $adjustments
 */
#[Fillable(['number', 'project_id', 'starts_on', 'ends_on', 'pay_on', 'status', 'created_by'])]
class PayrollPeriod extends Model implements Approvable, Attachable
{
    use HasAttachments;

    public const APPROVAL_TYPE = 'payroll_period';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'pay_on' => 'date',
            'status' => PayrollStatus::class,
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
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Empty until the period is submitted. Ask Payslips, which calculates them until then.
     *
     * @return HasMany<Payslip, $this>
     */
    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    /**
     * @return HasMany<PayrollAdjustment, $this>
     */
    public function adjustments(): HasMany
    {
        return $this->hasMany(PayrollAdjustment::class);
    }

    /**
     * Adds up the stored payslips in the same query, for lists.
     *
     * @param  Builder<PayrollPeriod>  $query
     */
    #[Scope]
    protected function withTotals(Builder $query): void
    {
        $query->withCount(['payslips', 'payslips as unpaid_count' => fn (Builder $query) => $query->whereNull('paid_on')])
            ->withSum('payslips as cash_advance_total', 'cash_advance_deduction')
            ->withSum('payslips as net_total', 'net_pay');
    }

    /**
     * Payslips of an approved period that wait for the money.
     */
    public function unpaidCount(): int
    {
        return match (true) {
            $this->status !== PayrollStatus::Approved => 0,
            array_key_exists('unpaid_count', $this->attributes) => (int) $this->attributes['unpaid_count'],
            default => $this->payslips()->whereNull('paid_on')->count(),
        };
    }

    public function statusLabel(): string
    {
        return match (true) {
            $this->status !== PayrollStatus::Approved => $this->status->label(),
            $this->unpaidCount() > 0 => 'Siap dibayar',
            default => 'Sudah dibayar',
        };
    }

    public function statusTone(): string
    {
        return $this->unpaidCount() > 0 ? 'wait' : $this->status->tone();
    }

    /**
     * For example "20 sampai 26 Des 2026".
     */
    public function label(): string
    {
        $from = match (true) {
            $this->starts_on->isSameMonth($this->ends_on) => $this->starts_on->translatedFormat('j'),
            $this->starts_on->isSameYear($this->ends_on) => $this->starts_on->translatedFormat('j M'),
            default => $this->starts_on->translatedFormat('j M Y'),
        };

        return "{$from} sampai {$this->ends_on->translatedFormat('j M Y')}";
    }

    public function approvalType(): string
    {
        return self::APPROVAL_TYPE;
    }

    public function approvalLabel(): string
    {
        return "Upah mingguan {$this->label()}";
    }

    public function approvalUrl(): string
    {
        return route('workforce.payroll.show', [$this->loadMissing('project')->project, $this->id], absolute: false);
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
        return "Upah {$this->number}";
    }

    public function attachmentUrl(): string
    {
        return $this->approvalUrl();
    }

    public function acceptsAttachmentsFrom(User $user): bool
    {
        return $this->status !== PayrollStatus::Cancelled && $user->canAny([WorkerAccess::SET_WAGES, WorkerAccess::APPROVE_WAGES], $this->loadMissing('project')->project);
    }

    public function keepsAttachments(): bool
    {
        return ! $this->status->isEditable();
    }
}
