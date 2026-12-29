<?php

namespace App\Core\Documents;

/**
 * What an attachment of a transaction is. Everything that may show a price or
 * personal data is protected as such.
 */
enum AttachmentKind: string
{
    case Receipt = 'receipt';
    case TaxInvoice = 'tax_invoice';
    case DeliveryNote = 'delivery_note';
    case Photo = 'photo';
    case SitePhoto = 'site_photo';
    case AbsenceLetter = 'absence_letter';
    case OvertimeLetter = 'overtime_letter';
    case PaymentReceipt = 'payment_receipt';
    case HandoverLetter = 'handover_letter';
    case Agreement = 'agreement';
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
            self::SitePhoto => 'Foto lapangan',
            self::AbsenceLetter => 'Surat dokter atau surat izin',
            self::OvertimeLetter => 'Surat lembur yang ditandatangani',
            self::PaymentReceipt => 'Tanda terima atau perjanjian yang ditandatangani',
            self::HandoverLetter => 'Berita acara yang ditandatangani',
            self::Agreement => 'Perjanjian atau surat sewa',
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
            self::DeliveryNote, self::OvertimeLetter, self::PaymentReceipt, self::HandoverLetter => DocumentCategory::Letter,
            self::Agreement => DocumentCategory::Contract,
            self::Photo, self::SitePhoto => DocumentCategory::Photo,
            self::AbsenceLetter => DocumentCategory::Identity,
            self::Specification => DocumentCategory::Drawing,
            self::Calculation, self::Other => DocumentCategory::Other,
        };
    }

    public function confidentiality(): DocumentConfidentiality
    {
        return match ($this) {
            self::DeliveryNote, self::Photo, self::SitePhoto, self::OvertimeLetter, self::HandoverLetter, self::Specification => DocumentConfidentiality::ProjectTeam,
            self::AbsenceLetter => DocumentConfidentiality::PersonalData,
            default => DocumentConfidentiality::InternalPrices,
        };
    }
}
