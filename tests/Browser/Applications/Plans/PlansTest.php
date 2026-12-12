<?php

use App\Application;
use App\AppPlan;
use App\Support\Facades\Settings;
use App\User;
use Tests\Support\TestSupports;

describe('App Plans', function () {
    beforeEach(function () {
        (new TestSupports)->activateDemoApp();

        $this->actingAs(User::where('username', 'demo')->firstOrFail());
        $this->demoApp = Application::where('slug', 'demo_app')->first();
    });

    it('shows and saves a price per enabled currency for an app plan', function () {
        Settings::update('enabled_currencies', json_encode(['USD', 'CAD']));

        $plan = AppPlan::factory()->create([
            'name' => 'Multi Currency App Plan',
            'application_id' => $this->demoApp->id,
            'archive' => false,
            'settings' => [
                'server_type' => 'separate',
                'base' => ['max' => 0, 'storage' => 10],
                'standard' => ['max' => 0, 'storage' => 0],
                'basic' => ['max' => 0, 'name' => null, 'amount' => 0, 'storage' => 0],
                'storage' => ['max' => 0, 'amount' => 0],
            ],
        ]);

        visit("/admin/apps/{$this->demoApp->slug}/plans/{$plan->id}/subscription")
            ->assertSee('Price (USD)')
            ->assertSee('Price (CAD)')
            ->fill('#base-price-USD input', '10')
            ->fill('#base-price-id-USD input', 'usd_base_id')
            ->fill('#base-price-CAD input', '14')
            ->fill('#base-price-id-CAD input', 'cad_base_id')
            ->click('#submit')
            // The form is already on this path, so it is the flash message that says the save went through
            ->assertSee('Plan added')
            ->assertPathIs("/admin/apps/{$this->demoApp->slug}/plans/{$plan->id}/subscription");

        $plan->refresh();
        expect((float) storedPrice($plan, 'base', 'USD'))->toBe(10.0);
        expect(storedPrice($plan, 'base', 'USD', 'price_id'))->toBe('usd_base_id');
        expect((float) storedPrice($plan, 'base', 'CAD'))->toBe(14.0);
        expect(storedPrice($plan, 'base', 'CAD', 'price_id'))->toBe('cad_base_id');
    });
});
