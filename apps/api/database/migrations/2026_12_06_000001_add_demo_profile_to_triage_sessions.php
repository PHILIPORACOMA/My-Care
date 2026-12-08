<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Additive demo fields; old clients and existing sessions remain valid. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('triage_sessions', function (Blueprint $table): void {
            $table->char('patient_number', 16)->nullable()->index();
            $table->string('age_band', 5)->nullable();
            $table->string('gender', 20)->nullable();
            $table->string('economic_group', 10)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('triage_sessions', function (Blueprint $table): void {
            $table->dropIndex(['patient_number']);
            $table->dropColumn(['patient_number', 'age_band', 'gender', 'economic_group']);
        });
    }
};
