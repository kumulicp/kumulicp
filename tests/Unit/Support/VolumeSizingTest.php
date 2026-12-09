<?php

use App\Support\Volumes\VolumeSizing;

/**
 * How big a volume that follows the quota should be, given what it holds (docs/volume-sizing-plan.md).
 * A policy only: the numbers are Gi.
 */
beforeEach(function () {
    $this->sizing = new VolumeSizing(min_free: 5, headroom_ratio: 0.15, step: 5);
});

it('keeps free space that is the larger of a fixed amount and a share of the claim', function () {
    expect($this->sizing->headroom(10))->toBe(5)
        ->and($this->sizing->headroom(50))->toBe(8)
        ->and($this->sizing->headroom(600))->toBe(90);
});

it('leaves a claim alone while there is room', function () {
    expect($this->sizing->target(10, 50, 50, 1000))->toBeNull()
        ->and($this->sizing->target(42, 50, 50, 1000))->toBeNull();
});

it('grows a claim that has eaten into its free space, to what is used and twice the free space', function () {
    // 50 - 45 = 5 is less than the 8 kept free: 45 + 16, rounded up to the step
    expect($this->sizing->target(45, 50, 50, 1000))->toBe(65);
});

it('brings a claim up to what the app is guaranteed, whatever is used', function () {
    expect($this->sizing->target(10, 50, 200, 1000))->toBe(200)
        ->and($this->sizing->target(null, 10, 50, 1000))->toBe(50);
});

it('never asks for more than the subscription allows', function () {
    expect($this->sizing->target(490, 500, 50, 600))->toBe(600)
        ->and($this->sizing->target(10, 10, 100, 40))->toBe(40);
});

it('never asks for less than the claim has, as a claim can not be made smaller', function () {
    expect($this->sizing->target(5, 500, 50, 100))->toBeNull()
        ->and($this->sizing->target(0, 100, 20, 1000))->toBeNull();
});

it('leaves everything alone when the quota is not worked out', function () {
    expect($this->sizing->target(99, 100, 50, 0))->toBeNull()
        ->and($this->sizing->target(1, 0, 50, 100))->toBeNull();
});
