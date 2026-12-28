<?php

namespace App\Modules\Workforce;

use App\Core\Approval\ApprovalStatus;

enum OvertimeStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Rejected = 'rejected';
    case Approved = 'approved';
    case Completed = 'completed';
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
            self::Approved => 'Disetujui, jam belum diisi',
            self::Completed => 'Selesai',
            self::Cancelled => 'Dibatalkan',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'wait',
            self::Approved, self::Completed => 'good',
            self::Rejected => 'bad',
            self::Draft, self::Cancelled => 'flat',
        };
    }

    /**
     * Whether the people and the plan may still change.
     */
    public function isEditable(): bool
    {
        return $this === self::Draft || $this === self::Rejected;
    }

    /**
     * Whether the hours that people really worked may be recorded.
     */
    public function takesHours(): bool
    {
        return $this === self::Approved || $this === self::Completed;
    }
}
