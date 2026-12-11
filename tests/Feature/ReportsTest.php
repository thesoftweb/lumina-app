<?php

namespace Tests\Feature;

use App\Enums\Finance\FinancialAccountKind;
use App\Enums\PaymentType;
use App\Filament\Pages\Reports\AttendanceReportPage;
use App\Filament\Pages\Reports\CashClosingReportPage;
use App\Filament\Pages\Reports\EventContributionsReportPage;
use App\Filament\Pages\Reports\StudentListReportPage;
use App\Models\AcademicYear;
use App\Models\AccountPlan;
use App\Models\Attendance;
use App\Models\Classroom;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Enrollment;
use App\Models\Event;
use App\Models\FinancialAccount;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Level;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\Term;
use App\Models\User;
use App\Reports\AttendanceReport;
use App\Reports\CashClosingReport;
use App\Reports\EventContributionsReport;
use App\Reports\ReportDocument;
use App\Reports\ReportTable;
use App\Reports\Spreadsheet;
use App\Reports\StudentListReport;
use App\Services\Events\EventContributions;
use App\Services\Finance\Bills;
use App\Services\Finance\CashMovements;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

class ReportsTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $year;

    private Classroom $first;

    private Classroom $second;

    private Teacher $teacher;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-04-20 10:00:00');
        $this->seed(RolePermissionSeeder::class);
        Company::create(['name' => 'Escola Relatórios', 'email' => 'escola@example.test']);

        $this->year = AcademicYear::create(['description' => '2027', 'year' => 2027, 'start_at' => '2027-02-01', 'end_at' => '2027-12-15', 'is_default' => true]);
        $level = Level::create(['name' => 'Fundamental']);
        $this->first = Classroom::create(['name' => '1º A', 'level_id' => $level->id, 'academic_year_id' => $this->year->id]);
        $this->second = Classroom::create(['name' => '2º A', 'level_id' => $level->id, 'academic_year_id' => $this->year->id]);
        $this->teacher = Teacher::create(['name' => 'Prof. Lia', 'email' => 'lia@example.test']);
        $this->first->teachers()->attach($this->teacher->id);
    }

    public function test_student_list_groups_by_classroom_with_the_chosen_columns(): void
    {
        $ana = $this->enroll('Ana Lima', $this->first, guardian: 'Maria Lima', phone: '(11) 90000-0001');
        $this->enroll('Bia Souza', $this->first);
        $this->enroll('Caio Reis', $this->second);
        $this->enroll('Davi Cancelado', $this->first, status: 'canceled');
        $ana->student->pickupAuthorizations()->create(['name' => 'João Lima', 'relationship' => 'Avô']);
        $ana->student->pickupAuthorizations()->create(['name' => 'Ex-babá', 'relationship' => 'Babá', 'revoked_at' => now()]);

        $document = app(StudentListReport::class)->document(['columns' => ['guardian', 'phone', 'pickup', 'blank']]);

        $this->assertSame(['1º A', '2º A'], array_map(fn (ReportTable $table) => $table->title, $document->tables));
        $first = $document->tables[0];
        $this->assertSame(['n', 'student', 'guardian', 'phone', 'pickup', 'blank'], array_keys($first->columns));
        $this->assertSame(['Ana Lima', 'Bia Souza'], array_column($first->rows, 'student'));
        $this->assertSame('Maria Lima', $first->rows[0]['guardian']);
        $this->assertSame('(11) 90000-0001', $first->rows[0]['phone']);
        $this->assertSame('João Lima (Avô)', $first->rows[0]['pickup']);
        $this->assertStringContainsString('Prof. Lia', $first->description);
        $this->assertTrue($document->landscape);
        $this->assertSame('3', $document->highlights[1]['value']);

        $only = app(StudentListReport::class)->document(['classroom_id' => $this->second->id, 'columns' => ['birth']]);
        $this->assertCount(1, $only->tables);
        $this->assertSame(['n', 'student', 'birth', 'age'], array_keys($only->tables[0]->columns));
        $this->assertSame(11, $only->tables[0]->rows[0]['age']);
    }

    public function test_attendance_flags_students_below_75_percent(): void
    {
        $ana = $this->enroll('Ana Lima', $this->first);
        $bia = $this->enroll('Bia Souza', $this->first);
        $caio = $this->enroll('Caio Reis', $this->second);
        Term::create(['name' => '1º bimestre', 'year' => 2027, 'order' => 1, 'start_date' => '2027-02-01', 'end_date' => '2027-03-31']);

        // Ana: 2 presenças em 4 (uma falta justificada) = 50%. Bia: 4 de 4. Caio: 3 de 4 = 75% (no limite)
        $this->attendance($ana, ['2027-03-01' => true, '2027-03-02' => false, '2027-03-03' => true, '2027-04-05' => 'justified']);
        $this->attendance($bia, ['2027-03-01' => true, '2027-03-02' => true, '2027-03-03' => true, '2027-04-05' => true]);
        $this->attendance($caio, ['2027-03-01' => true, '2027-03-02' => true, '2027-03-03' => false, '2027-04-05' => true]);

        $document = app(AttendanceReport::class)->document([]);
        $rows = $document->tables[0]->rows;

        $this->assertSame(['Ana Lima'], array_column($rows, 'student'));
        $this->assertSame(['total' => 4, 'present' => 2, 'absent' => 2, 'justified' => 1, 'rate' => 0.5], array_intersect_key($rows[0], array_flip(['total', 'present', 'absent', 'justified', 'rate'])));
        $this->assertSame([0], $document->tables[0]->alertRows);
        $this->assertSame('1', $document->highlights[1]['value']);

        $all = app(AttendanceReport::class)->document(['only_below' => '0']);
        $this->assertSame(['Ana Lima', 'Caio Reis', 'Bia Souza'], array_column($all->tables[0]->rows, 'student'));

        // Só o 1º bimestre (março): Ana 2 de 3, Caio 2 de 3
        $term = app(AttendanceReport::class)->document(['term_id' => Term::query()->value('id'), 'only_below' => false]);
        $this->assertSame(['Ana Lima', 'Caio Reis', 'Bia Souza'], array_column($term->tables[0]->rows, 'student'));
        $this->assertSame(3, $term->tables[0]->rows[0]['total']);

        $classroom = app(AttendanceReport::class)->document(['classroom_id' => $this->second->id, 'only_below' => false]);
        $this->assertSame(['Caio Reis'], array_column($classroom->tables[0]->rows, 'student'));
    }

    public function test_cash_closing_shows_receipts_by_method_and_the_cash_drawer(): void
    {
        $cash = FinancialAccount::firstOfKind(FinancialAccountKind::Cash);
        $cash->update(['opening_balance' => 200, 'opening_date' => '2027-04-01']);
        $ana = $this->enroll('Ana Lima', $this->first, guardian: 'Maria Lima');

        $this->paidInvoice($ana, 300, PaymentType::CASH, '2027-04-20');
        $this->paidInvoice($ana, 450, PaymentType::PIX, '2027-04-20');
        $this->paidInvoice($ana, 120, PaymentType::CREDIT_CARD, '2027-04-20');
        $this->paidInvoice($ana, 999, PaymentType::CASH, '2027-04-19');
        app(CashMovements::class)->income(['financial_account_id' => $cash->id, 'date' => '2027-04-20', 'account_plan_id' => AccountPlan::idForKey('uniform'), 'description' => 'Venda de uniforme', 'amount' => 80]);
        $bills = app(Bills::class);
        $bill = $bills->create(['description' => 'Gás', 'amount' => 60, 'due_date' => '2027-04-20', 'account_plan_id' => AccountPlan::idForKey('food')])->first();
        $bills->pay($bill, ['paid_on' => '2027-04-20', 'financial_account_id' => $cash->id]);

        $document = app(CashClosingReport::class)->document(['date' => '2027-04-20']);
        $tables = collect($document->tables)->keyBy('title');

        $this->assertSame('R$ 950,00', $document->highlights[0]['value']);
        $this->assertSame('R$ 300,00', $document->highlights[1]['value']);
        $this->assertSame(
            ['PIX' => 450.0, 'Dinheiro' => 300.0, 'Cartão de Crédito' => 120.0, 'Receita avulsa' => 80.0],
            array_column($tables['Por forma de pagamento']->rows, 'amount', 'method'),
        );
        // Caixa: 200 inicial + 999 do dia 19 = 1199 no início; entra 300 + 80, sai 60
        $this->assertSame(['account' => $cash->name, 'start' => 1199.0, 'in' => 380.0, 'out' => 60.0, 'end' => 1519.0], $tables['Caixa físico (dinheiro)']->rows[0]);
        $this->assertSame('R$ 1.519,00', $document->highlights[2]['value']);
        $this->assertSame(['Maria Lima'], array_values(array_unique(array_filter(array_column($tables['Recebimentos']->rows, 'customer')))));
        $this->assertSame(60.0, $tables['Contas pagas']->totals['amount']);
    }

    public function test_event_contributions_by_year_by_classroom_and_by_event(): void
    {
        $ana = $this->enroll('Ana Lima', $this->first);
        $bia = $this->enroll('Bia Souza', $this->first);
        $caio = $this->enroll('Caio Reis', $this->second);
        $festa = $this->event('Festa junina', '2027-06-20', 30, [$this->first, $this->second]);
        $passeio = $this->event('Passeio ao museu', '2027-05-10', 50, [$this->first]);
        $this->event('Festa de 2026', '2026-06-20', 30, [$this->first]);

        $contributions = app(EventContributions::class);
        $contributions->receive($festa, $ana, PaymentType::CASH, today());
        $contributions->receive($festa, $caio, PaymentType::PIX, today());
        $contributions->receive($passeio, $ana, PaymentType::CASH, today());
        $contributions->invoiceFor($passeio, $bia);

        $year = app(EventContributionsReport::class)->document(['year' => 2027]);
        $events = $year->tables[0];
        $this->assertSame(['Passeio ao museu', 'Festa junina'], array_column($events->rows, 'event'));
        $this->assertSame([2, 3], array_column($events->rows, 'students'));
        $this->assertSame([1, 2], array_column($events->rows, 'paid'));
        $this->assertSame([1, 0], array_column($events->rows, 'pending'));
        $this->assertSame(110.0, $events->totals['collected']);
        $this->assertCount(1, $year->tables);

        $byStudent = app(EventContributionsReport::class)->document(['year' => 2027, 'classroom_id' => $this->first->id])->tables[1];
        $this->assertSame(['Ana Lima', 'Bia Souza'], array_column($byStudent->rows, 'student'));
        $this->assertSame(['Pago', 'Aguardando'], array_column($byStudent->rows, 'e'.$passeio->id));
        $this->assertSame(['Pago', '—'], array_column($byStudent->rows, 'e'.$festa->id));
        $this->assertSame([80.0, 0.0], array_column($byStudent->rows, 'total'));

        $event = app(EventContributionsReport::class)->document(['year' => 2027, 'event_id' => $festa->id]);
        $this->assertSame(['Resumo por turma', '1º A', '2º A'], array_map(fn (ReportTable $table) => $table->title, $event->tables));
        $this->assertSame([1, 1], array_column($event->tables[0]->rows, 'paid'));
        $this->assertSame(['Pago', 'Não iniciou'], array_column($event->tables[1]->rows, 'state'));
        $this->assertSame('Dinheiro', $event->tables[1]->rows[0]['method']);
        $this->assertTrue($event->tables[2]->newPage);
    }

    public function test_office_opens_prints_and_exports_reports_and_teacher_cannot(): void
    {
        $this->enroll('Ana Lima', $this->first);
        $secretary = User::factory()->create();
        $secretary->assignRole('secretary');
        $this->actingAs($secretary);

        foreach ([StudentListReportPage::class, AttendanceReportPage::class, EventContributionsReportPage::class, CashClosingReportPage::class] as $page) {
            $this->get($page::getUrl())->assertOk();
        }

        Livewire::test(StudentListReportPage::class)
            ->assertSee('Ana Lima')
            ->set('data.columns', ['guardian'])
            ->assertSee('Responsável')
            ->callAction('export')
            ->assertFileDownloaded('alunos-todas-as-turmas.xlsx');

        $this->get(route('reports.print', ['report' => 'lista-de-alunos', 'f' => ['classroom_id' => $this->first->id]]))
            ->assertOk()
            ->assertSee('Lista de alunos')
            ->assertSee('Ana Lima')
            ->assertSee('Escola Relatórios');
        $this->get(route('reports.print', ['report' => 'nao-existe']))->assertNotFound();

        $teacherUser = User::factory()->create();
        $teacherUser->assignRole('teacher');
        $this->actingAs($teacherUser);
        $this->get(StudentListReportPage::getUrl())->assertForbidden();
        $this->get(route('reports.print', ['report' => 'lista-de-alunos']))->assertForbidden();
    }

    public function test_excel_keeps_numbers_and_joins_tables_that_share_a_sheet(): void
    {
        $document = new ReportDocument('Teste', tables: [
            new ReportTable('1º A', ['student' => 'Aluno', 'rate' => 'Frequência'], [['student' => 'Ana', 'rate' => 0.5]], formats: ['rate' => ReportTable::PERCENT], sheet: 'Alunos', groupLabel: 'Turma'),
            new ReportTable('2º A', ['student' => 'Aluno', 'rate' => 'Frequência'], [['student' => 'Caio', 'rate' => 1]], formats: ['rate' => ReportTable::PERCENT], sheet: 'Alunos', groupLabel: 'Turma'),
        ]);

        $response = Spreadsheet::download($document, 'teste');
        ob_start();
        $response->sendContent();
        $content = ob_get_clean();
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $content);

        $reader = new Reader;
        $reader->open($path);
        $rows = [];
        foreach ($reader->getSheetIterator() as $sheet) {
            $this->assertSame('Alunos', $sheet->getName());
            foreach ($sheet->getRowIterator() as $row) {
                $rows[] = $row->toArray();
            }
        }
        $reader->close();
        @unlink($path);

        $this->assertSame([['Turma', 'Aluno', 'Frequência'], ['1º A', 'Ana', 0.5], ['2º A', 'Caio', 1]], $rows);
    }

    private function enroll(string $name, Classroom $classroom, ?string $guardian = null, ?string $phone = null, string $status = 'active'): Enrollment
    {
        $customer = Customer::create(['name' => $guardian ?? 'Responsável de '.$name, 'phone' => $phone, 'document' => fake()->unique()->numerify('###.###.###-##')]);
        $student = Student::create(['customer_id' => $customer->id, 'name' => $name, 'date_of_birth' => '2016-01-01']);

        return Enrollment::create([
            'student_id' => $student->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $this->year->id,
            'enrollment_date' => '2027-01-10', 'status' => $status,
        ]);
    }

    /** @param  array<string, bool|string>  $days  data => presente (true/false) ou 'justified' */
    private function attendance(Enrollment $enrollment, array $days): void
    {
        foreach ($days as $date => $present) {
            Attendance::create([
                'enrollment_id' => $enrollment->id, 'classroom_id' => $enrollment->classroom_id, 'teacher_id' => $this->teacher->id,
                'date' => $date, 'present' => $present === true, 'justified' => $present === 'justified',
            ]);
        }
    }

    private function paidInvoice(Enrollment $enrollment, float $amount, PaymentType $method, string $date): void
    {
        $invoice = Invoice::create([
            'customer_id' => $enrollment->student->customer_id, 'enrollment_id' => $enrollment->id, 'reference' => 'Mensalidade',
            'issue_date' => $date, 'due_date' => $date, 'amount' => $amount, 'balance' => 0, 'status' => 'paid', 'billing_type' => 'tuition',
        ]);
        InvoicePayment::create(['invoice_id' => $invoice->id, 'payment_date' => $date, 'amount' => $amount, 'payment_method' => $method->value]);
    }

    /** @param  list<Classroom>  $classrooms */
    private function event(string $name, string $date, float $amount, array $classrooms): Event
    {
        $event = Event::create([
            'company_id' => Company::query()->value('id'), 'name' => $name, 'type' => 'celebration',
            'starts_at' => $date.' 15:00:00', 'amount' => $amount, 'due_date' => $date, 'status' => 'active',
        ]);
        $event->classrooms()->attach(collect($classrooms)->pluck('id')->all());

        return $event;
    }
}
