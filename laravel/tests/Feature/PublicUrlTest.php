<?php

namespace Tests\Feature;

use App\Payments\PublicUrl;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class PublicUrlTest extends TestCase
{
    /** What ngrok's GET /api/tunnels returns, trimmed to the fields we read. */
    private function tunnels(array ...$tunnels): array
    {
        return ['tunnels' => $tunnels, 'uri' => '/api/tunnels'];
    }

    public function test_a_configured_address_wins_and_ngrok_is_never_asked(): void
    {
        config(['mpesa.public_url' => 'https://api.malipo.example/']);
        Http::fake();

        $this->assertSame('https://api.malipo.example', app(PublicUrl::class)->get());
        Http::assertNothingSent();
    }

    public function test_without_one_it_asks_ngrok_and_picks_the_https_tunnel(): void
    {
        config(['mpesa.public_url' => null]);
        Http::fake(['ngrok:4040/api/tunnels' => Http::response($this->tunnels(
            ['name' => 'plain', 'proto' => 'http', 'public_url' => 'http://wrong.ngrok-free.dev', 'config' => ['addr' => 'http://api:8000']],
            ['name' => 'command_line', 'proto' => 'https', 'public_url' => 'https://right.ngrok-free.dev', 'config' => ['addr' => 'http://api:8000']],
        ))]);

        $this->assertSame('https://right.ngrok-free.dev', app(PublicUrl::class)->get());
    }

    public function test_no_https_tunnel_stops_the_payment_before_it_starts(): void
    {
        config(['mpesa.public_url' => null]);
        Http::fake(['ngrok:4040/api/tunnels' => Http::response($this->tunnels())]);

        $this->expectException(RuntimeException::class);
        app(PublicUrl::class)->get();
    }

    public function test_ngrok_not_running_stops_the_payment_too(): void
    {
        config(['mpesa.public_url' => null]);
        Http::fake(['ngrok:4040/*' => Http::failedConnection()]);

        $this->expectException(ConnectionException::class);
        app(PublicUrl::class)->get();
    }
}
