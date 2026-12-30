<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Invitations of our speakers (pending, invited, confirmed, declined) with the token of the link they answer by,
 * and visits that did not happen, which free the theme again.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('send_speakers', function (Blueprint $table) {
            $table->string('status', 16)->default('pending')->after('speech_id');
            $table->timestamp('invited_at')->nullable()->after('status');
            $table->timestamp('responded_at')->nullable()->after('invited_at');
            $table->uuid('response_token')->nullable()->unique()->after('responded_at');
        });

        Schema::table('receive_speakers', function (Blueprint $table) {
            $table->boolean('is_cancelled')->default(false)->after('is_guest');
        });

        DB::table('send_speakers')
            ->whereNotNull('speaker_id')
            ->where('date', '<', now()->toDateString())
            ->update(['status' => 'confirmed']);

        DB::table('send_speakers')
            ->whereNotNull('speaker_id')
            ->where('date', '>=', now()->toDateString())
            ->pluck('id')
            ->each(fn (int $id) => DB::table('send_speakers')->where('id', $id)->update(['response_token' => (string) Str::uuid()]));
    }

    public function down(): void
    {
        Schema::table('send_speakers', function (Blueprint $table) {
            $table->dropUnique(['response_token']);
            $table->dropColumn(['status', 'invited_at', 'responded_at', 'response_token']);
        });

        Schema::table('receive_speakers', function (Blueprint $table) {
            $table->dropColumn('is_cancelled');
        });
    }
};
