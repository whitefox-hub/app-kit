<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateNotificationSentTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('notification_sent', function (Blueprint $table) {
            $table->id();
            $table->foreignId('version_id')->constrained('notification_versions');
            $table->foreignId('to_user')->constrained('users');
            $table->enum('sent_status', ['pending', 'sent', 'failed'])->default('pending');
            $table->string('link')->nullable();
            // Datos del envío que completan el texto traducido (p. ej. el motivo de un rechazo de documentación).
            $table->json('params')->nullable();
            $table->text('error_message')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('notification_sent');
    }
}
