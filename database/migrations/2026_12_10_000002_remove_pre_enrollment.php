<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A pré-matrícula deixou de ser usada: fichas, contatos e vagas são APAGADOS, sem volta (faça backup antes).
 * A única coisa aproveitada é a taxa de matrícula das vagas, que passa para "Valores padrão" do ano letivo.
 * Continuam: o ano letivo de turmas e planos e o vínculo da matrícula com a do ano anterior.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('admission_offers')->whereNotNull('enrollment_fee')->orderBy('id')->get()
            // Duas vagas da mesma série (ex.: manhã e tarde) com o mesmo valor viram um item só
            ->unique(fn (object $offer): string => implode('|', [
                $offer->academic_year_id, $offer->level_id, mb_strtolower((string) $offer->grade_label), $offer->enrollment_fee,
            ]))
            ->each(fn (object $offer) => DB::table('school_items')->insert([
                'academic_year_id' => $offer->academic_year_id,
                'level_id' => $offer->level_id,
                'grade_label' => $offer->grade_label,
                'kind' => 'enrollment_fee',
                'name' => 'Taxa de matrícula - '.$offer->name,
                'amount' => $offer->enrollment_fee,
                'is_active' => $offer->is_active,
                'sort_order' => $offer->sort_order,
                'created_at' => now(),
                'updated_at' => now(),
            ]));

        Schema::dropIfExists('pre_enrollment_contacts');
        Schema::dropIfExists('pre_enrollments');
        Schema::dropIfExists('admission_offers');

        Schema::table('academic_years', fn (Blueprint $table) => $table->dropColumn([
            'admissions_open', 'admissions_starts_at', 'admissions_ends_at', 'admissions_notes',
        ]));
    }

    public function down(): void
    {
        // Sem volta: os dados foram apagados. Para recuperar, restaure o backup do banco.
    }
};
