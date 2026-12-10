<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contribuição de evento por aluno: cada matrícula tem a própria participação e a própria cobrança
 * (irmãos não somam). O evento ganha a data em que acontece, para aparecer na agenda do portal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table): void {
            $table->dateTime('starts_at')->nullable()->after('description')->comment('Data e hora do evento (agenda do portal)');
        });

        Schema::table('event_participants', function (Blueprint $table): void {
            $table->foreignId('enrollment_id')->nullable()->after('customer_id')->constrained()->cascadeOnDelete();
            $table->index('customer_id');
        });

        Schema::table('event_participants', function (Blueprint $table): void {
            $table->dropUnique(['event_id', 'customer_id']);
            $table->unique(['event_id', 'enrollment_id']);
        });
    }

    public function down(): void
    {
        Schema::table('event_participants', function (Blueprint $table): void {
            $table->dropUnique(['event_id', 'enrollment_id']);
            $table->unique(['event_id', 'customer_id']);
        });

        Schema::table('event_participants', function (Blueprint $table): void {
            $table->dropIndex(['customer_id']);
            $table->dropConstrainedForeignId('enrollment_id');
        });

        Schema::table('events', function (Blueprint $table): void {
            $table->dropColumn('starts_at');
        });
    }
};
