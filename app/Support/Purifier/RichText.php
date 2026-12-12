<?php

namespace App\Support\Purifier;

use HTMLPurifier_AttrDef_Enum;
use HTMLPurifier_Config;

/**
 * Cleans the HTML of the rich text editor, with the `rich_text` profile, and lets the editor's grid through.
 *
 * The grid is laid out with CSS the purifier does not know (`display: grid`, `grid-template-columns`, `gap`), and the
 * editor finds it again by its data attributes (see `custom_definition` in config/purifier.php). Without these, a saved
 * grid comes back as plain boxes stacked one above the other, which the editor no longer knows to be a grid.
 */
class RichText
{
    public const NUMBER = '\d+(?:\.\d+)?';

    public static function clean(?string $html): string
    {
        return (string) app('purifier')->clean($html ?? '', 'rich_text', function (HTMLPurifier_Config $config) {
            // Added to the set-up definition: what the allowed properties are is decided as it is set up
            $css = $config->getCSSDefinition();

            $css->info['display'] = new HTMLPurifier_AttrDef_Enum(['block', 'inline', 'inline-block', 'grid']);
            $css->info['gap'] = new CssPattern('/^'.RichText::NUMBER.'(px|rem|em)$/');
            // Rounded corners, and a line as tall as a box, to centre an icon in one
            $css->info['border-radius'] = new CssPattern('/^'.RichText::NUMBER.'(px|rem|em|%)( '.RichText::NUMBER.'(px|rem|em|%)){0,3}$/');
            $css->info['line-height'] = new CssPattern('/^'.RichText::NUMBER.'(px|rem|em|%)?$/');
            // Equal columns that wrap, or one track for each column that was dragged to its width
            $css->info['grid-template-columns'] = new CssPattern(
                '/^(repeat\(auto-(fit|fill),\s*minmax\('.RichText::NUMBER.'(px|rem|em|%),\s*'.RichText::NUMBER.'fr\)\)'
                .'|(minmax\(0(px)?,\s*'.RichText::NUMBER.'fr\)\s*)+)$/'
            );
        });
    }
}
