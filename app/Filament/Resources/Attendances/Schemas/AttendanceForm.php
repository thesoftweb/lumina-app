<?php

namespace App\Filament\Resources\Attendances\Schemas;

use App\Support\TeacherPanel;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

class AttendanceForm
{
    public static function configure(Schema $schema): Schema
    {
        $user = Auth::user();
        $isTeacher = $user->hasRole('teacher');

        return $schema
            ->components([
                Section::make('Informações da Frequência')
                    ->columns(2)
                    ->schema([
                        Select::make('classroom_id')
                            ->relationship(
                                'classroom',
                                'name',
                                fn ($query) => $isTeacher
                                    ? $query->whereIn('classrooms.id', $user->teacher ? TeacherPanel::classroomIds($user) : [])
                                    : $query
                            )
                            ->required()
                            ->searchable()
                            ->preload(),

                        Select::make('enrollment_id')
                            ->relationship(
                                'enrollment',
                                'id',
                                fn ($query) => $isTeacher
                                    ? $query->whereIn('classroom_id', $user->teacher ? TeacherPanel::classroomIds($user) : [])
                                    : $query
                            )
                            ->required()
                            ->searchable()
                            ->preload()
                            ->label('Aluno')
                            ->getOptionLabelFromRecordUsing(fn ($record) => $record->student->name ?? 'N/A'),

                        DatePicker::make('date')
                            ->required()
                            ->label('Data da Aula'),

                        Select::make('teacher_id')
                            ->relationship('teacher', 'name')
                            ->required()
                            ->searchable()
                            ->preload()
                            ->hidden($isTeacher)
                            ->default($isTeacher ? $user->teacher?->id : null),
                    ]),

                Section::make('Status de Presença')
                    ->schema([
                        Checkbox::make('present')
                            ->label('Presente')
                            ->default(true),

                        Checkbox::make('justified')
                            ->label('Ausência Justificada')
                            ->visible(fn ($get) => ! $get('present')),

                        Textarea::make('justification')
                            ->label('Justificativa')
                            ->visible(fn ($get) => ! $get('present') && $get('justified')),
                    ]),
            ]);
    }
}
