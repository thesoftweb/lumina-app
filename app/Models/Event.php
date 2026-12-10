<?php

namespace App\Models;

use App\Enums\EnrollmentStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Evento com contribuição (festa, passeio, atividade). A contribuição é opcional e por aluno: cada
 * matrícula das turmas escolhidas paga a sua, mesmo entre irmãos.
 */
class Event extends Model
{
    public const TYPES = [
        'celebration' => 'Festa/Celebração',
        'trip' => 'Passeio/Viagem',
        'extracurricular' => 'Atividade extraclasse',
        'contribution' => 'Contribuição',
    ];

    public const STATUSES = [
        'active' => 'Ativo',
        'closed' => 'Encerrado',
        'canceled' => 'Cancelado',
    ];

    protected $fillable = [
        'company_id',
        'name',
        'description',
        'starts_at',
        'type',
        'amount',
        'due_date',
        'status',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'starts_at' => 'datetime',
        'due_date' => 'datetime',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    /** Turmas cujos alunos podem contribuir. */
    public function classrooms()
    {
        return $this->belongsToMany(Classroom::class, 'event_classroom')->withTimestamps();
    }

    public function participants()
    {
        return $this->hasMany(EventParticipant::class);
    }

    /** Eventos que as famílias veem no portal: ativos, das turmas informadas. */
    public function scopeVisibleForClassrooms(Builder $query, iterable $classroomIds): Builder
    {
        $ids = collect($classroomIds)->filter()->unique()->values();

        return $query->where('status', 'active')
            ->when($ids->isEmpty(), fn (Builder $query) => $query->whereRaw('1 = 0'))
            ->whereHas('classrooms', fn (Builder $query) => $query->whereIn('classrooms.id', $ids));
    }

    /** Matrículas ativas das turmas do evento: quem pode contribuir. */
    public function eligibleEnrollments(): Builder
    {
        return Enrollment::query()
            ->where('status', EnrollmentStatus::Active->value)
            ->whereIn('classroom_id', $this->classrooms()->select('classrooms.id'));
    }

    public function isEligible(Enrollment $enrollment): bool
    {
        return $this->eligibleEnrollments()->whereKey($enrollment->getKey())->exists();
    }

    /** Ainda dá para contribuir: evento ativo e prazo não vencido. */
    public function acceptsPayments(): bool
    {
        return $this->status === 'active' && (! $this->due_date || ! $this->due_date->copy()->endOfDay()->isPast());
    }

    /** Data usada na agenda: a do evento ou, sem ela, o prazo da contribuição. */
    public function agendaDate()
    {
        return $this->starts_at ?? $this->due_date;
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? 'Evento';
    }
}
