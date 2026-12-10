<?php

namespace Tests\Feature;

use App\Filament\Resources\Customers\Pages\ListCustomers;
use App\Models\AcademicYear;
use App\Models\Classroom;
use App\Models\Company;
use App\Models\ContactUpdateRequest;
use App\Models\Customer;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\IssuedDocument;
use App\Models\Level;
use App\Models\Student;
use App\Models\User;
use App\Services\Portal\PortalAuth;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class StudentPortalTest extends TestCase
{
    use RefreshDatabase;

    private const DOCUMENT = '123.456.789-01';

    private const BIRTH = '2015-01-01';

    private AcademicYear $year;

    protected function setUp(): void
    {
        parent::setUp();

        Company::create([
            'name' => 'Escola Portal', 'email' => 'escola@example.test', 'phone' => '(83) 3333-0000',
            'document_signer_name' => 'Diretora', 'document_signer_role' => 'Direção',
        ]);
        $this->year = AcademicYear::create(['description' => 'Ano letivo 2026', 'year' => 2026, 'start_at' => now()->subMonths(2)->toDateString()]);
    }

    public function test_guardian_signs_in_with_document_and_a_birth_date_and_browses_the_portal(): void
    {
        $this->family(self::DOCUMENT);

        // CPF digitado só com números encontra o cadastro pontuado
        $this->post('/portal/access', ['document' => '12345678901', 'birth_date' => self::BIRTH])->assertRedirect(route('portal.show'));

        $this->get('/portal/aluno')->assertOk()
            ->assertSee('Olá, Maria!')
            ->assertSee('CPF 123.456.789-01')
            ->assertSee('Mensalidade de')
            ->assertSee('Aluno Portal');
        $this->get('/portal/matriculas')->assertOk()->assertSee('Aluno Portal')->assertSee('1º A')->assertSee('Ano letivo 2026')->assertSee('Ativa');
        $this->get('/portal/faturas')->assertOk()->assertSee('A pagar (1)')->assertSee('Pagar com PIX');
        $this->get('/portal/agendas')->assertOk()->assertSee('Nenhuma agenda publicada');
        $this->get('/portal/meus-dados')->assertOk()->assertSee('resp@example.test');
        $this->get('/portal/student')->assertRedirect('/portal/aluno');
        $this->get('/portal/login')->assertRedirect(route('portal.show'));
        $this->get('/portal/events')->assertNotFound();
    }

    public function test_wrong_birth_date_or_unknown_document_is_rejected_with_the_same_message(): void
    {
        $this->family(self::DOCUMENT);

        $this->post('/portal/access', ['document' => self::DOCUMENT, 'birth_date' => '2016-05-05'])
            ->assertSessionHasErrors(['document' => 'CPF ou data de nascimento não conferem. Confira os dados ou fale com a secretaria.']);
        $this->post('/portal/access', ['document' => '999.999.999-99', 'birth_date' => self::BIRTH])
            ->assertSessionHasErrors(['document' => 'CPF ou data de nascimento não conferem. Confira os dados ou fale com a secretaria.']);
        $this->post('/portal/access', ['document' => self::DOCUMENT])->assertSessionHasErrors('birth_date');

        $this->get('/portal/aluno')->assertRedirect(route('portal.login'));
        $this->get('/portal/faturas')->assertRedirect(route('portal.login'));
    }

    public function test_repeated_wrong_attempts_are_blocked_for_a_while(): void
    {
        $this->family(self::DOCUMENT);
        $right = ['document' => self::DOCUMENT, 'birth_date' => self::BIRTH];

        // Entradas certas não contam para o bloqueio
        foreach (range(1, 12) as $ignored) {
            $this->post('/portal/access', $right)->assertRedirect(route('portal.show'));
            $this->post('/portal/sair');
        }

        foreach (range(1, 10) as $ignored) {
            $this->post('/portal/access', ['document' => self::DOCUMENT, 'birth_date' => '2010-10-10'])->assertSessionHasErrors('document');
        }

        // Depois de 10 erros, nem os dados certos entram até o prazo passar
        $this->post('/portal/access', $right)->assertSessionHasErrors('document');
        $this->get('/portal/aluno')->assertRedirect(route('portal.login'));

        $this->travel(16)->minutes();

        $this->post('/portal/access', $right)->assertRedirect(route('portal.show'));
    }

    public function test_sign_out_ends_the_session(): void
    {
        $this->family(self::DOCUMENT);
        $this->post('/portal/access', ['document' => self::DOCUMENT, 'birth_date' => self::BIRTH]);
        $this->get('/portal/aluno')->assertOk();

        $this->post('/portal/sair')->assertRedirect(route('portal.login'));

        $this->get('/portal/aluno')->assertRedirect(route('portal.login'));
        $this->get('/portal/sair')->assertStatus(405);
    }

    public function test_invoices_are_split_into_to_pay_and_paid_with_real_situation(): void
    {
        ['customer' => $customer, 'invoice' => $open, 'enrollment' => $enrollment] = $this->family(self::DOCUMENT);
        $overdue = $this->invoice($enrollment, ['due_date' => now()->subDays(10)->toDateString(), 'billing_type' => 'tuition']);
        $this->invoice($enrollment, ['status' => 'canceled', 'reference' => 'Fatura cancelada']);
        $paid = $this->invoice($enrollment, ['status' => 'paid', 'balance' => 0, 'billing_type' => 'enrollment', 'due_date' => now()->subMonth()->toDateString()]);
        $payment = InvoicePayment::create(['invoice_id' => $paid->id, 'payment_date' => now()->subMonth()->toDateString(), 'amount' => 480]);

        // Segundo filho, com fatura própria, para o filtro
        $sibling = Student::create(['customer_id' => $customer->id, 'name' => 'Irmã Portal', 'date_of_birth' => '2017-02-02']);
        $siblingEnrollment = Enrollment::create(['student_id' => $sibling->id, 'classroom_id' => $enrollment->classroom_id, 'academic_year_id' => $this->year->id, 'enrollment_date' => now()->toDateString(), 'status' => 'active']);
        $this->invoice($siblingEnrollment, ['reference' => 'Material', 'billing_type' => 'material']);

        $this->actingAsFamily($customer);

        $this->get('/portal/faturas')->assertOk()
            ->assertSee('A pagar (3)')
            ->assertSee('Vencida')
            ->assertSee('Em aberto')
            ->assertSee('Material')
            ->assertDontSee('Fatura cancelada')
            ->assertSee('multa e juros estimados');

        $this->get('/portal/faturas?aluno='.$sibling->id)->assertOk()->assertSee('A pagar (1)')->assertSee('Material');

        $this->get('/portal/faturas?aba=pagas')->assertOk()
            ->assertSee('Matrícula')
            ->assertSee('Paga')
            ->assertSee('R$ 480,00')
            ->assertSee(route('portal.payments.receipt', $payment));

        $this->get('/portal/aluno')->assertOk()->assertSee('1 fatura vencida');
        $this->assertTrue($overdue->fresh()->isPastDue());
        $this->assertNotNull($open);
    }

    public function test_pix_creates_the_charge_and_returns_the_qr_code(): void
    {
        ['customer' => $customer, 'invoice' => $invoice] = $this->family(self::DOCUMENT);
        $this->fakeAsaas();
        $this->actingAsFamily($customer);

        $this->getJson(route('portal.invoices.pix-qrcode', $invoice))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.payload', 'pix-payload')
            ->assertJsonPath('data.amount', 'R$ 500,00')
            ->assertJsonPath('data.estimated', false);

        $this->assertSame('pay_1', $invoice->fresh()->asaas_invoice_id);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST'
            && str_ends_with($request->url(), '/customers')
            && $request['addressCity'] === 'Santa Rita'
            && $request['addressState'] === 'PB');
    }

    public function test_portal_json_routes_require_a_session_and_hide_other_families(): void
    {
        ['customer' => $customer, 'invoice' => $invoice] = $this->family(self::DOCUMENT);
        ['invoice' => $other] = $this->family('109.876.543-21', email: 'outra@example.test');
        $this->fakeAsaas();

        $this->getJson(route('portal.invoices.pix-qrcode', $invoice))->assertUnauthorized()->assertJsonPath('success', false);
        $this->getJson(route('portal.invoices.status', $invoice))->assertUnauthorized();

        $this->actingAsFamily($customer);
        $this->getJson(route('portal.invoices.pix-qrcode', $other))->assertNotFound()->assertJsonPath('success', false);
        $this->getJson(route('portal.invoices.status', $other))->assertNotFound();

        Http::assertNothingSent();
    }

    public function test_status_reports_payment_and_checks_asaas_at_most_every_twenty_seconds(): void
    {
        ['customer' => $customer, 'invoice' => $invoice] = $this->family(self::DOCUMENT);
        $invoice->update(['asaas_invoice_id' => 'pay_1']);
        config(['asaas.api_key' => 'test-key']);
        Http::fake(['*' => Http::response(['id' => 'pay_1', 'status' => 'PENDING', 'value' => 500])]);
        $this->actingAsFamily($customer);

        $this->getJson(route('portal.invoices.status', $invoice))->assertOk()->assertJson(['paid' => false, 'status' => 'Em aberto']);
        Http::assertNothingSent();

        $this->getJson(route('portal.invoices.status', $invoice).'?verificar=1')->assertOk();
        $this->getJson(route('portal.invoices.status', $invoice).'?verificar=1')->assertOk();
        Http::assertSentCount(1);

        // O webhook deu baixa: a próxima consulta já mostra pago
        $invoice->update(['status' => 'paid', 'balance' => 0]);
        $this->getJson(route('portal.invoices.status', $invoice))->assertOk()->assertJson(['paid' => true, 'status' => 'Paga']);
        $this->getJson(route('portal.invoices.pending'))->assertOk()->assertJsonPath('ids', []);
    }

    public function test_family_downloads_a_receipt_once_issued_without_a_staff_user(): void
    {
        ['customer' => $customer, 'enrollment' => $enrollment] = $this->family(self::DOCUMENT);
        ['customer' => $other] = $this->family('109.876.543-21', email: 'outra@example.test');
        $paid = $this->invoice($enrollment, ['status' => 'paid', 'balance' => 0]);
        $payment = InvoicePayment::create(['invoice_id' => $paid->id, 'payment_date' => now()->toDateString(), 'amount' => 500]);

        $this->actingAsFamily($customer);
        $this->get(route('portal.payments.receipt', $payment))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('portal.payments.receipt', $payment))->assertOk();

        $this->assertSame(1, IssuedDocument::query()->count());
        $this->assertNull(IssuedDocument::query()->value('issued_by'));

        $this->actingAsFamily($other);
        $this->get(route('portal.payments.receipt', $payment))->assertNotFound();
    }

    public function test_enrollment_documents_only_for_the_family_and_report_card_only_once_classes_started(): void
    {
        ['customer' => $customer, 'enrollment' => $enrollment] = $this->family(self::DOCUMENT);
        ['enrollment' => $otherEnrollment] = $this->family('109.876.543-21', email: 'outra@example.test');
        $nextYear = AcademicYear::create(['description' => 'Ano letivo 2027', 'year' => 2027, 'start_at' => now()->addMonths(3)->toDateString()]);
        $reserved = Enrollment::create(['student_id' => $enrollment->student_id, 'classroom_id' => $enrollment->classroom_id, 'academic_year_id' => $nextYear->id, 'enrollment_date' => now()->toDateString(), 'status' => 'reserved']);

        $this->actingAsFamily($customer);

        $this->get('/portal/matriculas')->assertOk()
            ->assertSee(route('portal.enrollments.report-card', $enrollment))
            ->assertDontSee(route('portal.enrollments.report-card', $reserved))
            ->assertSee('Reservada')
            ->assertSee(route('portal.enrollments.contract', $reserved));

        $this->get(route('portal.enrollments.report-card', $enrollment))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('portal.enrollments.report-card', $reserved))->assertNotFound();
        $this->get(route('portal.enrollments.guide', $reserved))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('portal.enrollments.contract', $enrollment))->assertOk()->assertSee('Portal da família');

        foreach (['report-card', 'guide', 'contract'] as $document) {
            $this->get(route("portal.enrollments.{$document}", $otherEnrollment))->assertNotFound();
        }
    }

    public function test_family_suggests_new_contact_and_the_office_applies_it(): void
    {
        ['customer' => $customer] = $this->family(self::DOCUMENT);
        $this->actingAsFamily($customer);

        $this->post('/portal/meus-dados', ['phone' => '(83) 9', 'email' => ''])->assertSessionHasErrors('phone');
        $this->post('/portal/meus-dados', ['phone' => '', 'email' => 'RESP@example.test'])->assertSessionHasErrors('phone');

        $this->post('/portal/meus-dados', ['phone' => '83 98888-7777', 'email' => 'novo@example.test'])->assertRedirect(route('portal.profile'));
        $this->post('/portal/meus-dados', ['phone' => '83988887777', 'email' => 'novo@example.test'])->assertRedirect(route('portal.profile'));

        $this->assertSame(1, ContactUpdateRequest::query()->pending()->count());
        $this->get('/portal/meus-dados')->assertOk()->assertSee('aguardando a secretaria')->assertSee('(83) 98888-7777');
        $this->assertSame('resp@example.test', $customer->fresh()->email);

        $this->seed(RolePermissionSeeder::class);
        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->actingAs($admin);

        Livewire::test(ListCustomers::class)
            ->filterTable('contact_update')
            ->assertCanSeeTableRecords([$customer])
            ->callTableAction('apply_contact_update', $customer);

        $customer->refresh();
        $this->assertSame('(83) 98888-7777', $customer->phone);
        $this->assertSame('novo@example.test', $customer->email);
        $this->assertSame(ContactUpdateRequest::APPLIED, ContactUpdateRequest::query()->value('status'));
        $this->assertSame($admin->id, ContactUpdateRequest::query()->value('reviewed_by'));
    }

    private function actingAsFamily(Customer $customer): void
    {
        $this->flushSession();
        $this->withSession([PortalAuth::SESSION_KEY => $customer->id]);
    }

    /** Responsável em Santa Rita/PB, um aluno com matrícula ativa e uma mensalidade em aberto. */
    private function family(string $document, string $email = 'resp@example.test'): array
    {
        $now = ['created_at' => now(), 'updated_at' => now()];

        $level = Level::firstOrCreate(['name' => 'Fundamental']);
        $classroom = Classroom::firstOrCreate(['name' => '1º A'], ['level_id' => $level->id]);

        if (! DB::table('states')->where('code', 25)->exists()) {
            DB::table('states')->insert(['code' => 25, 'name' => 'Paraíba', 'abbreviation' => 'PB'] + $now);
        }
        $cityId = DB::table('cities')->where('code', 2513703)->value('id')
            ?? DB::table('cities')->insertGetId(['code' => 2513703, 'name' => 'Santa Rita', 'state_id' => 25] + $now);

        $customer = Customer::create([
            'name' => 'Maria Responsável', 'email' => $email, 'document' => $document, 'phone' => '(83) 99999-0000',
            'address' => 'Rua A', 'address_number' => '10', 'city_id' => $cityId, 'postal_code' => '58300-000',
        ]);
        $student = Student::create(['customer_id' => $customer->id, 'name' => 'Aluno Portal', 'date_of_birth' => self::BIRTH]);
        $enrollment = Enrollment::create([
            'student_id' => $student->id, 'classroom_id' => $classroom->id, 'academic_year_id' => $this->year->id,
            'enrollment_date' => now()->toDateString(), 'status' => 'active',
        ]);

        return ['customer' => $customer, 'enrollment' => $enrollment, 'invoice' => $this->invoice($enrollment)];
    }

    private function invoice(Enrollment $enrollment, array $data = []): Invoice
    {
        $id = DB::table('invoices')->insertGetId(array_merge([
            'customer_id' => $enrollment->student->customer_id, 'enrollment_id' => $enrollment->id, 'reference' => 'Mensalidade',
            'billing_type' => 'tuition', 'issue_date' => now()->toDateString(), 'due_date' => now()->addDays(5)->toDateString(),
            'amount' => 500, 'original_amount' => 500, 'balance' => 500, 'status' => 'open',
            'created_at' => now(), 'updated_at' => now(),
        ], $data));

        return Invoice::query()->findOrFail($id);
    }

    private function fakeAsaas(): void
    {
        config(['asaas.api_key' => 'test-key']);

        Http::fake(fn (Request $request) => match (true) {
            str_contains($request->url(), '/pixQrCode') => Http::response([
                'encodedImage' => 'img', 'payload' => 'pix-payload', 'expirationDate' => '2026-12-31 23:59:59', 'description' => 'Mensalidade',
            ]),
            str_contains($request->url(), '/payments') => Http::response(['id' => 'pay_1', 'invoiceUrl' => 'https://asaas.test/i/pay_1']),
            $request->method() === 'GET' && str_contains($request->url(), '/customers') => Http::response(['data' => []]),
            str_contains($request->url(), '/customers') => Http::response(['id' => 'cus_1']),
            default => Http::response([], 404),
        });
    }
}
