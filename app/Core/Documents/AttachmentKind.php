<?php

namespace App\Core\Documents;

/**
 * What an attachment of a transaction is. Everything that may show a price is protected as such.
 */
enum AttachmentKind: string
{
    case Receipt = 'receipt';
    case TaxInvoice = 'tax_invoice';
    case DeliveryNote = 'delivery_note';
    case Photo = 'photo';
    case Calculation = 'calculation';
    case Specification = 'specification';
    case Quotation = 'quotation';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Receipt => 'Bon atau nota',
            self::TaxInvoice => 'Faktur pajak',
            self::DeliveryNote => 'Surat jalan',
            self::Photo => 'Foto barang',
            self::Calculation => 'Perhitungan',
            self::Specification => 'Gambar atau spesifikasi',
            self::Quotation => 'Penawaran harga',
            self::Other => 'Lainnya',
        };
    }

    public function category(): DocumentCategory
    {
        return match ($this) {
            self::Receipt, self::TaxInvoice, self::Quotation => DocumentCategory::Receipt,
            self::DeliveryNote => DocumentCategory::Letter,
            self::Photo => DocumentCategory::Photo,
            self::Specification => DocumentCategory::Drawing,
            self::Calculation, self::Other => DocumentCategory::Other,
        };
    }

    public function confidentiality(): DocumentConfidentiality
    {
        return match ($this) {
            self::DeliveryNote, self::Photo, self::Specification => DocumentConfidentiality::ProjectTeam,
            default => DocumentConfidentiality::InternalPrices,
        };
    }
}
