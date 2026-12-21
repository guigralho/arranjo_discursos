<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fields for the speaker rotation and the monthly offer to the partner congregation:
 * a speaker can be paused, a visiting slot can point to one of our own speakers,
 * and an arrangement remembers which speakers were offered and when.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('speakers', function (Blueprint $table) {
            $table->date('paused_until')->nullable()->after('phone');
            $table->string('pause_reason')->nullable()->after('paused_until');
        });

        Schema::table('receive_speakers', function (Blueprint $table) {
            $table->foreignId('speaker_id')->nullable()->after('speaker')->constrained('speakers');
        });

        Schema::table('schedules', function (Blueprint $table) {
            $table->timestamp('offer_sent_at')->nullable()->after('phone');
            $table->json('offered_speaker_ids')->nullable()->after('offer_sent_at');
        });
    }

    public function down(): void
    {
        Schema::table('schedules', function (Blueprint $table) {
            $table->dropColumn(['offer_sent_at', 'offered_speaker_ids']);
        });

        Schema::table('receive_speakers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('speaker_id');
        });

        Schema::table('speakers', function (Blueprint $table) {
            $table->dropColumn(['paused_until', 'pause_reason']);
        });
    }
};
