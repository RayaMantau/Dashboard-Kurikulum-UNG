<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $name = 'monev_reminder_deliveries';
        $foreignKeys = [
            'monev_delivery_obligation_fk' => ['monev_obligation_id', 'monev_obligations'],
            'monev_delivery_recipient_fk' => ['recipient_id', 'users'],
            'monev_delivery_notice_fk' => ['notification_id', 'notifications'],
        ];
        $sqlite = DB::getDriverName() === 'sqlite';

        if (! Schema::hasTable($name)) {
            Schema::create($name, function (Blueprint $table) use ($foreignKeys, $sqlite): void {
                $table->foreignId('monev_obligation_id');
                $table->string('event_type', 32);
                $table->foreignId('recipient_id');
                $table->foreignId('notification_id');
                $table->timestamp('created_at');
                $table->primary(['monev_obligation_id', 'event_type', 'recipient_id']);
                if ($sqlite) {
                    foreach ($foreignKeys as $key => [$column, $parent]) {
                        $table->foreign($column, $key)->references('id')->on($parent)->restrictOnDelete();
                    }
                }
            });
        }
        if (! Schema::hasIndex($name, 'monev_delivery_notice_unique')) {
            Schema::table($name, fn (Blueprint $table) => $table->unique('notification_id', 'monev_delivery_notice_unique'));
        }
        if (! $sqlite) {
            foreach ($foreignKeys as $key => [$column, $parent]) {
                if (! Schema::hasForeignKey($name, $key)) {
                    Schema::table($name, fn (Blueprint $table) => $table->foreign($column, $key)->references('id')->on($parent)->restrictOnDelete());
                }
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('monev_reminder_deliveries');
    }
};
