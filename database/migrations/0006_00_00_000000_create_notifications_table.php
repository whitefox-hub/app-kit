<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateNotificationsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->string('code', 50)->nullable()->unique();
            $table->boolean('system')->default(false);
            $table->enum('type', ['app', 'mail']);
            $table->string('subject', 100);
            $table->string('description', 200)->nullable();
            $table->text('content_html')->nullable();
            $table->foreignId('color_id')->nullable()->constrained('colors');
            $table->foreignId('icon_id')->nullable()->constrained('icons');
            $table->tinyInteger('status')->default(0);
            $table->string('created_by', 12);
            $table->string('updated_by', 12)->nullable();
            $table->string('deleted_by', 12)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->nullable();
            $table->softDeletes();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('notifications');
    }
}
