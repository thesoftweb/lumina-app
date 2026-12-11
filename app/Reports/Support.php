<?php

namespace App\Reports;

use App\Models\AcademicYear;
use App\Models\Classroom;

/** Opções e textos usados por mais de um relatório. */
final class Support
{
    public static function defaultYearId(): ?int
    {
        return AcademicYear::query()->where('is_default', true)->value('id')
            ?? AcademicYear::query()->orderByDesc('year')->value('id');
    }

    /** @return array<int, string> */
    public static function yearOptions(): array
    {
        return AcademicYear::query()->orderByDesc('year')->pluck('description', 'id')->all();
    }

    /** @return array<int, string> */
    public static function classroomOptions(mixed $yearId): array
    {
        return Classroom::query()->forAcademicYear(filled($yearId) ? (int) $yearId : null)->pluck('name', 'id')->all();
    }

    public static function yearLabel(mixed $yearId): ?string
    {
        return filled($yearId) ? AcademicYear::query()->whereKey($yearId)->value('description') : null;
    }

    public static function classroomLabel(mixed $classroomId): string
    {
        return filled($classroomId) ? (string) Classroom::query()->whereKey($classroomId)->value('name') : 'Todas as turmas';
    }

    public static function money(float $value): string
    {
        return 'R$ '.number_format($value, 2, ',', '.');
    }

    public static function percent(?float $value): string
    {
        return $value === null ? '—' : number_format($value * 100, 1, ',', '.').'%';
    }

    /** @param  list<string|null>  $parts */
    public static function subtitle(array $parts): string
    {
        return collect($parts)->filter()->implode(' · ');
    }
}
