# live.poweredby.soy

Live at **https://live.poweredby.soy**

A one-screen board for a group of vegan YouTube streamers: who's live, the
combined audience right now, what's scheduled, and how the group's streaming
has grown over the year. It frames everything as a team effort: shared totals
lead, and every live channel gets an equal card.

The page updates itself every 15 seconds without reloading. Visitors can
turn on browser notifications to hear when a streamer goes live.

## Setup

1. Google Cloud console: create a project, enable **YouTube Data API v3**,
   create an **API key** (restrict it to that API).
2. `cp .env.example .env` and set `YOUTUBE_API_KEY`.
3. `composer install && npm ci && npm run build && php artisan key:generate && php artisan migrate`
4. `php artisan webpush:vapid` once, for the browser notification keys. Keep
   them: changing them later silently breaks every existing subscription.
5. `php artisan streams:sync` once: it looks up the channels in
   `config/streams.php` and backfills their past streams.
6. Cron, so the scheduler runs the full sync every 2 minutes and the live
   viewer poll every 30 seconds:

   ```
   * * * * * cd /path/to/vegan-streams && php artisan schedule:run >> /dev/null 2>&1
   ```

## Channels

The streamers are listed in `config/streams.php`:

```php
'channels' => [
    '@VeganPixieWarrior',
    '@ThatChipGuy',
    // ...
],
```

To add one, add its YouTube handle and deploy. The next sync looks it up
and backfills its last 12 months of streams (`backfill_months`). To remove
one, delete the line: it leaves the board, but its recorded history stays
in the database in case it comes back.

`php artisan streams:channels` shows each configured channel's status and
the expected quota use.

## Past streams

YouTube doesn't keep concurrent viewer counts after a stream ends, so peak
and average viewers only exist from when tracking started. Total views
(live + replay) are available for any past stream:

```
php artisan streams:backfill --months=12            # all channels
php artisan streams:backfill --channel=@SomeChannel # one channel
```

New channels are backfilled automatically on their first sync; run this
to go further back or refresh old view counts. It costs about 2 units per
50 uploads. The regular sync keeps refreshing
total views hourly for streams that ended in the last 7 days.

## Quota

New streams are found through each channel's free RSS feed. YouTube caches
those feeds for a few minutes, so each channel also gets the paid uploads
check (1 unit) every 10 minutes, and right away if its feed fails.

Per day, roughly:

- 720 units: the batched lookup of live/scheduled videos every 2 minutes
- 144 units per channel: the 10-minute uploads check
- up to 2,880 units: the 30-second live poll, only while someone is live

So 11 channels is about 5,200 of the free 10,000, with room for about 40
channels. `php artisan streams:channels` shows the current estimate.

## Caveats

- If a streamer hides their live viewer count, there's nothing to record.
- Scheduled streams show up within 2 minutes. A stream started without
  being scheduled can take up to 10 minutes, because of RSS feed caching.
- Daily history starts the day you deploy.
