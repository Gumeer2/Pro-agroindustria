<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('operator_pre_checklists', function (Blueprint $table) {
            $table->id();
            $table->string('operator_name');
            $table->string('economic_number')->nullable();
            $table->string('transport_line');
            $table->foreignId('client_id')->nullable()->constrained('clients')->nullOnDelete();
            $table->string('client_name');
            $table->string('tractor_plate');
            $table->string('tractor_plate_photo')->nullable();
            $table->string('trailer_plate_1');
            $table->string('trailer_plate_1_photo')->nullable();
            $table->boolean('is_full')->default(false);
            $table->string('trailer_plate_2')->nullable();
            $table->string('trailer_plate_2_photo')->nullable();
            $table->date('inspection_date');
            $table->string('inspection_time', 10);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('operator_pre_checklists');
    }
};
