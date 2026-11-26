<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Minishlink\WebPush\ContentEncoding;
use NotificationChannels\WebPush\PushSubscription;
use Tests\TestCase;

class PushSubscriptionTest extends TestCase
{
    use RefreshDatabase;

    private const ENDPOINT = 'https://fcm.googleapis.com/fcm/send/abc123';

    public function test_a_browser_subscribes(): void
    {
        $this->postJson('/push-subscriptions', $this->subscription())->assertNoContent();

        $subscription = PushSubscription::sole();
        $this->assertSame(self::ENDPOINT, $subscription->endpoint);
        $this->assertSame('p256dh-key', $subscription->public_key);
        $this->assertSame('auth-secret', $subscription->auth_token);
        $this->assertSame(ContentEncoding::aes128gcm, $subscription->content_encoding);
        $this->assertNull($subscription->subscribable_id);
    }

    public function test_subscribing_again_updates_the_keys(): void
    {
        $this->postJson('/push-subscriptions', $this->subscription());
        $this->postJson('/push-subscriptions', $this->subscription(auth: 'rotated'));

        $this->assertSame('rotated', PushSubscription::sole()->auth_token);
    }

    public function test_only_https_endpoints_are_accepted(): void
    {
        $this->postJson('/push-subscriptions', [...$this->subscription(), 'endpoint' => 'http://internal.test/hook'])
            ->assertJsonValidationErrors('endpoint');

        $this->assertDatabaseEmpty('push_subscriptions');
    }

    public function test_a_browser_unsubscribes(): void
    {
        $this->postJson('/push-subscriptions', $this->subscription());

        $this->deleteJson('/push-subscriptions', ['endpoint' => self::ENDPOINT])->assertNoContent();

        $this->assertDatabaseEmpty('push_subscriptions');
    }

    /** @return array<string, mixed> */
    private function subscription(string $auth = 'auth-secret'): array
    {
        return [
            'endpoint' => self::ENDPOINT,
            'keys' => ['p256dh' => 'p256dh-key', 'auth' => $auth],
            'contentEncoding' => 'aes128gcm',
        ];
    }
}
