<?php

namespace App\Core\Documents\Rules;

use App\Core\Documents\DocumentFileType;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Translation\PotentiallyTranslatedString;

final readonly class AllowedDocumentFile implements ValidationRule
{
    /**
     * @param  bool  $viewableOnly  accept only photos and PDF, which open in the browser
     */
    public function __construct(private bool $viewableOnly = false) {}

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $type = $value instanceof UploadedFile
            ? DocumentFileType::fromFile($value->getClientOriginalExtension(), $value->getMimeType())
            : null;

        if ($this->viewableOnly && ! $type?->opensInBrowser()) {
            $fail('Pakai foto (JPG, PNG, WebP) atau PDF. Berkas yang ekstensinya diganti akan ditolak.');
        } elseif ($type === null) {
            $fail('Pakai berkas PDF, JPG, PNG, WebP, Word, Excel, atau DWG. Berkas yang ekstensinya diganti akan ditolak.');
        }
    }
}
