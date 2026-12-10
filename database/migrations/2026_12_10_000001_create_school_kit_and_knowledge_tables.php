<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Conteúdo que a secretaria cadastra para o kit da matrícula e, depois, para o assistente do WhatsApp
 * (docs/AUTOMACAO_ATENDIMENTO_WHATSAPP.md, Fase 1 e Fase 1B): valores padrão do ano (livros, fardamento,
 * taxas), base de conhecimento, documentos para envio e os textos do guia do aluno no ano letivo.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('academic_years', function (Blueprint $table) {
            $table->text('kit_welcome')->nullable()->comment('guia do aluno: texto de boas-vindas, com variáveis');
            $table->text('kit_routine')->nullable()->comment('guia do aluno: rotina escolar, com variáveis');
        });

        Schema::create('school_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->constrained()->cascadeOnDelete();
            $table->foreignId('level_id')->nullable()->constrained()->nullOnDelete()->comment('vazio: vale para todos os níveis');
            $table->string('grade_label', 60)->nullable()->comment('série, ex.: 3º ano; vazio: todas do nível');
            $table->string('kind', 20)->comment('book, uniform, material ou fee');
            $table->string('name');
            $table->decimal('amount', 10, 2);
            $table->json('sizes')->nullable()->comment('tamanhos disponíveis do fardamento, só informativo');
            $table->boolean('required')->default(true);
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['academic_year_id', 'is_active']);
        });

        Schema::create('knowledge_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->nullable()->constrained()->nullOnDelete()->comment('vazio: vale para qualquer ano');
            $table->json('level_ids')->nullable()->comment('vazio: vale para todos os níveis');
            $table->string('category', 30);
            $table->string('question');
            $table->text('answer');
            $table->date('valid_until')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['is_active', 'category']);
        });

        Schema::create('assistant_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('academic_year_id')->nullable()->constrained()->nullOnDelete()->comment('vazio: vale para qualquer ano');
            $table->foreignId('level_id')->nullable()->constrained()->nullOnDelete()->comment('vazio: vale para todos os níveis');
            $table->string('grade_label', 60)->nullable()->comment('série, ex.: 3º ano; vazio: todas do nível');
            $table->string('title');
            $table->text('description')->nullable()->comment('quando usar este documento');
            $table->string('file_path');
            $table->string('file_name')->nullable()->comment('nome original do arquivo enviado');
            $table->boolean('include_in_kit')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('assistant_documents');
        Schema::dropIfExists('knowledge_items');
        Schema::dropIfExists('school_items');

        Schema::table('academic_years', fn (Blueprint $table) => $table->dropColumn(['kit_welcome', 'kit_routine']));
    }
};
