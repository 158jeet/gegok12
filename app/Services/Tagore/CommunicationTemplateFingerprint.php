<?php

namespace App\Services\Tagore;

class CommunicationTemplateFingerprint
{
    public static function calculate(object $template): string
    {
        $snapshot = [
            'institution_id' => $template->institution_id ?? null,
            'channel' => $template->channel ?? null,
            'provider' => $template->provider ?? null,
            'name' => $template->name ?? null,
            'subject' => $template->subject ?? null,
            'body' => $template->body ?? null,
            'language' => $template->language ?? null,
            'provider_template_id' => $template->provider_template_id ?? null,
            'dlt_entity_id' => $template->dlt_entity_id ?? null,
            'dlt_template_id' => $template->dlt_template_id ?? null,
            'sender_id' => $template->sender_id ?? null,
        ];

        return hash('sha256', json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }
}
