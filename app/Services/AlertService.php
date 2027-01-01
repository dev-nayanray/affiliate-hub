<?php

namespace App\Services;

use App\Models\AlertEvent;
use App\Models\Connection;
use App\Support\Scrubber;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** Sends alerts by email and Telegram, whichever is set in .env, and keeps a record of each. */
class AlertService
{
    public function send(?Connection $connection, string $level, string $title, string $body = ''): AlertEvent
    {
        $body = Scrubber::text($body);
        $channels = [];

        if ($to = config('hub.alerts.mail_to')) {
            try {
                Mail::raw($body, fn ($m) => $m->to($to)->subject('[Affiliate Hub] '.$title));
                $channels[] = 'mail';
            } catch (Throwable $e) {
                Log::warning('Alert mail failed: '.Scrubber::text($e->getMessage()));
            }
        }

        $token = config('hub.alerts.telegram_bot_token');
        $chat = config('hub.alerts.telegram_chat_id');
        if ($token && $chat) {
            try {
                Http::timeout(15)->post("https://api.telegram.org/bot{$token}/sendMessage", [
                    'chat_id' => $chat,
                    'text' => "{$title}\n{$body}",
                ])->throw();
                $channels[] = 'telegram';
            } catch (Throwable $e) {
                Log::warning('Alert Telegram failed: '.Scrubber::text($e->getMessage()));
            }
        }

        return AlertEvent::create([
            'connection_id' => $connection?->id,
            'level' => $level,
            'title' => $title,
            'body' => $body,
            'channels' => $channels,
        ]);
    }
}
