<?php

namespace App\Core\Approval;

enum ApprovalStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Withdrawn = 'withdrawn';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Menunggu persetujuan',
            self::Approved => 'Disetujui',
            self::Rejected => 'Ditolak',
            self::Withdrawn => 'Ditarik',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'wait',
            self::Approved => 'good',
            self::Rejected => 'bad',
            self::Withdrawn => 'flat',
        };
    }
}
