<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // The dashboard counts the unread messages.
        DB::statement('create index contact_messages_unread_index on contact_messages (id) where read_at is null');
    }

    public function down(): void
    {
        DB::statement('drop index contact_messages_unread_index');
    }
};
