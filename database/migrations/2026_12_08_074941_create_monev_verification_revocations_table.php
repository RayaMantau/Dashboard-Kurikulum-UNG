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
        $name = 'monev_verification_revocations';
        $foreignKeys = ['id' => 'monev_verifications', 'revoked_by' => 'users'];
        $sqlite = DB::getDriverName() === 'sqlite';
        if (! Schema::hasTable($name)) {
            Schema::create($name, function (Blueprint $table) use ($sqlite, $foreignKeys): void {
                $table->unsignedBigInteger('id')->primary();
                $table->foreignId('revoked_by');
                $table->text('reason');
                $table->timestamp('revoked_at');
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
        Schema::dropIfExists('monev_verification_revocations');
    }
};
