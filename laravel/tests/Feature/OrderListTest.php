<?php

namespace Tests\Feature;

use App\Models\Order;
use Tests\TestCase;

class OrderListTest extends TestCase
{
    public function test_an_order_is_created_unpaid(): void
    {
        $response = $this->postJson('/api/orders', ['amount' => 150])->assertCreated()
            ->assertJson(['amount' => 150, 'status' => 'unpaid', 'payment' => null]);

        $this->assertMatchesRegularExpression('/^ORD-[A-Z0-9]{6}$/', $response->json('reference'));
        $this->assertSame(1, Order::count());
    }

    public function test_an_amount_m_pesa_cannot_take_is_refused(): void
    {
        foreach ([0, -5, 1.5, 250001, 'ten'] as $amount) {
            $this->postJson('/api/orders', ['amount' => $amount])->assertUnprocessable();
        }
        $this->assertSame(0, Order::count());
    }

    public function test_recent_orders_come_newest_first(): void
    {
        $this->order('OLD');
        $this->order('NEW');

        $this->getJson('/api/orders')->assertOk()->assertJsonPath('0.reference', 'NEW')->assertJsonPath('1.reference', 'OLD');
    }
}
