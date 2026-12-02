<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('shipment_orders')) {
            Schema::table('shipment_orders', function (Blueprint $table) {
                if (!Schema::hasColumn('shipment_orders', 'bag_size')) {
                    $table->string('bag_size', 50)->nullable()->after('sacks_count');
                }
                if (!Schema::hasColumn('shipment_orders', 'bag_type')) {
                    $table->string('bag_type', 100)->nullable()->after('bag_size');
                }
                if (!Schema::hasColumn('shipment_orders', 'transpaleo_from_order_id')) {
                    $table->uuid('transpaleo_from_order_id')->nullable()->after('sampling_completed_at');
                }
                if (!Schema::hasColumn('shipment_orders', 'transpaleo_to_order_id')) {
                    $table->uuid('transpaleo_to_order_id')->nullable()->after('transpaleo_from_order_id');
                }
                if (!Schema::hasColumn('shipment_orders', 'transpaleo_at')) {
                    $table->timestamp('transpaleo_at')->nullable()->after('transpaleo_to_order_id');
                }
                if (!Schema::hasColumn('shipment_orders', 'transpaleo_by')) {
                    $table->unsignedBigInteger('transpaleo_by')->nullable()->after('transpaleo_at');
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('shipment_orders')) {
            Schema::table('shipment_orders', function (Blueprint $table) {
                $cols = [
                    'bag_size',
                    'bag_type',
                    'transpaleo_from_order_id',
                    'transpaleo_to_order_id',
                    'transpaleo_at',
                    'transpaleo_by',
                ];
                foreach ($cols as $col) {
                    if (Schema::hasColumn('shipment_orders', $col)) {
                        $table->dropColumn($col);
                    }
                }
            });
        }
    }
};
