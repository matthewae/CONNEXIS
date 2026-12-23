<?php

namespace App\Core\Documents\Rules;

use App\Core\Documents\DocumentFileType;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Http\UploadedFile;
use Illuminate\Translation\PotentiallyTranslatedString;

final class AllowedDocumentFile implements ValidationRule
{
    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! $value instanceof UploadedFile || DocumentFileType::fromFile($value->getClientOriginalExtension(), $value->getMimeType()) === null) {
            $fail('Pakai berkas PDF, JPG, PNG, WebP, Word, Excel, atau DWG. Berkas yang ekstensinya diganti akan ditolak.');
        }
    }
}
