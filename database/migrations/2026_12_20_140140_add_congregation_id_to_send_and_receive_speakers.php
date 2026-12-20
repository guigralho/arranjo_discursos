<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The SendSpeakers and ReceiveSpeakers models scope and stamp congregation_id, but no
 * migration ever created the column. Existing databases got it by hand, so this migration
 * only adds it where it is missing, then copies it from the parent schedule for rows
 * that still have none.
 */
return new class extends Migration
{
    /**
     * @var list<string>
     */
    private array $tables = ['send_speakers', 'receive_speakers'];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        foreach ($this->tables as $tableName) {
            if (! Schema::hasColumn($tableName, 'congregation_id')) {
                Schema::table($tableName, function (Blueprint $table) {
                    $table->string('congregation_id')->nullable()->after('id');
                });
            }

            DB::table($tableName)
                ->whereNull('congregation_id')
                ->whereNotNull('schedule_id')
                ->update([
                    'congregation_id' => DB::raw("(select schedules.congregation_id from schedules where schedules.id = {$tableName}.schedule_id)"),
                ]);
        }
    }

    /**
     * Intentionally irreversible: databases that already had the column before this
     * migration would lose their tenant data if down() dropped it.
     */
    public function down(): void
    {
        //
    }
};
