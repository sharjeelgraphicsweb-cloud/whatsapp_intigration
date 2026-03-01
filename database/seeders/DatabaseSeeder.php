<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Database\Seeders\WhatsAppIntegrationSeeder;
use Database\Seeders\WhatsAppChatSeeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Only seed a relational user if the default connection supports it.
        // In our development setup the default is mongodb, so skip user creation
        // to avoid driver errors.
        if (config('database.default') !== 'mongodb') {
            // User::factory(10)->create();
            User::factory()->create([
                'name' => 'Test User',
                'email' => 'test@example.com',
            ]);
        }

        // seed our dummy WhatsApp integration records
        $this->call(WhatsAppIntegrationSeeder::class);

        // also create sample chats/messages so the company_id can return a reply
        $this->call(WhatsAppChatSeeder::class);
    }
}
