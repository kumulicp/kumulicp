<?php

namespace Tests\Feature\Admin;

use App\Http\Controllers\StripeWebhookController;
use App\SsoProvider;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\TestSupports;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $support = new TestSupports;
        $support->seed();
        $this->admin = User::where('username', 'demo')->firstOrFail();
        $this->actingAs($this->admin);
    }

    // ---------------------------------------------------------------------------
    // Auth guard
    // ---------------------------------------------------------------------------

    public function test_unauthenticated_user_is_redirected_from_admin_settings()
    {
        auth()->logout();

        $this->get('/admin/settings')->assertRedirect('/login');
    }

    // ---------------------------------------------------------------------------
    // Control Panel Settings
    // ---------------------------------------------------------------------------

    public function test_control_panel_settings_update_succeeds_with_valid_data()
    {
        $response = $this->put('/admin/settings', [
            'base_domain' => 'newdomain.dev',
            'terms_url' => 'https://example.com/terms',
            'docs_url' => 'https://example.com/docs',
            'support_email' => 'support@example.com',
            'error_email' => 'error@example.com',
            'welcome_page' => '<p>Welcome</p>',
            'primary_color' => '#123456',
            'secondary_color' => '#abcdef',
            'text_secondary_color' => '#654321',
            'default_locale' => 'en',
        ]);

        $response->assertRedirect('admin/settings');
        $this->assertDatabaseHas('server_settings', ['key' => 'base_domain', 'value' => 'newdomain.dev']);
        $this->assertDatabaseHas('server_settings', ['key' => 'text_secondary_color', 'value' => '#654321']);
    }

    public function test_control_panel_settings_requires_base_domain()
    {
        $response = $this->put('/admin/settings', [
            'base_domain' => '',
        ]);

        $response->assertSessionHasErrors('base_domain');
    }

    public function test_control_panel_settings_rejects_invalid_support_email()
    {
        $response = $this->put('/admin/settings', [
            'base_domain' => 'example.dev',
            'support_email' => 'not-an-email',
        ]);

        $response->assertSessionHasErrors('support_email');
    }

    public function test_control_panel_settings_rejects_invalid_error_email()
    {
        $response = $this->put('/admin/settings', [
            'base_domain' => 'example.dev',
            'error_email' => 'not-an-email',
        ]);

        $response->assertSessionHasErrors('error_email');
    }

    // ---------------------------------------------------------------------------
    // Invoice Settings
    // ---------------------------------------------------------------------------

    public function test_invoice_settings_update_succeeds_with_valid_data()
    {
        $response = $this->put('/admin/settings/invoice', $this->validInvoicePayload());

        $response->assertRedirect('admin/settings/invoice');
        $this->assertDatabaseHas('server_settings', ['key' => 'invoice_vendor_name', 'value' => 'Acme Corp']);
    }

    public function test_invoice_settings_has_no_stripe_webhook_help_unless_stripe_is_the_billing_driver()
    {
        config(['billing.default' => 'fake']);

        $this->get('/admin/settings/invoice')
            ->assertInertia(fn ($page) => $page->where('stripe', null));
    }

    public function test_invoice_settings_exposes_stripe_webhook_help_when_stripe_is_the_billing_driver()
    {
        config([
            'billing.default' => 'stripe',
            'cashier.webhook.secret' => null,
        ]);

        $this->get('/admin/settings/invoice')
            ->assertInertia(fn ($page) => $page
                ->where('stripe.webhook_url', route('cashier.webhook'))
                ->where('stripe.events', StripeWebhookController::EVENTS)
                ->where('stripe.secret_configured', false));
    }

    public function test_invoice_settings_reports_the_stripe_webhook_secret_as_configured()
    {
        config([
            'billing.default' => 'stripe',
            'cashier.webhook.secret' => 'whsec_test_secret',
        ]);

        $this->get('/admin/settings/invoice')
            ->assertInertia(fn ($page) => $page
                ->where('stripe.secret_configured', true)
                ->missing('stripe.secret'));
    }

    public function test_invoice_settings_requires_vendor_name()
    {
        $response = $this->put('/admin/settings/invoice', $this->validInvoicePayload(['invoice_vendor_name' => '']));

        $response->assertSessionHasErrors('invoice_vendor_name');
    }

    public function test_invoice_settings_requires_vendor_product()
    {
        $response = $this->put('/admin/settings/invoice', $this->validInvoicePayload(['invoice_vendor_product' => '']));

        $response->assertSessionHasErrors('invoice_vendor_product');
    }

    public function test_invoice_settings_requires_vendor_street()
    {
        $response = $this->put('/admin/settings/invoice', $this->validInvoicePayload(['invoice_vendor_street' => '']));

        $response->assertSessionHasErrors('invoice_vendor_street');
    }

    public function test_invoice_settings_requires_vendor_location()
    {
        $response = $this->put('/admin/settings/invoice', $this->validInvoicePayload(['invoice_vendor_location' => '']));

        $response->assertSessionHasErrors('invoice_vendor_location');
    }

    public function test_invoice_settings_requires_vendor_phone()
    {
        $response = $this->put('/admin/settings/invoice', $this->validInvoicePayload(['invoice_vendor_phone_number' => '']));

        $response->assertSessionHasErrors('invoice_vendor_phone_number');
    }

    public function test_invoice_settings_requires_vendor_email()
    {
        $response = $this->put('/admin/settings/invoice', $this->validInvoicePayload(['invoice_vendor_email' => '']));

        $response->assertSessionHasErrors('invoice_vendor_email');
    }

    public function test_invoice_settings_requires_vendor_url()
    {
        $response = $this->put('/admin/settings/invoice', $this->validInvoicePayload(['invoice_vendor_url' => '']));

        $response->assertSessionHasErrors('invoice_vendor_url');
    }

    public function test_invoice_settings_saves_the_currencies_and_keeps_the_default_enabled()
    {
        $response = $this->put('/admin/settings/invoice', $this->validInvoicePayload([
            'default_currency' => 'CAD',
            'enabled_currencies' => ['USD'],
        ]));

        $response->assertRedirect('admin/settings/invoice');
        $this->assertDatabaseHas('server_settings', ['key' => 'default_currency', 'value' => 'CAD']);
        $this->assertDatabaseHas('server_settings', ['key' => 'enabled_currencies', 'value' => json_encode(['USD', 'CAD'])]);
    }

    public function test_invoice_settings_requires_a_currency()
    {
        $response = $this->put('/admin/settings/invoice', $this->validInvoicePayload([
            'default_currency' => '',
            'enabled_currencies' => [],
        ]));

        $response->assertSessionHasErrors(['default_currency', 'enabled_currencies']);
    }

    public function test_control_panel_settings_no_longer_carry_the_currencies()
    {
        $this->get('/admin/settings')
            ->assertInertia(fn ($page) => $page->missing('settings.default_currency')->missing('settings.enabled_currencies'));
    }

    public function test_invoice_settings_vat_is_optional()
    {
        $response = $this->put('/admin/settings/invoice', $this->validInvoicePayload(['invoice_vendor_vat' => null]));

        $response->assertRedirect('admin/settings/invoice');
    }

    // ---------------------------------------------------------------------------
    // LDAP Settings
    // ---------------------------------------------------------------------------

    public function test_ldap_settings_update_succeeds_with_valid_data()
    {
        $response = $this->put('/admin/settings/ldap', [
            'name' => 'displayName',
            'first_name' => 'givenName',
            'last_name' => 'sn',
            'email' => 'mail',
            'phone_number' => 'telephoneNumber',
            'username' => 'uid',
            'personal_email' => 'mail',
            'access_type' => 'employeeType',
            'password' => 'userPassword',
        ]);

        $response->assertRedirect('admin/settings/ldap');
        $this->assertDatabaseHas('server_settings', ['key' => 'ldap_first_name', 'value' => 'givenName']);
    }

    public function test_ldap_settings_all_fields_are_optional()
    {
        $response = $this->put('/admin/settings/ldap', []);

        $response->assertRedirect('admin/settings/ldap');
    }

    public function test_ldap_settings_rejects_field_exceeding_max_length()
    {
        $response = $this->put('/admin/settings/ldap', [
            'first_name' => str_repeat('x', 101),
        ]);

        $response->assertSessionHasErrors('first_name');
    }

    public function test_ldap_settings_save_the_aliases_and_recovery_email_attributes()
    {
        $response = $this->put('/admin/settings/ldap', [
            'aliases' => 'proxyAddresses',
            'recovery_email' => 'recoveryMail',
        ]);

        $response->assertRedirect('admin/settings/ldap');
        $response->assertSessionHasNoErrors();
        $this->assertDatabaseHas('server_settings', ['key' => 'ldap_aliases', 'value' => 'proxyAddresses']);
        $this->assertDatabaseHas('server_settings', ['key' => 'ldap_recovery_email', 'value' => 'recoveryMail']);
    }

    public function test_ldap_settings_clearing_the_new_attributes_removes_them()
    {
        $this->put('/admin/settings/ldap', ['aliases' => 'proxyAddresses', 'recovery_email' => 'recoveryMail']);

        $this->put('/admin/settings/ldap', ['aliases' => '', 'recovery_email' => '']);

        $this->assertDatabaseMissing('server_settings', ['key' => 'ldap_aliases']);
        $this->assertDatabaseMissing('server_settings', ['key' => 'ldap_recovery_email']);
    }

    public function test_ldap_settings_page_shows_the_saved_aliases_and_recovery_email_attributes()
    {
        $this->put('/admin/settings/ldap', ['aliases' => 'proxyAddresses', 'recovery_email' => 'recoveryMail']);

        $this->get('/admin/settings/ldap')->assertInertia(fn ($page) => $page
            ->component('Admin/Settings/LdapSettings')
            ->where('settings.aliases', 'proxyAddresses')
            ->where('settings.recovery_email', 'recoveryMail'));
    }

    public function test_ldap_settings_reject_an_invalid_attribute_name_for_the_new_attributes()
    {
        $response = $this->put('/admin/settings/ldap', [
            'aliases' => 'has space',
            'recovery_email' => '1startsWithDigit',
        ]);

        $response->assertSessionHasErrors(['aliases', 'recovery_email']);
        $this->assertDatabaseMissing('server_settings', ['key' => 'ldap_aliases']);
    }

    public function test_ldap_settings_reject_aliases_that_use_the_default_mail_attribute()
    {
        $response = $this->put('/admin/settings/ldap', ['aliases' => 'mail']);

        $response->assertSessionHasErrors('aliases');
        $this->assertDatabaseMissing('server_settings', ['key' => 'ldap_aliases']);
    }

    public function test_ldap_settings_reject_a_new_attribute_another_mapping_uses_in_any_letter_case()
    {
        $response = $this->put('/admin/settings/ldap', [
            'phone_number' => 'organizationMail',
            'recovery_email' => 'ORGANIZATIONMAIL',
        ]);

        $response->assertSessionHasErrors('recovery_email');
    }

    public function test_ldap_settings_reject_aliases_and_recovery_email_sharing_an_attribute()
    {
        $response = $this->put('/admin/settings/ldap', [
            'aliases' => 'extraMail',
            'recovery_email' => 'extraMail',
        ]);

        $response->assertSessionHasErrors(['aliases', 'recovery_email']);
    }

    public function test_ldap_settings_rejects_the_new_attributes_exceeding_max_length()
    {
        $response = $this->put('/admin/settings/ldap', ['aliases' => str_repeat('x', 101)]);

        $response->assertSessionHasErrors('aliases');
    }

    // ---------------------------------------------------------------------------
    // SSO Providers
    // ---------------------------------------------------------------------------

    public function test_sso_provider_can_be_created_with_valid_data()
    {
        $response = $this->post('/admin/settings/sso-providers', [
            'name' => 'my-provider',
            'label' => 'My Provider',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('sso_providers', ['name' => 'my-provider', 'label' => 'My Provider']);
    }

    public function test_sso_provider_store_requires_name()
    {
        $response = $this->post('/admin/settings/sso-providers', [
            'name' => '',
            'label' => 'My Provider',
        ]);

        $response->assertSessionHasErrors('name');
    }

    public function test_sso_provider_store_requires_label()
    {
        $response = $this->post('/admin/settings/sso-providers', [
            'name' => 'my-provider',
            'label' => '',
        ]);

        $response->assertSessionHasErrors('label');
    }

    public function test_sso_provider_store_requires_alpha_dash_name()
    {
        $response = $this->post('/admin/settings/sso-providers', [
            'name' => 'invalid name!',
            'label' => 'My Provider',
        ]);

        $response->assertSessionHasErrors('name');
    }

    public function test_sso_provider_store_rejects_duplicate_name()
    {
        SsoProvider::create(['name' => 'existing', 'label' => 'Existing', 'driver' => 'oidc', 'enabled' => false]);

        $response = $this->post('/admin/settings/sso-providers', [
            'name' => 'existing',
            'label' => 'Another Provider',
        ]);

        $response->assertSessionHasErrors('name');
    }

    public function test_sso_provider_update_succeeds_with_valid_data()
    {
        $provider = SsoProvider::create([
            'name' => 'test-provider',
            'label' => 'Test Provider',
            'driver' => 'oidc',
            'enabled' => false,
            'scopes' => 'openid email profile',
        ]);

        $response = $this->put('/admin/settings/sso-providers/'.$provider->id, [
            'name' => 'updated-provider',
            'label' => 'Updated Provider',
            'enabled' => false,
            'client_id' => null,
            'client_secret' => null,
            'base_url' => null,
            'redirect_url' => null,
            'scopes' => null,
        ]);

        $response->assertRedirect('/admin/settings/sso-providers/'.$provider->id);
        $this->assertDatabaseHas('sso_providers', ['id' => $provider->id, 'name' => 'updated-provider']);
    }

    public function test_sso_provider_update_requires_client_id_when_enabled()
    {
        $provider = SsoProvider::create([
            'name' => 'test-provider',
            'label' => 'Test Provider',
            'driver' => 'oidc',
            'enabled' => false,
            'scopes' => 'openid',
        ]);

        $response = $this->put('/admin/settings/sso-providers/'.$provider->id, [
            'name' => 'test-provider',
            'label' => 'Test Provider',
            'enabled' => true,
            'client_id' => null,
            'client_secret' => 'secret',
            'base_url' => 'https://sso.example.com',
            'redirect_url' => 'https://app.example.com/callback',
            'scopes' => 'openid email',
        ]);

        $response->assertSessionHasErrors('client_id');
    }

    public function test_sso_provider_update_requires_valid_urls_when_enabled()
    {
        $provider = SsoProvider::create([
            'name' => 'test-provider',
            'label' => 'Test Provider',
            'driver' => 'oidc',
            'enabled' => false,
            'scopes' => 'openid',
        ]);

        $response = $this->put('/admin/settings/sso-providers/'.$provider->id, [
            'name' => 'test-provider',
            'label' => 'Test Provider',
            'enabled' => true,
            'client_id' => 'client-abc',
            'client_secret' => 'secret',
            'base_url' => 'not-a-url',
            'redirect_url' => 'not-a-url',
            'scopes' => 'openid email',
        ]);

        $response->assertSessionHasErrors(['base_url', 'redirect_url']);
    }

    public function test_sso_provider_can_be_deleted()
    {
        $provider = SsoProvider::create([
            'name' => 'to-delete',
            'label' => 'To Delete',
            'driver' => 'oidc',
            'enabled' => false,
            'scopes' => '',
        ]);

        $this->delete('/admin/settings/sso-providers/'.$provider->id)
            ->assertOk();

        $this->assertDatabaseMissing('sso_providers', ['id' => $provider->id]);
    }

    // ---------------------------------------------------------------------------
    // Helpers
    // ---------------------------------------------------------------------------

    private function validInvoicePayload(array $overrides = []): array
    {
        return array_merge([
            'invoice_vendor_name' => 'Acme Corp',
            'invoice_vendor_product' => 'Cloud Services',
            'invoice_vendor_street' => '123 Main St',
            'invoice_vendor_location' => 'Springfield 12345',
            'invoice_vendor_phone_number' => '555-1234',
            'invoice_vendor_email' => 'billing@acme.com',
            'invoice_vendor_url' => 'https://acme.com',
            'invoice_vendor_vat' => 'US123456789',
            'default_currency' => 'USD',
            'enabled_currencies' => ['USD'],
        ], $overrides);
    }
}
