<?php

namespace App\Core\Documents;

enum DocumentStatus: string
{
    case Draft = 'draft';
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Voided = 'voided';

    /** Belongs to a transaction, which has an approval of its own. */
    case Attached = 'attached';

    /** Made by the application for a client. It is replaced by a revision, never changed. */
    case Issued = 'issued';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Belum diajukan',
            self::Pending => 'Menunggu persetujuan',
            self::Approved => 'Disetujui',
            self::Rejected => 'Ditolak',
            self::Voided => 'Dibatalkan',
            self::Attached => 'Lampiran transaksi',
            self::Issued => 'Diterbitkan',
        };
    }

    public function tone(): string
    {
        return match ($this) {
            self::Pending => 'wait',
            self::Approved, self::Issued => 'good',
            self::Rejected => 'bad',
            self::Draft, self::Voided, self::Attached => 'flat',
        };
    }

    /**
     * Whether the details may still be corrected and the document submitted.
     */
    public function isOpen(): bool
    {
        return $this === self::Draft || $this === self::Rejected;
    }

    /**
     * Whether the document has an approval of its own to show.
     */
    public function needsApproval(): bool
    {
        return $this !== self::Attached && $this !== self::Issued;
    }

    public function acceptsNewVersion(): bool
    {
        return $this->isOpen() || $this === self::Approved || $this === self::Attached;
    }
}
