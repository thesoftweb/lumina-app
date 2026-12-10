<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

class AcademicYear extends Model
{
    /** Ano novo não vira padrão sozinho: a coluna tem padrão true no banco, mas o padrão só muda pela chave. */
    protected $attributes = [
        'is_default' => false,
    ];

    protected $casts = [
        'start_at' => 'date',
        'end_at' => 'date',
        'year' => 'integer',
        'is_default' => 'boolean',
    ];

    protected $fillable = [
        'description',
        'year',
        'start_at',
        'end_at',
        'is_default',
        'kit_welcome',
        'kit_routine',
    ];

    protected static function booted(): void
    {
        static::saved(function (AcademicYear $year): void {
            if ($year->is_default && ($year->wasRecentlyCreated || $year->wasChanged('is_default'))) {
                static::query()->whereKeyNot($year->getKey())->where('is_default', true)->update(['is_default' => false]);
            }
        });

        static::deleting(function (AcademicYear $year): void {
            if ($year->enrollments()->exists()) {
                throw ValidationException::withMessages([
                    'academic_year' => 'Este ano letivo possui matrículas e não pode ser excluído.',
                ]);
            }
        });
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class, 'academic_year_id');
    }

    public function schoolItems()
    {
        return $this->hasMany(SchoolItem::class);
    }

    public function plans()
    {
        return $this->hasMany(Plan::class);
    }

    public function classrooms()
    {
        return $this->hasMany(Classroom::class);
    }
}
