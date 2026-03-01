<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use App\Models\WhatsAppIntegration;
use App\Models\WhatsAppChat;
use App\Models\WhatsAppMessage;

class WhatsAppChatSeeder extends Seeder
{
    /**
     * Seed chats and messages for each dummy company.
     */
    public function run(): void
    {
        // clean up existing seeded data
        WhatsAppChat::where('company_id', 'like', 'seed_%')->delete();
        WhatsAppMessage::where('company_id', 'like', 'seed_%')->delete();

        $companies = WhatsAppIntegration::where('company_id', 'like', 'seed_%')->get();

        foreach ($companies as $integration) {
            $chat = WhatsAppChat::create([
                'company_id'                     => $integration->company_id,
                'integration_id'                 => $integration->id,
                'agent_id'                       => $integration->agent_id ?? null,
                'user_phone'                     => '919999999999',
                'user_name'                      => 'Sample User',
                'channel'                        => 'whatsapp',
                'status'                         => 'active',
                'last_message_at'                => now(),
                'conversation_window_expires_at' => now()->addHours(24),
                'metadata'                       => [],
            ]);

            // inbound message (user prompt)
            WhatsAppMessage::create([
                'chat_id'        => $chat->id,
                'company_id'     => $integration->company_id,
                'wa_message_id'  => 'wamid.inbound.' . uniqid(),
                'direction'      => 'inbound',
                'sender_phone'   => $chat->user_phone,
                'recipient_phone'=> $integration->display_phone_number,
                'message_type'   => 'text',
                'content'        => 'Hello there!',
                'status'         => 'received',
                'is_prompt'      => true,
                'metadata'       => [],
            ]);

            // outbound dummy reply
            WhatsAppMessage::create([
                'chat_id'        => $chat->id,
                'company_id'     => $integration->company_id,
                'direction'      => 'outbound',
                'sender_phone'   => $integration->display_phone_number,
                'recipient_phone'=> $chat->user_phone,
                'message_type'   => 'text',
                'content'        => 'This is a dummy reply from the system.',
                'status'         => 'sent',
                'is_prompt'      => false,
                'ai_response'    => 'This is a dummy reply from the system.',
                'metadata'       => [],
            ]);
        }
    }
}
