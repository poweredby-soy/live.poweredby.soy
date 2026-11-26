<?php

namespace Tests\Feature;

use App\Models\Channel;
use App\Models\Stream;
use App\Notifications\StreamWentLive;
use Base64Url\Base64Url;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Minishlink\WebPush\VAPID;
use NotificationChannels\WebPush\PushSubscription;
use Tests\TestCase;

class StreamWentLiveTest extends TestCase
{
    use RefreshDatabase;

    private Stream $stream;

    protected function setUp(): void
    {
        parent::setUp();

        $vapid = VAPID::createVapidKeys();
        config(['webpush.vapid' => ['subject' => 'https://live.poweredby.soy', 'public_key' => $vapid['publicKey'], 'private_key' => $vapid['privateKey']]]);

        $channel = Channel::factory()->create(['title' => 'Pixie']);
        $this->stream = Stream::factory()->for($channel)->live()->create(['title' => 'Sunday outreach']);
    }

    public function test_it_is_pushed_to_every_subscribed_browser(): void
    {
        Http::fake(['*' => Http::response(status: 201)]);
        $this->subscribe('https://push.example/one');
        $this->subscribe('https://push.example/two');

        $this->notify();

        Http::assertSentCount(2);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://push.example/one' && $r->header('TTL') === ['3600']);
    }

    public function test_expired_subscriptions_are_removed(): void
    {
        Http::fake(['*' => Http::response(status: 410)]);
        $this->subscribe('https://push.example/gone');

        $this->notify();

        $this->assertDatabaseEmpty('push_subscriptions');
    }

    public function test_the_message_names_the_channel_and_links_the_stream(): void
    {
        $message = (new StreamWentLive($this->stream))->toWebPush(new \stdClass)->toArray();

        $this->assertSame('Pixie is live', $message['title']);
        $this->assertSame('Sunday outreach', $message['body']);
        $this->assertSame(['url' => $this->stream->url()], $message['data']);
    }

    private function notify(): void
    {
        Notification::route('WebPush', PushSubscription::all())->notify(new StreamWentLive($this->stream));
    }

    private function subscribe(string $endpoint): void
    {
        PushSubscription::create([
            'endpoint' => $endpoint,
            // A browser's p256dh key is an uncompressed P-256 point, the same format as a VAPID public key.
            'public_key' => VAPID::createVapidKeys()['publicKey'],
            'auth_token' => Base64Url::encode(random_bytes(16)),
            'content_encoding' => 'aes128gcm',
        ]);
    }
}
