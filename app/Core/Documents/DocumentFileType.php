<?php

namespace App\Core\Documents;

/**
 * File types that may be stored. The content must match the extension, and only files that a browser
 * can show without running anything are opened in the browser.
 */
enum DocumentFileType: string
{
    case Pdf = 'pdf';
    case Jpeg = 'jpg';
    case Png = 'png';
    case Webp = 'webp';
    case Word = 'docx';
    case OldWord = 'doc';
    case Excel = 'xlsx';
    case OldExcel = 'xls';
    case Drawing = 'dwg';

    public static function fromFile(string $extension, ?string $detectedMimeType): ?self
    {
        $extension = strtolower($extension);
        $type = self::tryFrom($extension === 'jpeg' ? 'jpg' : $extension);

        return $type !== null && in_array($detectedMimeType, $type->detectedAs(), true) ? $type : null;
    }

    /**
     * Value for the accept attribute of a file input.
     */
    public static function accept(bool $viewableOnly = false): string
    {
        $types = array_filter(self::cases(), fn (self $type): bool => ! $viewableOnly || $type->opensInBrowser());

        return '.jpeg,'.implode(',', array_map(fn (self $type): string => '.'.$type->value, $types));
    }

    /**
     * The type sent to the browser. It never comes from the uploaded file.
     */
    public function mimeType(): string
    {
        return $this->detectedAs()[0];
    }

    public function isImage(): bool
    {
        return in_array($this, [self::Jpeg, self::Png, self::Webp], true);
    }

    public function opensInBrowser(): bool
    {
        return $this === self::Pdf || $this->isImage();
    }

    /**
     * What the server may recognize in the content. Older servers describe office files loosely.
     *
     * @return non-empty-list<string>
     */
    private function detectedAs(): array
    {
        return match ($this) {
            self::Pdf => ['application/pdf'],
            self::Jpeg => ['image/jpeg'],
            self::Png => ['image/png'],
            self::Webp => ['image/webp'],
            self::Word => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
            self::Excel => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'],
            self::OldWord => ['application/msword', 'application/CDFV2', 'application/x-ole-storage'],
            self::OldExcel => ['application/vnd.ms-excel', 'application/CDFV2', 'application/x-ole-storage'],
            self::Drawing => ['image/vnd.dwg', 'image/x-dwg', 'application/acad', 'application/octet-stream'],
        };
    }
}
