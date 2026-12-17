<?php

namespace App\Payments;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** The address Safaricom can reach us on: MPESA_PUBLIC_URL if set, otherwise whatever the ngrok tunnel was given. */
class PublicUrl
{
    public function get(): string
    {
        $produrl = config('mpesa.public_url');
        if ($produrl) {
            return rtrim($produrl, '/');
        }

        // we use the service name "ngrok" because compose creates a DNS entry for each service, so the API container can reach ngrok at that name
        $response = Http::timeout(2)->get('http://ngrok:4040/api/tunnels');
        if (! $response->ok()) {
            throw new RuntimeException('ngrok answered with status '.$response->status().', so we cannot get a public URL. Restart it with `docker compose --profile tunnel up -d` or set MPESA_PUBLIC_URL in laravel/.env.');
        }

        $tunnels = $response->json('tunnels');
        $httpsTunnel = collect($tunnels)->firstWhere('proto', 'https');
        if (! $httpsTunnel) {
            throw new RuntimeException('ngrok is running but has no HTTPS tunnel, so we cannot get a public URL. Start it with `docker compose --profile tunnel up -d` or set MPESA_PUBLIC_URL in laravel/.env.');
        }

        return $httpsTunnel['public_url'];
    }
}
