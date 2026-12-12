<?php

use App\Support\Purifier\RichText;

// What the editor's grid saves as, with its columns dragged to their own widths
$grid = '<p>Welcome</p><div data-tmce-grid="true" data-columns="3" data-minwidth="250" data-gap="16" data-grid-padding="0px" '
    .'data-cell-padding="1rem" data-cell-border-color="#ddd" data-cell-border-width="1px" data-widths="1.333,0.667,1" '
    .'style="text-align: left;"><div style="display: grid; gap: 16px; padding: 0px; grid-template-columns: %s;">'
    .'<div data-tmce-grid-item="true" style="padding: 1rem; border-color: #ddd; border-width: 1px; border-style: solid;"><p>One</p></div>'
    .'<div data-tmce-grid-item="true" style="padding: 1rem; border: 1px solid #ddd;"><p>Two</p></div></div></div>';

it('keeps the grid the editor saves', function (string $columns) use ($grid) {
    $clean = RichText::clean(sprintf($grid, $columns));

    expect($clean)
        ->toContain('data-tmce-grid="true"')
        ->toContain('data-tmce-grid-item="true"')
        ->toContain('data-widths="1.333,0.667,1"')
        ->toContain('display:grid')
        ->toContain('gap:16px')
        ->toContain('grid-template-columns:')
        ->toContain('border-style:solid');
})->with([
    'equal columns that wrap' => 'repeat(auto-fit, minmax(250px, 1fr))',
    'columns dragged to widths' => 'minmax(0px, 1.333fr) minmax(0px, 0.667fr) minmax(0px, 1fr)',
]);

it('keeps the widths the columns were dragged to', function () use ($grid) {
    expect(RichText::clean(sprintf($grid, 'minmax(0px, 1.333fr) minmax(0px, 0.667fr) minmax(0px, 1fr)')))
        ->toContain('1.333fr')
        ->toContain('0.667fr');
});

it('does not let other layout properties through', function () {
    $clean = RichText::clean('<div style="display: grid; position: fixed; grid-template-columns: url(x) 1fr; gap: 1px 2px; top: 0;">x</div>');

    expect($clean)
        ->toContain('display:grid')
        ->not->toContain('position')
        ->not->toContain('grid-template-columns')
        ->not->toContain('gap')
        ->not->toContain('top:');
});

it('does not let a display that hides or covers through', function () {
    expect(RichText::clean('<div style="display: table">x</div>'))->not->toContain('display');
});

it('still removes what the rich text allows none of', function () {
    expect(RichText::clean('<p onclick="x()">Hi</p><script>alert(1)</script><div data-other="1">y</div>'))
        ->not->toContain('onclick')
        ->not->toContain('script')
        ->not->toContain('data-other');
});

it('lets rounded corners and a line height through, and nothing else in them', function () {
    expect(RichText::clean('<div style="border-radius: 12px; line-height: 64px;">x</div>'))
        ->toContain('border-radius:12px')
        ->toContain('line-height:64px');

    expect(RichText::clean('<div style="border-radius: expression(alert(1)); line-height: url(x);">x</div>'))
        ->not->toContain('border-radius')
        ->not->toContain('line-height');
});
