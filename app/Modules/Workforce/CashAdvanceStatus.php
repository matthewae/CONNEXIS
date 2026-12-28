<?php

namespace App\Modules\Workforce;

use App\Core\Approval\ApprovalStatus;

enum CashAdvanceStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Rejected = 'rejected';
    case Approved = 'approved';
    case Paid = 'paid';
    case Cancelled = 'cancelled';

    public static function fromApproval(ApprovalStatus $decision): self
    {
        return match ($decision) {
            ApprovalStatus::Pending => self::Pending,
            ApprovalStatus::Approved => self::Approved,
            ApprovalStatus::Rejected => self::Rejected,
            ApprovalStatus::Withdrawn => self::Draft,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Belum diajukan',
            self::Pending => 'Menunggu persetujuan',
            self::Rejected => 'Ditolak',
            self::Approved => 'Siap dibayar',
            self::Paid => 'Belum lunas',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending, self::Approved => 'wait',
            self::Rejected => 'bad',
            self::Draft, self::Paid, self::Cancelled => 'flat',
        };
    }

    /**
     * Whether the amount and the reason may still change.
     */
    public function isEditable(): bool
    {
        return $this === self::Draft || $this === self::Rejected;
    }
}
