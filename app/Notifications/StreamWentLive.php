<?php

namespace App\Notifications;

use App\Models\Stream;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class StreamWentLive extends Notification
{
    public function __construct(public readonly Stream $stream) {}

    /** @return list<class-string> */
    public function via(object $notifiable): array
    {
        return [WebPushChannel::class];
    }

    public function toWebPush(object $notifiable): WebPushMessage
    {
        $message = (new WebPushMessage)
            ->title($this->stream->channel->displayName().' is live')
            ->body($this->stream->title)
            ->tag('live-'.$this->stream->video_id)
            ->data(['url' => $this->stream->url()])
            ->options(['TTL' => 3600, 'urgency' => 'high']);

        if ($this->stream->channel->thumbnail_url) {
            $message->icon($this->stream->channel->thumbnail_url);
        }

        return $message;
    }
}
