<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateNotificationVersionsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('notification_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('notification_id')->constrained('notifications');
            $table->enum('type', ['app', 'mail']);
            $table->string('subject', 100);
            $table->string('description', 200)->nullable();
            $table->text('content_html')->nullable();
            $table->foreignId('color_id')->nullable()->constrained('colors');
            $table->foreignId('icon_id')->nullable()->constrained('icons');
            $table->string('created_by', 12);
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
        Schema::dropIfExists('notification_versions');
    }
}
