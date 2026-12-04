<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('speeches', function (Blueprint $table) {
            $table->boolean('do_not_use')->default(false);
            $table->date('do_not_use_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('speeches', function (Blueprint $table) {
            $table->dropColumn(['do_not_use', 'do_not_use_until']);
        });
    }
};
