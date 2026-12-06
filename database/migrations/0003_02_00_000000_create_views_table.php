<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateViewsTable extends Migration
{
    /**
     * Run the migrations.
     * @return void
     */
    public function up()
    {
        Schema::create('views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('component_id')->constrained('components');
            $table->foreignId('module_id')->constrained('modules');
            $table->foreignId('parent_id')->nullable()->constrained('views');
            $table->string('name', 45);
            $table->string('description')->nullable();
            $table->string('icon', 45)->nullable();
            $table->tinyInteger('in_sidebar')->default(0);
            $table->unsignedSmallInteger('order');
            $table->boolean('with_subviews')->default(false);
            $table->tinyInteger('status')->default(0);
            $table->string('created_by', 12);
            $table->string('updated_by', 12)->nullable();
            $table->string('deleted_by', 12)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->nullable();
            $table->softDeletes();

            $table->unique(['module_id', 'parent_id', 'name', 'deleted_at']);
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::drop('views');
    }
}
