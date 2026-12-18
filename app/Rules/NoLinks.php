<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Translation\PotentiallyTranslatedString;

/**
 * Rejects text that carries a link (http://, www. or a domain followed by a path).
 * Spam bots fill the public forms with phishing links, which the confirmation
 * email would otherwise deliver to the address they typed in.
 */
final class NoLinks implements ValidationRule
{
    private const string LINK_PATTERN = '~https?://|www\.|\b[\p{L}\d-]+(?:\.[\p{L}\d-]+)+/\S~iu';

    /**
     * @param  Closure(string, ?string=): PotentiallyTranslatedString  $fail
     */
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && preg_match(self::LINK_PATTERN, $value) === 1) {
            $fail(__('Please do not include links.'));
        }
    }
}
