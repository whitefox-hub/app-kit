<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;


class CreateModulesTable extends Migration
{
    /**
     * Run the migrations.
     * @return void
     */
    public function up()
    {
        Schema::create('modules', function (Blueprint $table) {
            $table->id();
            $table->string('name', 45);
            $table->string('description')->nullable();
            $table->string('icon', 45)->nullable();
            $table->string('location', 45);
            $table->enum('position', ['top','middle','bottom','hidden']);
            $table->unsignedSmallInteger('order');
            $table->tinyInteger('status')->default(0);
            $table->string('created_by', 12);
            $table->string('updated_by', 12)->nullable();
            $table->string('deleted_by', 12)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->nullable();
            $table->softDeletes();

            $table->unique(['name', 'deleted_at']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('modules');
    }
}
