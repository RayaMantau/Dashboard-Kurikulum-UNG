<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $name = 'monev_reminder_reconciliations';
        $foreignKeys = ['monev_obligation_id' => 'monev_obligations', 'notification_id' => 'notifications', 'resolved_by' => 'users'];
        $sqlite = DB::getDriverName() === 'sqlite';
        if (! Schema::hasTable($name)) {
            Schema::create($name, function (Blueprint $table) use ($sqlite, $foreignKeys): void {
                $table->foreignId('monev_obligation_id');
                $table->foreignId('notification_id');
                $table->foreignId('resolved_by');
                $table->enum('decision', ['matched', 'unrelated']);
                $table->text('reason');
                $table->timestamp('resolved_at');
                $table->primary(['monev_obligation_id', 'notification_id'], 'monev_reconciliation_primary');
                if ($sqlite) {
                    foreach ($foreignKeys as $column => $parent) {
                        $table->foreign($column)->references('id')->on($parent)->restrictOnDelete();
                    }
                }
            });
        }
        if (! $sqlite) {
            foreach ($foreignKeys as $column => $parent) {
                if (! Schema::hasForeignKey($name, [$column])) {
                    Schema::table($name, fn (Blueprint $table) => $table->foreign($column)->references('id')->on($parent)->restrictOnDelete());
                }
            }
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('monev_reminder_reconciliations');
    }
};
