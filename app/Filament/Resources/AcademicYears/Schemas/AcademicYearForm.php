<?php

namespace App\Filament\Resources\AcademicYears\Schemas;

use App\Services\Admissions\EnrollmentKit;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\HtmlString;

class AcademicYearForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Ano Escolar')
                    ->description('Configure o ano escolar, definindo datas de início e término, além de períodos importantes como matrículas e férias.')
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        TextInput::make('description')->label('Descrição'),
                        TextInput::make('year')->label('Ano'),
                        DatePicker::make('start_at')->label('Início do Período'),
                        DatePicker::make('end_at')->label('Final do Período'),
                        // Antes não havia o campo e todo ano novo nascia padrão (padrão do banco = true)
                        Toggle::make('is_default')
                            ->label('Ano letivo atual (padrão)')
                            ->helperText('Só um ano é o padrão: marcar este desmarca os outros. Mantenha 2026 como padrão até o início das aulas de 2027.')
                            ->columnSpanFull(),
                    ]),
                Section::make('Kit da matrícula')
                    ->description('Textos do guia do aluno, gerado em PDF na matrícula (Documentos e cobranças › Kit da matrícula). O guia também traz a turma, a mensalidade, os valores padrão da série e os documentos marcados "no kit".')
                    ->icon('heroicon-o-gift-top')
                    ->columnSpanFull()
                    ->collapsible()
                    ->schema([
                        RichEditor::make('kit_welcome')->label('Boas-vindas')
                            ->toolbarButtons(self::KIT_TOOLBAR)
                            ->placeholder('Olá, {responsavel}! Que alegria ter {aluno} conosco em {ano}...')
                            ->helperText(self::variablesHelp()),
                        RichEditor::make('kit_routine')->label('Rotina escolar')
                            ->toolbarButtons(self::KIT_TOOLBAR)
                            ->placeholder('Horários de entrada e saída, uniforme, lanche, agenda, primeiro dia de aula...')
                            ->helperText('Aparece na seção "Rotina escolar" do guia. Aceita as mesmas variáveis.'),
                    ]),
            ]);
    }

    /** Formatação simples, que o PDF do guia (dompdf) mostra do mesmo jeito. */
    private const KIT_TOOLBAR = [
        ['bold', 'italic', 'underline'],
        ['h2', 'h3'],
        ['bulletList', 'orderedList'],
        ['undo', 'redo'],
    ];

    private static function variablesHelp(): HtmlString
    {
        return new HtmlString('Variáveis trocadas pelos dados de cada matrícula: '.collect(EnrollmentKit::VARIABLES)
            ->map(fn (string $meaning, string $variable): string => '<code>'.e($variable).'</code> ('.e($meaning).')')
            ->implode(', ').'.');
    }
}
