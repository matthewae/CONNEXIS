<?php

namespace App\Core\Support\Middleware;

use Illuminate\Foundation\Http\Middleware\TransformsRequest;

/**
 * Bytes that are not text, usually from a link that was cut or pasted badly, would stop the page
 * later, when it is written as JSON. They become question marks here.
 */
class ReplaceBrokenCharacters extends TransformsRequest
{
    protected function transform($key, $value): mixed
    {
        return is_string($value) ? mb_scrub($value, 'UTF-8') : $value;
    }
}
