<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('curricula', 'update_type')) {
            Schema::table('curricula', fn (Blueprint $table) => $table->string('update_type', 32)->nullable());
        }
        if (! Schema::hasColumn('curricula', 'update_reason')) {
            Schema::table('curricula', fn (Blueprint $table) => $table->text('update_reason')->nullable());
        }
        if (! Schema::hasColumn('documents', 'copied_for_update')) {
            Schema::table('documents', fn (Blueprint $table) => $table->boolean('copied_for_update')->default(false));
        }
    }

    public function down(): void
    {
        Schema::table('documents', fn (Blueprint $table) => $table->dropColumn('copied_for_update'));
        Schema::table('curricula', fn (Blueprint $table) => $table->dropColumn(['update_type', 'update_reason']));
    }
};
