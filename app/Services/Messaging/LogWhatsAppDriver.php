<?php

namespace App\Services\Messaging;

use Illuminate\Support\Facades\Log;

/** Default until Meta Business verification is done: writes messages to the log. */
class LogWhatsAppDriver implements WhatsAppDriver
{
    public function sendTemplate(string $to, string $template, array $params): bool
    {
        Log::info('WhatsApp (log driver)', compact('to', 'template', 'params'));

        return true;
    }
}
