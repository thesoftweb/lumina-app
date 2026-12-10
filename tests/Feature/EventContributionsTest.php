<?php

namespace Tests\Feature;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentType;
use App\Filament\Resources\Events\EventResource;
use App\Filament\Resources\Events\Pages\CreateEvent;
use App\Filament\Resources\Events\Pages\EventParticipation;
use App\Models\Classroom;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Enrollment;
use App\Models\Event;
use App\Models\EventParticipant;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\Level;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Services\Events\EventContributions;
use App\Services\Portal\PortalAuth;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class EventContributionsTest extends TestCase
{
    use RefreshDatabase;

    private Customer $family;

    private Enrollment $ana;

    private Enrollment $bruno;

    private Enrollment $caio;

    private Enrollment $dora;

    private Event $event;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::create(['name' => 'Escola Eventos', 'email' => 'escola@example.test']);
        $level = Level::create(['name' => 'Fundamental']);
        $first = Classroom::create(['name' => '1º A', 'level_id' => $level->id]);
        $second = Classroom::create(['name' => '2º A', 'level_id' => $level->id]);
        $other = Classroom::create(['name' => '5º A', 'level_id' => $level->id]);

        $this->family = Customer::create(['name' => 'Maria Família', 'document' => '123.456.789-01', 'email' => 'maria@example.test']);
        $this->ana = $this->enroll($this->family, 'Ana', $first);
        $this->bruno = $this->enroll($this->family, 'Bruno', $second);
        $this->caio = $this->enroll($this->family, 'Caio', $other);

        $neighbor = Customer::create(['name' => 'Outra Família', 'document' => '109.876.543-21', 'email' => 'outra@example.test']);
        $this->dora = $this->enroll($neighbor, 'Dora', $first);

        $this->event = Event::create([
            'company_id' => $company->id, 'name' => 'Festa junina', 'type' => 'celebration', 'description' => 'Traje caipira.',
            'starts_at' => now()->addDays(12)->setTime(15, 0), 'amount' => 30, 'due_date' => now()->addDays(10), 'status' => 'active',
        ]);
        $this->event->classrooms()->attach([$first->id, $second->id]);
    }

    public function test_event_appears_in_the_agenda_with_one_line_per_child(): void
    {
        $this->asFamily();

        $this->get('/portal/agendas')->assertOk()
            ->assertSee('Festa junina')
            ->assertSee('Contribuição de R$ 30,00 por aluno')
            ->assertSee(route('portal.events.show', $this->event));

        $this->get('/portal/aluno')->assertOk()->assertSee('Festa junina');

        $this->get(route('portal.events.show', $this->event))->assertOk()
            ->assertSee('Traje caipira.')
            ->assertSee('Ana')
            ->assertSee('Bruno')
            ->assertDontSee('Caio')
            ->assertSee(route('portal.events.pay', [$this->event, $this->ana]))
            ->assertSee(route('portal.events.pay', [$this->event, $this->bruno]));
    }

    public function test_each_child_pays_separately_and_siblings_are_not_summed(): void
    {
        $this->fakeAsaas();
        $this->asFamily();

        $this->postJson(route('portal.events.pay', [$this->event, $this->ana]))->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.amount', 'R$ 30,00')
            ->assertJsonPath('data.title', 'Contribuição: Festa junina');

        // Abrir de novo reaproveita a mesma cobrança
        $this->postJson(route('portal.events.pay', [$this->event, $this->ana]))->assertOk();
        $this->postJson(route('portal.events.pay', [$this->event, $this->bruno]))->assertOk();

        $invoices = Invoice::query()->where('billing_type', 'event')->get();
        $this->assertCount(2, $invoices);
        $this->assertEqualsCanonicalizing([$this->ana->id, $this->bruno->id], $invoices->pluck('enrollment_id')->all());
        $this->assertSame([30.0, 30.0], $invoices->map(fn (Invoice $invoice): float => (float) $invoice->amount)->all());

        $anaInvoice = $invoices->firstWhere('enrollment_id', $this->ana->id);
        $this->postJson(route('portal.events.pay', [$this->event, $this->ana]))
            ->assertJsonPath('data.statusUrl', route('portal.invoices.status', $anaInvoice));

        // Filho fora das turmas do evento e aluno de outra família
        $this->postJson(route('portal.events.pay', [$this->event, $this->caio]))->assertStatus(422);
        $this->postJson(route('portal.events.pay', [$this->event, $this->dora]))->assertNotFound();
    }

    public function test_payment_marks_only_that_child_and_shows_in_the_participation_list(): void
    {
        $anaInvoice = app(EventContributions::class)->invoiceFor($this->event, $this->ana);
        $this->pay($anaInvoice);

        $this->asFamily();
        $this->get(route('portal.events.show', $this->event))->assertOk()
            ->assertSee('Pago em '.today()->format('d/m/Y'))
            ->assertSee('Contribuir com PIX');
        $this->getJson(route('portal.invoices.status', $anaInvoice))->assertJson(['paid' => true]);

        $this->actingAsAdmin();
        Livewire::test(EventParticipation::class, ['record' => $this->event->getRouteKey()])
            ->assertCanSeeTableRecords([$this->ana, $this->bruno, $this->dora])
            ->assertCanNotSeeTableRecords([$this->caio])
            ->assertSee('1 de 3 alunos contribuíram')
            ->filterTable('state', EventParticipant::PAID)
            ->assertCanSeeTableRecords([$this->ana])
            ->assertCanNotSeeTableRecords([$this->bruno, $this->dora]);

        Livewire::test(EventParticipation::class, ['record' => $this->event->getRouteKey()])
            ->filterTable('state', EventParticipant::NOT_STARTED)
            ->assertCanSeeTableRecords([$this->bruno, $this->dora])
            ->assertCanNotSeeTableRecords([$this->ana]);
    }

    public function test_office_registers_a_cash_contribution(): void
    {
        $this->actingAsAdmin();

        Livewire::test(EventParticipation::class, ['record' => $this->event->getRouteKey()])
            ->callTableAction('receive', $this->bruno, ['payment_method' => PaymentType::CASH->value, 'payment_date' => today()->toDateString()])
            ->assertHasNoTableActionErrors();

        $invoice = Invoice::query()->where('enrollment_id', $this->bruno->id)->sole();
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertSame(PaymentType::CASH, $invoice->payments()->sole()->payment_method);
        $this->assertSame(1, app(EventContributions::class)->summary($this->event)['paid']);
        $this->assertEquals(30.0, app(EventContributions::class)->summary($this->event)['collected']);
    }

    public function test_unpaid_contributions_are_canceled_after_the_deadline(): void
    {
        $contributions = app(EventContributions::class);
        $open = $contributions->invoiceFor($this->event, $this->ana);
        $paid = $contributions->invoiceFor($this->event, $this->bruno);
        $this->pay($paid);

        $this->travel(11)->days();
        $this->artisan('events:cancel-expired')->assertSuccessful();

        $this->assertSame(InvoiceStatus::Canceled, $open->fresh()->status);
        $this->assertSame(InvoiceStatus::Paid, $paid->fresh()->status);
        $this->assertSame(EventParticipant::NOT_STARTED, EventParticipant::query()->where('enrollment_id', $this->ana->id)->sole()->state());

        // Depois do prazo a família não gera mais cobrança; a secretaria ainda pode receber
        $this->asFamily();
        $this->get(route('portal.events.show', $this->event))->assertOk()->assertSee('Prazo encerrado');
        $this->postJson(route('portal.events.pay', [$this->event, $this->ana]))->assertStatus(422);
        $this->get('/portal/faturas')->assertOk()->assertDontSee('Contribuição: Festa junina');

        $contributions->receive($this->event, $this->ana, PaymentType::CASH, today());
        $this->assertSame(2, $contributions->summary($this->event)['paid']);
    }

    public function test_closed_events_leave_the_portal(): void
    {
        $this->event->update(['status' => 'closed']);
        $this->asFamily();

        $this->get('/portal/agendas')->assertOk()->assertDontSee('Festa junina');
        $this->get(route('portal.events.show', $this->event))->assertNotFound();
    }

    public function test_office_creates_an_event_for_classrooms(): void
    {
        $this->actingAsAdmin();
        $classroom = $this->ana->classroom_id;

        Livewire::test(CreateEvent::class)
            ->fillForm([
                'name' => 'Passeio ao museu', 'type' => 'trip', 'classrooms' => [$classroom],
                'starts_at' => now()->addMonth()->toDateTimeString(), 'amount' => 45,
                'due_date' => now()->addWeeks(3)->toDateString(), 'status' => 'active',
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $event = Event::query()->where('name', 'Passeio ao museu')->sole();
        $this->assertSame(Company::current()->id, $event->company_id);
        $this->assertSame(now()->addWeeks(3)->toDateString(), $event->due_date->toDateString());
        $this->assertTrue($event->acceptsPayments());
        $this->assertSame([$classroom], $event->classrooms()->pluck('classrooms.id')->all());
    }

    public function test_teacher_of_the_classroom_has_no_access_to_events(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('teacher');
        $teacher = Teacher::create(['name' => 'Professora', 'user_id' => $user->id]);
        $teacher->classrooms()->attach($this->ana->classroom_id);
        $this->actingAs($user);

        $this->assertFalse($user->can('viewAny', Event::class));
        $this->assertFalse($user->can('view', $this->event));
        $this->get(EventResource::getUrl('participation', ['record' => $this->event]))->assertForbidden();
    }

    private function enroll(Customer $customer, string $name, Classroom $classroom): Enrollment
    {
        $student = Student::create(['customer_id' => $customer->id, 'name' => $name, 'date_of_birth' => '2016-01-01']);

        return Enrollment::create([
            'student_id' => $student->id, 'classroom_id' => $classroom->id,
            'enrollment_date' => now()->toDateString(), 'status' => 'active',
        ]);
    }

    private function pay(Invoice $invoice): void
    {
        InvoicePayment::create(['invoice_id' => $invoice->id, 'payment_date' => today()->toDateString(), 'amount' => $invoice->amount, 'payment_method' => 'pix']);
        $invoice->update(['status' => InvoiceStatus::Paid->value, 'balance' => 0]);
    }

    private function asFamily(): void
    {
        $this->withSession([PortalAuth::SESSION_KEY => $this->family->id]);
    }

    private function actingAsAdmin(): void
    {
        $this->seed(RolePermissionSeeder::class);
        $user = User::factory()->create();
        $user->assignRole('admin');
        $this->actingAs($user);
    }

    private function fakeAsaas(): void
    {
        config(['asaas.api_key' => 'test-key']);
        $sequence = 0;

        Http::fake(function (Request $request) use (&$sequence) {
            return match (true) {
                str_contains($request->url(), '/pixQrCode') => Http::response(['encodedImage' => 'img', 'payload' => 'pix-payload', 'expirationDate' => '2026-12-31 23:59:59']),
                $request->method() === 'POST' && str_ends_with($request->url(), '/payments') => Http::response(['id' => 'pay_'.(++$sequence), 'invoiceUrl' => 'https://asaas.test/i/'.$sequence]),
                $request->method() === 'GET' && str_contains($request->url(), '/customers') => Http::response(['data' => []]),
                str_contains($request->url(), '/customers') => Http::response(['id' => 'cus_1']),
                default => Http::response([], 404),
            };
        });
    }
}
