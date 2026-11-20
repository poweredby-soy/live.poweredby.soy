<?php

namespace Tests\Feature;

use App\Enums\StreamStatus;
use App\Models\Channel;
use App\Models\Stream;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StreamSyncTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.youtube.key' => 'test-key']);
        Channel::factory()->unresolved()->create(['handle' => '@pixie']);
    }

    public function test_it_resolves_channels_and_records_live_and_upcoming_streams(): void
    {
        $this->fakeYouTube(
            playlist: ['live1', 'soon1', 'upload1'],
            videos: [
                $this->video('live1', started: '-1 hour', viewers: 240),
                $this->video('soon1', scheduled: '+1 day'),
                ['id' => 'upload1', 'snippet' => ['title' => 'Recipe video']],
            ],
        );

        $this->artisan('streams:sync')->assertSuccessful();

        $channel = Channel::sole();
        $this->assertSame('UCpixie', $channel->youtube_id);
        $this->assertSame('UUpixie', $channel->uploads_playlist_id);
        $this->assertSame('Pixie', $channel->title);

        $live = Stream::firstWhere('video_id', 'live1');
        $this->assertSame(StreamStatus::Live, $live->status);
        $this->assertSame(240, $live->viewers);
        $this->assertSame(240, $live->peak_viewers);
        $this->assertSame(1, $live->snapshots()->count());

        $this->assertSame(StreamStatus::Upcoming, Stream::firstWhere('video_id', 'soon1')->status);
        $this->assertNull(Stream::firstWhere('video_id', 'upload1'));
    }

    public function test_regular_uploads_are_only_checked_once(): void
    {
        $this->fakeYouTube(playlist: ['upload1'], videos: [['id' => 'upload1', 'snippet' => ['title' => 'Recipe']]]);

        $this->artisan('streams:sync');
        $this->artisan('streams:sync');

        $videoCalls = Http::recorded(fn (Request $r) => str_contains($r->url(), '/videos'));
        $this->assertCount(1, $videoCalls, 'Second sync should not request videos at all.');
    }

    public function test_peak_is_kept_and_stream_ends(): void
    {
        $channel = Channel::sole();
        $channel->update(['youtube_id' => 'UCpixie', 'uploads_playlist_id' => 'UUpixie']);
        Stream::factory()->for($channel)->live()->create(['video_id' => 'live1', 'viewers' => 300, 'peak_viewers' => 300]);

        $this->fakeYouTube(playlist: ['live1'], videos: [$this->video('live1', started: '-2 hours', viewers: 100)]);
        $this->artisan('streams:sync');

        $stream = Stream::firstWhere('video_id', 'live1');
        $this->assertSame(100, $stream->viewers);
        $this->assertSame(300, $stream->peak_viewers);

        $this->fakeYouTube(playlist: ['live1'], videos: [$this->video('live1', started: '-2 hours', ended: '-1 minute')]);
        $this->artisan('streams:sync');

        $stream->refresh();
        $this->assertSame(StreamStatus::Ended, $stream->status);
        $this->assertNull($stream->viewers);
        $this->assertNotNull($stream->ended_at);
    }

    public function test_deleted_scheduled_stream_is_removed(): void
    {
        $channel = Channel::sole();
        $channel->update(['youtube_id' => 'UCpixie', 'uploads_playlist_id' => 'UUpixie']);
        Stream::factory()->for($channel)->upcoming()->create(['video_id' => 'gone1']);

        $this->fakeYouTube(playlist: [], videos: []);
        $this->artisan('streams:sync');

        $this->assertDatabaseMissing('streams', ['video_id' => 'gone1']);
    }

    public function test_hidden_viewer_count_records_no_snapshot(): void
    {
        $this->fakeYouTube(playlist: ['live1'], videos: [$this->video('live1', started: '-1 hour')]);

        $this->artisan('streams:sync');

        $stream = Stream::sole();
        $this->assertSame(StreamStatus::Live, $stream->status);
        $this->assertNull($stream->viewers);
        $this->assertSame(0, $stream->snapshots()->count());
    }

    public function test_add_command_resolves_and_rejects_unknown_handles(): void
    {
        Http::fake(['www.googleapis.com/youtube/v3/channels*' => Http::sequence()
            ->push(['items' => [[
                'id' => 'UCnew',
                'snippet' => ['title' => 'New One', 'thumbnails' => []],
                'contentDetails' => ['relatedPlaylists' => ['uploads' => 'UUnew']],
            ]]])
            ->push(['items' => []]),
        ]);

        $this->artisan('streams:add', ['handle' => 'NewOne'])->assertSuccessful();
        $this->assertDatabaseHas('channels', ['handle' => '@NewOne', 'youtube_id' => 'UCnew']);

        $this->artisan('streams:add', ['handle' => '@Nobody'])->assertFailed();
        $this->assertDatabaseMissing('channels', ['handle' => '@Nobody']);
    }

    public function test_remove_command_deletes_channel_and_history(): void
    {
        $channel = Channel::sole();
        Stream::factory()->for($channel)->create();

        $this->artisan('streams:remove', ['handle' => 'pixie'])
            ->expectsConfirmation('Delete @pixie and its 1 recorded streams and viewer history?', 'yes')
            ->assertSuccessful();

        $this->assertDatabaseCount('channels', 0);
        $this->assertDatabaseCount('streams', 0);
    }

    public function test_it_fails_clearly_without_an_api_key(): void
    {
        config(['services.youtube.key' => null]);

        $this->expectExceptionMessage('YOUTUBE_API_KEY is not set');

        $this->artisan('streams:sync');
    }

    /** @var list<string> */
    private array $playlist = [];

    /** @var list<array<string, mixed>> */
    private array $videos = [];

    private bool $faked = false;

    /**
     * Set what the fake API returns. Can be called again mid-test.
     *
     * @param  list<string>  $playlist
     * @param  list<array<string, mixed>>  $videos
     */
    private function fakeYouTube(array $playlist, array $videos): void
    {
        $this->playlist = $playlist;
        $this->videos = $videos;

        if ($this->faked) {
            return;
        }
        $this->faked = true;

        Http::fake([
            'www.googleapis.com/youtube/v3/channels*' => Http::response(['items' => [[
                'id' => 'UCpixie',
                'snippet' => ['title' => 'Pixie', 'thumbnails' => ['default' => ['url' => 'https://img/p.jpg']]],
                'contentDetails' => ['relatedPlaylists' => ['uploads' => 'UUpixie']],
            ]]]),
            'www.googleapis.com/youtube/v3/playlistItems*' => fn () => Http::response([
                'items' => array_map(fn ($id) => ['contentDetails' => ['videoId' => $id]], $this->playlist),
            ]),
            'www.googleapis.com/youtube/v3/videos*' => function (Request $request) {
                $ids = explode(',', $request['id']);

                return Http::response(['items' => array_values(array_filter($this->videos, fn ($v) => in_array($v['id'], $ids)))]);
            },
        ]);
    }

    /** @return array<string, mixed> */
    private function video(string $id, ?string $scheduled = null, ?string $started = null, ?string $ended = null, ?int $viewers = null): array
    {
        return [
            'id' => $id,
            'snippet' => ['title' => "Stream {$id}", 'thumbnails' => []],
            'liveStreamingDetails' => array_filter([
                'scheduledStartTime' => $scheduled ? now()->modify($scheduled)->toIso8601String() : null,
                'actualStartTime' => $started ? now()->modify($started)->toIso8601String() : null,
                'actualEndTime' => $ended ? now()->modify($ended)->toIso8601String() : null,
                'concurrentViewers' => $viewers !== null ? (string) $viewers : null,
            ]),
        ];
    }
}
