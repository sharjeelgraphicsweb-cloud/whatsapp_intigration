<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;
use MongoDB\Laravel\Schema\Blueprint;

return new class extends Migration
{
    /**
     * Create MongoDB indexes for WhatsApp collections.
     *
     * MongoDB doesn't require explicit collection creation,
     * but indexes are critical for query performance.
     */
    public function up(): void
    {
        // ── whatsapp_integrations indexes ───────────────────
        Schema::connection('mongodb')
            ->table('whatsapp_integrations', function (Blueprint $collection) {
                // Unique: one integration per company
                $collection->unique(['company_id', 'type']);

                // Fast lookup by phone_number_id (used in webhook processing)
                $collection->index('phone_number_id');

                // Filter by status
                $collection->index('status');

                // Compound: phone_number_id + status (most common query)
                $collection->index(['phone_number_id', 'status']);
            });

        // ── whatsapp_chats indexes ──────────────────────────
        Schema::connection('mongodb')
            ->table('whatsapp_chats', function (Blueprint $collection) {
                // Find chat by company + integration + phone (most common query)
                $collection->index(['company_id', 'integration_id', 'user_phone']);

                // Filter by company
                $collection->index('company_id');

                // Filter by user phone
                $collection->index('user_phone');

                // Filter by status
                $collection->index('status');

                // Sort by last message
                $collection->index('last_message_at');
            });

        // ── whatsapp_messages indexes ───────────────────────
        Schema::connection('mongodb')
            ->table('whatsapp_messages', function (Blueprint $collection) {
                // Deduplication: unique WhatsApp message ID
                $collection->unique('wa_message_id');

                // Messages by chat (most common query)
                $collection->index('chat_id');

                // Messages by company
                $collection->index('company_id');

                // Filter by direction
                $collection->index(['chat_id', 'direction']);

                // Sort by creation time
                $collection->index(['chat_id', 'created_at']);
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::connection('mongodb')
            ->table('whatsapp_integrations', function (Blueprint $collection) {
                $collection->dropIndex(['company_id_1_type_1']);
                $collection->dropIndex(['phone_number_id_1']);
                $collection->dropIndex(['status_1']);
                $collection->dropIndex(['phone_number_id_1_status_1']);
            });

        Schema::connection('mongodb')
            ->table('whatsapp_chats', function (Blueprint $collection) {
                $collection->dropIndex(['company_id_1_integration_id_1_user_phone_1']);
                $collection->dropIndex(['company_id_1']);
                $collection->dropIndex(['user_phone_1']);
                $collection->dropIndex(['status_1']);
                $collection->dropIndex(['last_message_at_1']);
            });

        Schema::connection('mongodb')
            ->table('whatsapp_messages', function (Blueprint $collection) {
                $collection->dropIndex(['wa_message_id_1']);
                $collection->dropIndex(['chat_id_1']);
                $collection->dropIndex(['company_id_1']);
                $collection->dropIndex(['chat_id_1_direction_1']);
                $collection->dropIndex(['chat_id_1_created_at_1']);
            });
    }
};
