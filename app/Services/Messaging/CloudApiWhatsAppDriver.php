<?php

namespace App\Services\Messaging;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Official WhatsApp Cloud API (Meta). Business-initiated messages must use
 * templates approved in WhatsApp Manager (category "utility").
 */
class CloudApiWhatsAppDriver implements WhatsAppDriver
{
    public function __construct(private string $token, private string $phoneNumberId, private string $version = 'v23.0', private string $language = 'id') {}

    public function sendTemplate(string $to, string $template, array $params): bool
    {
        $response = Http::withToken($this->token)->timeout(15)
            ->post("https://graph.facebook.com/{$this->version}/{$this->phoneNumberId}/messages", [
                'messaging_product' => 'whatsapp',
                'to' => self::normalize($to),
                'type' => 'template',
                'template' => [
                    'name' => $template,
                    'language' => ['code' => $this->language],
                    'components' => [[
                        'type' => 'body',
                        'parameters' => array_map(fn ($p) => ['type' => 'text', 'text' => (string) $p], array_values($params)),
                    ]],
                ],
            ]);
        if (! $response->successful()) {
            Log::warning('WhatsApp send failed', ['to' => $to, 'template' => $template, 'status' => $response->status(), 'body' => $response->json()]);
        }

        return $response->successful();
    }

    /** 0812-3456-789 → 628123456789 */
    public static function normalize(string $number): string
    {
        $digits = preg_replace('/\D+/', '', $number);

        return str_starts_with($digits, '0') ? '62'.substr($digits, 1) : $digits;
    }
}
