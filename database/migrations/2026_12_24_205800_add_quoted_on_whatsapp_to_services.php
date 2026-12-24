<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->boolean('quoted_on_whatsapp')->default(true)->after('is_active');
        });

        $pricedServiceIds = DB::table('pricing_starting_prices')
            ->select('service_id')
            ->groupBy('service_id')
            ->havingRaw('COUNT(DISTINCT property_type) >= 3')
            ->pluck('service_id');

        if ($pricedServiceIds->isNotEmpty()) {
            DB::table('services')
                ->whereIn('id', $pricedServiceIds)
                ->update(['quoted_on_whatsapp' => false]);
        }

        DB::table('services')
            ->where('slug', 'office-commercial')
            ->update(['quoted_on_whatsapp' => true]);
    }

    public function down(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn('quoted_on_whatsapp');
        });
    }
};
