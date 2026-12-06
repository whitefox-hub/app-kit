<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateRoleViewsTable extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::create('role_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_module_id')->constrained('role_modules');
            $table->foreignId('view_id')->constrained('views');
            $table->tinyInteger('status')->default(0);
            $table->string('created_by', 12);
            $table->string('updated_by', 12)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->timestamp('updated_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('role_views');
    }
}
