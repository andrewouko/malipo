<?php

namespace Tests\Feature;

use App\Enums\RequestStatus;
use App\Models\Order;
use App\Models\PaymentRequest;
use App\Payments\RequestPayment;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

class RequestPaymentTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'mpesa.base_url' => 'https://daraja.test',
            'mpesa.shortcode' => '174379',
            'mpesa.passkey' => 'passkey',
            'mpesa.callback_token' => 'test-token',
            'mpesa.public_url' => 'https://malipo.example',
        ]);
    }

    private function fakeDaraja(array $pushResponse = ['ResponseCode' => '0', 'CheckoutRequestID' => 'ws_CO_1'], int $status = 200): void
    {
        Http::fake([
            'daraja.test/oauth/*' => Http::response(['access_token' => 'tok', 'expires_in' => '3599']),
            'daraja.test/mpesa/stkpush/*' => Http::response($pushResponse, $status),
        ]);
    }

    public function test_a_prompt_is_sent_and_the_request_is_remembered(): void
    {
        $this->fakeDaraja();
        $order = Order::create(['reference' => 'ORD-1', 'amount' => 200]);

        $this->postJson("/api/orders/{$order->id}/pay", ['phone' => '0712 345 678'])
            ->assertStatus(202)->assertJson(['checkout_request_id' => 'ws_CO_1']);

        $request = PaymentRequest::sole();
        $this->assertSame('254712345678', $request->phone);
        $this->assertSame(200, $request->amount);
        $this->assertSame(RequestStatus::Waiting, $request->status);

        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'stkpush')
            && $r->hasHeader('Authorization', 'Bearer tok')
            && $r['Amount'] === 200
            && $r['PhoneNumber'] === '254712345678'
            && $r['CallBackURL'] === 'https://malipo.example/api/mpesa/test-token/stk-callback'
            && base64_decode($r['Password']) === '174379passkey'.$r['Timestamp']);
    }

    public function test_the_login_token_is_reused(): void
    {
        Http::fake([
            'daraja.test/oauth/*' => Http::response(['access_token' => 'tok', 'expires_in' => '3599']),
            'daraja.test/mpesa/stkpush/*' => Http::sequence()
                ->push(['ResponseCode' => '0', 'CheckoutRequestID' => 'ws_CO_1'])
                ->push(['ResponseCode' => '0', 'CheckoutRequestID' => 'ws_CO_2']),
        ]);
        $order = Order::create(['reference' => 'ORD-1', 'amount' => 200]);

        $this->postJson("/api/orders/{$order->id}/pay", ['phone' => '0712345678'])->assertStatus(202);
        $this->postJson("/api/orders/{$order->id}/pay", ['phone' => '0712345678'])->assertStatus(202);

        Http::assertSentCount(3); // one login, two prompts
    }

    public function test_when_safaricom_refuses_nothing_is_saved(): void
    {
        $this->fakeDaraja(['errorCode' => '400.002.02', 'errorMessage' => 'Bad Request - Invalid Amount'], 400);
        $order = Order::create(['reference' => 'ORD-1', 'amount' => 200]);

        $this->postJson("/api/orders/{$order->id}/pay", ['phone' => '0712345678'])->assertStatus(502);

        $this->assertSame(0, PaymentRequest::count());
    }

    public function test_a_paid_order_or_a_bad_phone_sends_nothing(): void
    {
        $this->fakeDaraja();
        $paid = Order::create(['reference' => 'ORD-1', 'amount' => 200, 'status' => 'paid']);
        $unpaid = Order::create(['reference' => 'ORD-2', 'amount' => 200]);

        $this->postJson("/api/orders/{$paid->id}/pay", ['phone' => '0712345678'])->assertStatus(422);
        $this->postJson("/api/orders/{$unpaid->id}/pay", ['phone' => '12345'])->assertStatus(422);

        Http::assertNothingSent();
    }

    public function test_phone_numbers_are_normalised(): void
    {
        foreach (['0712345678', '+254 712 345 678', '254712345678', '712345678', '0110123456'] as $phone) {
            $this->assertMatchesRegularExpression('/^254\d{9}$/', RequestPayment::normalisePhone($phone));
        }
        $this->expectException(InvalidArgumentException::class);
        RequestPayment::normalisePhone('0812345678');
    }
}
