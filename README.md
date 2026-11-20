# Vegan streams

Shows which of a few YouTube channels are live, what's scheduled, current
viewers, and viewers per day (collected by polling, since YouTube keeps no
history you can query).

## Setup

1. Google Cloud console: create a project, enable **YouTube Data API v3**,
   create an **API key** (restrict it to that API).
2. `cp .env.example .env`, set `YOUTUBE_API_KEY`, adjust `STREAM_CHANNELS`.
3. `composer install && npm ci && npm run build && php artisan key:generate && php artisan migrate`
4. `php artisan streams:sync` once to check it works.
5. Cron, so the scheduler syncs every 2 minutes:

   ```
   * * * * * cd /path/to/vegan-streams && php artisan schedule:run >> /dev/null 2>&1
   ```

## Quota

Each sync costs 1 unit per channel (uploads playlist) plus 1 unit per 50
upcoming/live videos. Three channels every 2 minutes is about 2,900 of the
free 10,000 units a day.

## Caveats

- If a streamer hides their live viewer count, there's nothing to record.
- Unscheduled streams show up on the next sync (within 2 minutes).
- Daily history starts the day you deploy.
