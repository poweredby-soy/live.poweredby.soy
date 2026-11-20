# Vegan streams

A one-screen board for a group of vegan YouTube streamers: who's live, the
combined audience right now, what's scheduled, and how the group's streaming
has grown over the year. It frames everything as a team effort: shared totals
lead, and every live channel gets an equal card.

The page updates itself every 15 seconds without reloading.

## Setup

1. Google Cloud console: create a project, enable **YouTube Data API v3**,
   create an **API key** (restrict it to that API).
2. `cp .env.example .env` and set `YOUTUBE_API_KEY`.
3. `composer install && npm ci && npm run build && php artisan key:generate && php artisan migrate`
4. Follow channels, then `php artisan streams:sync` once to check it works.
5. Cron, so the scheduler runs the full sync every 2 minutes and the live
   viewer poll every 30 seconds:

   ```
   * * * * * cd /path/to/vegan-streams && php artisan schedule:run >> /dev/null 2>&1
   ```

## Channels

```
php artisan streams:add @SomeChannel      # checks the handle exists on YouTube
php artisan streams:remove @SomeChannel   # also deletes its recorded history
php artisan streams:channels              # list, with a quota estimate
```

## Past streams

YouTube doesn't keep concurrent viewer counts after a stream ends, so peak
and average viewers only exist from when tracking started. Total views
(live + replay) are available for any past stream:

```
php artisan streams:backfill --months=12            # all channels
php artisan streams:backfill --channel=@SomeChannel # e.g. after streams:add
```

It costs about 2 units per 50 uploads. The regular sync keeps refreshing
total views hourly for streams that ended in the last 7 days.

## Quota

Each full sync costs 1 unit per channel (uploads playlist) plus 1 unit per 50
upcoming/live videos, so roughly `(channels + 1) × 720` units a day at the
2-minute interval. The live poll costs 1 unit per call and only calls the API
while someone is live: at most 2,880 units a day. The free quota is 10,000, which leaves room for about 8 channels
with the live poll running all day; past that, discovery needs a cheaper source (e.g. the channel RSS
feeds) or a longer interval.

## Caveats

- If a streamer hides their live viewer count, there's nothing to record.
- Unscheduled streams show up on the next sync (within 2 minutes).
- Daily history starts the day you deploy.
