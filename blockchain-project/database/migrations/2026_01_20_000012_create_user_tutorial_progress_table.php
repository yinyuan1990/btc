<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateUserTutorialProgressTable extends Migration
{
    public function up()
    {
        Schema::create('user_tutorial_progress', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('tutorial_id');
            $table->tinyInteger('completed')->default(0);
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            
            $table->unique(['user_id', 'tutorial_id'], 'user_tutorial');
            $table->index('user_id');
        });
    }

    public function down()
    {
        Schema::dropIfExists('user_tutorial_progress');
    }
}
