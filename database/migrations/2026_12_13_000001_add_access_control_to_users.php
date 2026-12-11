<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // Senha provisória (gerada pela secretaria): troca obrigatória no próximo acesso
            $table->boolean('must_change_password')->default(false)->after('password');
            // Acesso bloqueado (professor que saiu da escola), sem apagar o histórico
            $table->timestamp('blocked_at')->nullable()->after('must_change_password');
        });

        // Quem tem disciplina numa turma passa a ter a turma (chamada, diário e alunos)
        DB::table('classroom_subject_teacher')
            ->join('classroom_subject', 'classroom_subject.id', '=', 'classroom_subject_teacher.classroom_subject_id')
            ->select('classroom_subject.classroom_id', 'classroom_subject_teacher.teacher_id')
            ->distinct()
            ->get()
            ->each(function ($row): void {
                DB::table('classroom_teacher')->insertOrIgnore([
                    'classroom_id' => $row->classroom_id,
                    'teacher_id' => $row->teacher_id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn(['must_change_password', 'blocked_at']);
        });
    }
};
