<?php

namespace App\Services\Admissions;

use App\Models\AssistantDocument;
use App\Models\Company;
use App\Models\Enrollment;
use App\Models\SchoolItem;
use Illuminate\Support\Collection;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * Kit da matrícula: o guia do aluno (textos do ano letivo com os dados da matrícula), os valores padrão
 * da série e os documentos marcados "no kit". A secretaria baixa e envia; o envio automático vem depois
 * (docs/AUTOMACAO_ATENDIMENTO_WHATSAPP.md, seção 16).
 */
class EnrollmentKit
{
    /** Variáveis dos textos do guia, com a explicação mostrada no ano letivo. */
    public const VARIABLES = [
        '{responsavel}' => 'primeiro nome do responsável',
        '{aluno}' => 'nome do aluno',
        '{escola}' => 'nome da escola',
        '{ano}' => 'ano letivo, ex.: 2027',
        '{turma}' => 'nome da turma',
        '{serie}' => 'série da turma, ou o nível quando a turma não tem série',
        '{inicio_aulas}' => 'data de início do ano letivo',
        '{mensalidade}' => 'mensalidade contratada, já com o desconto da matrícula',
        '{vencimento}' => '"dia 5": dia do vencimento das mensalidades',
    ];

    public function __construct(public readonly Enrollment $enrollment, public readonly ?Company $company = null)
    {
        $enrollment->loadMissing(['student.customer', 'classroom.level', 'academicYear', 'plan']);
    }

    public static function for(Enrollment $enrollment, ?Company $company = null): self
    {
        return new self($enrollment, $company ?? Company::current(auth()->user()));
    }

    /** O kit depende do ano letivo da matrícula: é dele que vêm os textos, os valores e as datas. */
    public function isAvailable(): bool
    {
        return $this->enrollment->academicYear !== null;
    }

    /** @return Collection<int, AssistantDocument> */
    public function documents(): Collection
    {
        if (! $this->isAvailable()) {
            return collect();
        }

        return AssistantDocument::query()
            ->with('level')
            ->where('is_active', true)
            ->where('include_in_kit', true)
            ->where(fn ($query) => $query->whereNull('academic_year_id')->orWhere('academic_year_id', $this->enrollment->academic_year_id))
            ->get()
            ->filter(fn (AssistantDocument $document): bool => $document->appliesTo($this->enrollment->classroom))
            ->values();
    }

    /** @return Collection<int, SchoolItem> valores padrão do ano que valem para a turma da matrícula */
    public function items(): Collection
    {
        if (! $this->isAvailable()) {
            return collect();
        }

        return $this->enrollment->academicYear->schoolItems()
            ->where('is_active', true)
            ->get()
            ->filter(fn (SchoolItem $item): bool => $item->appliesTo($this->enrollment->classroom))
            ->values();
    }

    /** @return array{base_amount: float, final_amount: float, discount_type: ?string}|null */
    public function tuition(): ?array
    {
        return $this->enrollment->tuitionBreakdown();
    }

    public function paymentDayLabel(): ?string
    {
        return $this->enrollment->day_of_payment ? 'dia '.$this->enrollment->day_of_payment : null;
    }

    public function startDateLabel(): ?string
    {
        return $this->enrollment->academicYear?->start_at?->format('d/m/Y');
    }

    public function gradeLabel(): ?string
    {
        $classroom = $this->enrollment->classroom;

        return $classroom?->grade_label ?: $classroom?->level?->name;
    }

    /** @return array<string, string> */
    public function variables(): array
    {
        $tuition = $this->tuition();

        return [
            '{responsavel}' => Str::of((string) $this->enrollment->student?->customer?->name)->trim()->before(' ')->toString(),
            '{aluno}' => trim((string) $this->enrollment->student?->name),
            '{escola}' => (string) $this->company?->name,
            '{ano}' => (string) ($this->enrollment->academicYear?->year ?? ''),
            '{turma}' => (string) $this->enrollment->classroom?->name,
            '{serie}' => (string) $this->gradeLabel(),
            '{inicio_aulas}' => $this->startDateLabel() ?? 'a definir',
            '{mensalidade}' => $tuition ? self::money($tuition['final_amount']) : 'a definir',
            '{vencimento}' => $this->paymentDayLabel() ?? 'a definir',
        ];
    }

    /**
     * Texto do ano letivo (HTML do editor) pronto para o PDF: HTML limpo e variáveis trocadas pelos dados
     * da matrícula. Os valores entram escapados, então nome de aluno nunca vira marcação.
     */
    public function render(?string $html): ?HtmlString
    {
        if (blank(strip_tags((string) $html))) {
            return null;
        }

        $values = array_map(fn (string $value): string => e($value), $this->variables());

        return new HtmlString(strtr(Str::sanitizeHtml((string) $html), $values));
    }

    public function guideFilename(): string
    {
        return 'guia-do-aluno-'.str((string) $this->enrollment->student?->name)->slug().'-'.($this->enrollment->academicYear?->year ?? $this->enrollment->id).'.pdf';
    }

    public static function money(float|string|null $value): string
    {
        return Number::currency((float) $value, 'BRL', 'pt_BR');
    }
}
