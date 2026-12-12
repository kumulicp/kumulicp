<?php

namespace App\Support\Purifier;

use HTMLPurifier_AttrDef;

/**
 * A CSS value that is only let through when it is written in one of the forms the pattern allows. The purifier has no
 * idea of grid properties, so the ones the editor's grid uses are given here, as narrowly as they are written.
 */
class CssPattern extends HTMLPurifier_AttrDef
{
    public function __construct(private readonly string $pattern) {}

    public function validate($string, $config, $context)
    {
        $string = trim((string) $string);

        return preg_match($this->pattern, $string) === 1 ? $string : false;
    }
}
