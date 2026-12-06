<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Migrations\Migration;

class CreateRoleViewActionsTable extends Migration
{
    /**
     * Run the migrations.
     * @return void
     */
    public function up()
    {
        Schema::create('role_view_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('role_view_id')->constrained('role_views');
            $table->foreignId('action_id')->constrained('actions');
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
        Schema::drop('role_view_actions');
    }
}
