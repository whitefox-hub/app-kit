<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lang_overrides', function (Blueprint $table) {
            $table->id();
            $table->string('component_key', 120);
            $table->string('locale', 10);
            $table->string('key', 255);
            $table->json('value')->nullable();
            $table->json('base')->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();

            $table->unique(['component_key', 'locale', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lang_overrides');
    }
};
