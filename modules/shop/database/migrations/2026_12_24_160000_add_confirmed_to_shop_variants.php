<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shop_variants', function (Blueprint $table) {
            $table->jsonb('confirmed')->nullable();
        });

        // Nobody kept who set the present prices. They count as confirmed: visitors saw them, and the limit starts from them.
        DB::statement(<<<'SQL'
            update shop_variants set confirmed = jsonb_build_object(
                'price', price,
                'sale_price', sale_price,
                'sale_from', to_char(sale_from, 'YYYY-MM-DD"T"HH24:MI:SS"+00:00"'),
                'sale_until', to_char(sale_until, 'YYYY-MM-DD"T"HH24:MI:SS"+00:00"')
            )
            where price is not null
            SQL);
    }

    public function down(): void
    {
        Schema::dropColumns('shop_variants', 'confirmed');
    }
};
