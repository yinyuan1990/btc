<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

class CreateTutorialsTable extends Migration
{
    public function up()
    {
        Schema::create('tutorials', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('title', 100);
            $table->integer('step')->comment('步骤序号');
            $table->text('content')->comment('教程内容(HTML)');
            $table->string('video_url', 255)->nullable()->comment('视频URL');
            $table->string('thumbnail_url', 255)->nullable()->comment('缩略图URL');
            $table->integer('sort_order')->default(0);
            $table->tinyInteger('is_active')->default(1);
            $table->timestamps();
            
            $table->index('step');
            $table->index('sort_order');
        });
    }

    public function down()
    {
        Schema::dropIfExists('tutorials');
    }
}
