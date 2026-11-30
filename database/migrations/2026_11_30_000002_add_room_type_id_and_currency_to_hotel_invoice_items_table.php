<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('hotel_invoice_items', function (Blueprint $table) {
            $table->foreignId('room_type_id')
                ->nullable()
                ->after('hotel_id')
                ->constrained('hotel_room_types')
                ->nullOnDelete();
            $table->string('currency', 3)->default('SAR')->after('subtotal_idr');
        });
    }

    public function down(): void
    {
        Schema::table('hotel_invoice_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('room_type_id');
            $table->dropColumn('currency');
        });
    }
};
