<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('deleted_records', function (Blueprint $table) {
            $table->id();
            $table->string('model_type');
            $table->uuid('record_uuid');
            $table->timestamp('deleted_at', 6);
            $table->timestamps(6);

            $table->index(['model_type', 'deleted_at']);
            $table->unique(['model_type', 'record_uuid']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('deleted_records');
    }
};
