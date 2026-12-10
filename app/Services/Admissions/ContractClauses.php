<?php

namespace App\Services\Admissions;

use App\Documents\DocumentText;
use App\Models\Enrollment;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * Cláusulas do contrato de matrícula: o texto da escola (Empresa › Documentos) ou o padrão do sistema, com
 * as variáveis trocadas pelos dados da matrícula. Cabeçalho, partes e assinaturas ficam na view.
 */
class ContractClauses
{
    public const VARIABLES = [
        '{escola}' => 'nome da escola',
        '{responsavel}' => 'nome do responsável',
        '{aluno}' => 'nome do aluno',
        '{do_aluno}' => '"do aluno" ou "da aluna"',
        '{o_aluno}' => '"O aluno" ou "A aluna"',
        '{ano}' => 'ano letivo',
        '{turma}' => 'nível e turma',
        '{plano}' => 'nome do plano',
        '{condicoes_do_plano}' => 'mensalidade, vencimento e vigência',
        '{mensalidade}' => 'mensalidade com desconto',
        '{dia_vencimento}' => 'dia do vencimento',
        '{data_matricula}' => 'data da matrícula',
    ];

    public const DEFAULT = <<<'HTML'
        <h2>Das obrigações</h2>
        <p>Pelo presente instrumento, o <strong>RESPONSÁVEL</strong> se obriga a efetuar o pagamento de todas as mensalidades escolares referentes ao ano letivo de <strong>{ano}</strong>, conforme tabela de preços fornecida pela <strong>ESCOLA</strong>.</p>
        <p>A <strong>ESCOLA</strong>, por sua vez, se obriga a ministrar aulas e atividades educacionais conforme seu projeto pedagógico, cumprindo com as obrigações curriculares exigidas pela legislação educacional brasileira.</p>
        <h2>Do plano contratado</h2>
        <p>O <strong>RESPONSÁVEL</strong> contrata o plano denominado <strong>{plano}</strong>, constante na tabela de preços vigente, {condicoes_do_plano}.</p>
        <h2>Da matrícula</h2>
        <p>A matrícula foi formalizada em <strong>{data_matricula}</strong>. {o_aluno} compromete-se a cumprir as regras e normas disciplinares da instituição.</p>
        <h2>Do cancelamento</h2>
        <p>O cancelamento da matrícula deve ser solicitado formalmente com antecedência mínima de 30 (trinta) dias.</p>
        HTML;

    /** @param  array<string, mixed>|null  $tuition  retorno de Enrollment::tuitionBreakdown() */
    public static function render(Enrollment $enrollment, ?string $schoolName, ?string $html, ?array $tuition): HtmlString
    {
        $html = self::isBlank($html) ? self::DEFAULT : Str::sanitizeHtml($html);

        return new HtmlString(strtr($html, self::values($enrollment, $schoolName, $tuition)));
    }

    public static function isBlank(?string $html): bool
    {
        return blank(trim(strip_tags((string) $html)));
    }

    /**
     * Valores já escapados: nome de aluno ou de responsável nunca vira marcação.
     *
     * @param  array<string, mixed>|null  $tuition
     * @return array<string, string>
     */
    private static function values(Enrollment $enrollment, ?string $schoolName, ?array $tuition): array
    {
        $student = $enrollment->student;
        $year = $enrollment->academicYear;
        $monthly = $tuition['final_amount'] ?? null;
        $money = $monthly !== null ? Number::currency((float) $monthly, 'BRL', 'pt_BR') : null;
        $blank = '________';

        $terms = collect([
            $money !== null
                ? 'com mensalidade de <strong>'.e($money).'</strong> ('.e(DocumentText::moneyInWords($monthly)).')'
                    .($enrollment->day_of_payment ? ' e vencimento todo dia <strong>'.e($enrollment->day_of_payment).'</strong>' : '')
                : null,
            'com vigência até '.e($year?->end_at ? $year->end_at->format('d/m/Y') : 'o fim do ano letivo'),
        ])->filter()->implode(', ');

        $text = [
            '{escola}' => $schoolName,
            '{responsavel}' => $student?->customer?->name,
            '{aluno}' => $student?->name,
            '{do_aluno}' => DocumentText::byGender($student?->gender, 'do aluno', 'da aluna', 'do(a) aluno(a)'),
            '{o_aluno}' => DocumentText::byGender($student?->gender, 'O aluno', 'A aluna', 'O(a) aluno(a)'),
            '{ano}' => $year?->description ?? (string) ($year?->year ?? now()->year),
            '{turma}' => collect([$enrollment->classroom?->level?->name, $enrollment->classroom?->name])->filter()->implode(' – '),
            '{plano}' => $enrollment->plan?->name ?? 'não especificado',
            '{mensalidade}' => $money,
            '{dia_vencimento}' => (string) $enrollment->day_of_payment,
            '{data_matricula}' => ($enrollment->enrollment_date ?? now())->format('d/m/Y'),
        ];

        return array_map(fn (?string $value): string => e(filled($value) ? $value : $blank), $text)
            + ['{condicoes_do_plano}' => $terms];
    }
}
