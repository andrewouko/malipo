<?php

namespace Tests\Feature;

use App\Enums\MessageStatus;
use App\Jobs\ProcessMpesaMessage;
use App\Models\MpesaMessage;
use App\Payments\SaveMessage;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class SaveMessageTest extends TestCase
{
    private const URL = '/api/mpesa/test-token/stk-callback';

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
    }

    public function test_a_callback_is_saved_and_queued(): void
    {
        $this->postJson(self::URL, $this->paidPayload())->assertOk()->assertJson(['ResultCode' => 0]);

        $message = MpesaMessage::sole();
        $this->assertSame(MessageStatus::Waiting, $message->status);
        $this->assertSame('ws_CO_1', $message->checkout_request_id);
        $this->assertEquals($this->paidPayload(), $message->payload);
        Queue::assertPushed(ProcessMpesaMessage::class, fn ($job) => $job->messageId === $message->id);
    }

    public function test_the_same_callback_twice_is_saved_and_queued_once(): void
    {
        $this->postJson(self::URL, $this->paidPayload())->assertOk();
        $this->postJson(self::URL, $this->paidPayload())->assertOk()->assertJson(['ResultCode' => 0]);

        $this->assertSame(1, MpesaMessage::count());
        Queue::assertPushed(ProcessMpesaMessage::class, 1);
    }

    public function test_we_never_accept_what_we_could_not_save(): void
    {
        $this->mock(SaveMessage::class)->shouldReceive('handle')->andThrow(new RuntimeException('database is down'));

        $this->postJson(self::URL, $this->paidPayload())->assertStatus(500);
    }

    public function test_a_wrong_token_or_a_strange_body_saves_nothing(): void
    {
        $this->postJson('/api/mpesa/guess/stk-callback', $this->paidPayload())->assertNotFound();
        $this->postJson(self::URL, ['hello' => 'there'])->assertStatus(422);

        $this->assertSame(0, MpesaMessage::count());
    }
}
