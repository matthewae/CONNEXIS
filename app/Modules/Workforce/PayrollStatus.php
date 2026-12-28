<?php

namespace App\Modules\Workforce;

use App\Core\Approval\ApprovalStatus;

enum PayrollStatus: string
{
    /** The wages are calculated again whenever the page opens, so they follow the attendance. */
    case Draft = 'draft';
    case Pending = 'pending';
    case Rejected = 'rejected';
    case Approved = 'approved';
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
            self::Approved => 'Disetujui',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'wait',
            self::Approved => 'good',
            self::Rejected => 'bad',
            self::Draft, self::Cancelled => 'flat',
        };
    }

    /**
     * Whether the payslips are only a calculation that may still change.
     */
    public function isEditable(): bool
    {
        return $this === self::Draft || $this === self::Rejected;
    }

    /**
     * Whether attendance, overtime, and cash advances are taken by the payslips of this period.
     */
    public function isLocked(): bool
    {
        return $this === self::Pending || $this === self::Approved;
    }
}
