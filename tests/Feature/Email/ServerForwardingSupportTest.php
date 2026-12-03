<?php

namespace Tests\Feature\Email;

use App\Contracts\ServerManager\EmailContract;
use App\Server;
use App\Support\Facades\ServerInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ServerForwardingSupportTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_docker_mail_server_says_it_does_not_forward_without_connecting()
    {
        $server = Server::factory()->create(['type' => 'email', 'interface' => 'ldap']);

        $this->assertFalse(ServerInterface::supportsForwarders($server));
    }

    public function test_a_domain_with_no_mail_server_or_an_interface_that_never_says_is_assumed_to_forward()
    {
        $this->assertTrue(ServerInterface::supportsForwarders(null));
        $this->assertTrue(ServerInterface::supportsForwarders(Server::factory()->create(['type' => 'email', 'interface' => 'not-installed'])));
    }

    public function test_forwarding_is_not_part_of_the_mail_server_contract()
    {
        foreach (['listEmailForwarders', 'emailForwarders', 'deleteEmailForwarders'] as $method) {
            $this->assertFalse(method_exists(EmailContract::class, $method), "$method is not called by anything, the panel keeps forwarders");
        }
    }

    public function test_the_old_mail_server_id_is_gone_from_forwarders()
    {
        $this->assertFalse(Schema::hasColumn('email_forwarders', 'server_email_id'));
        $this->assertTrue(Schema::hasColumns('email_forwarders', ['status', 'applied_at', 'last_error']));
    }
}
