<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        Schema::create('bug_mute_rules', function (Blueprint $table) {
            $table->id();
            $table->string('type', 32);
            $table->longText('value');
            $table->string('match_mode', 16)->nullable();
            $table->integer('line')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'type']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('bug_mute_rules');
    }
};