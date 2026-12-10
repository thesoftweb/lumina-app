<?php

namespace App\Models;

use App\Enums\CollectionChannel;
use App\Enums\ReenrollmentOutcome;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Contato com a família sobre a rematrícula de um aluno para o ano letivo indicado. */
class ReenrollmentContact extends Model
{
    protected $guarded = [];

    protected $casts = [
        'channel' => CollectionChannel::class,
        'outcome' => ReenrollmentOutcome::class,
        'next_contact_at' => 'date',
    ];

    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
