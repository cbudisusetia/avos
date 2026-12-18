<?php

namespace App\Services\Messaging;

interface WhatsAppDriver
{
    /**
     * Send an approved template message. $params fill {{1}}, {{2}}… in the template body.
     * Returns true when accepted by the provider.
     */
    public function sendTemplate(string $to, string $template, array $params): bool;
}
