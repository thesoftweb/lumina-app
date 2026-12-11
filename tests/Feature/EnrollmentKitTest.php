<?php

namespace Tests\Feature;

use App\Enums\KnowledgeCategory;
use App\Enums\SchoolItemKind;
use App\Filament\Resources\AcademicYears\Pages\EditAcademicYear;
use App\Filament\Resources\AcademicYears\Pages\ViewAcademicYear;
use App\Filament\Resources\AcademicYears\RelationManagers\SchoolItemsRelationManager;
use App\Filament\Resources\AssistantDocuments\Pages\ManageAssistantDocuments;
use App\Filament\Resources\Enrollments\Pages\ViewEnrollment;
use App\Filament\Resources\KnowledgeItems\KnowledgeItemResource;
use App\Filament\Resources\KnowledgeItems\Pages\ManageKnowledgeItems;
use App\Models\AcademicYear;
use App\Models\AssistantDocument;
use App\Models\Classroom;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Enrollment;
use App\Models\KnowledgeItem;
use App\Models\Level;
use App\Models\Plan;
use App\Models\SchoolItem;
use App\Models\Student;
use App\Models\User;
use App\Services\Admissions\EnrollmentKit;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class EnrollmentKitTest extends TestCase
{
    use RefreshDatabase;

    private AcademicYear $year;

    private Level $fundamental;

    private Classroom $classroom;

    private Enrollment $enrollment;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(RolePermissionSeeder::class);
        Storage::fake(AssistantDocument::DISK);

        Company::create(['name' => 'Colégio Lumina', 'email' => 'secretaria@lumina.test', 'phone' => '(83) 3333-0000']);
        $this->fundamental = Level::create(['name' => 'Fundamental I']);
        $this->year = AcademicYear::create([
            'description' => '2027', 'year' => 2027, 'start_at' => '2027-02-01',
            'kit_welcome' => '<p>Olá, {responsavel}! Boas-vindas a {aluno} na turma {turma} ({serie}).</p>',
            'kit_routine' => '<h3>Horários</h3><ul><li>Entrada às 7h30</li></ul><script>alert(1)</script>',
        ]);
        $this->classroom = Classroom::create([
            'name' => '3º ano A', 'grade_label' => '3º ano', 'level_id' => $this->fundamental->id, 'academic_year_id' => $this->year->id,
        ]);
        $plan = Plan::create([
            'academic_year_id' => $this->year->id, 'name' => 'Mensal 2027', 'base_amount' => 800, 'has_discount' => false,
            'discount_type' => 'none', 'discount_value' => 0, 'final_value' => 800, 'is_active' => true,
        ]);
        $customer = Customer::create(['name' => 'Maria <b>Silva</b>', 'document' => '096.234.214-94']);
        $student = Student::create([
            'name' => 'Ana Clara', 'customer_id' => $customer->id, 'date_of_birth' => '2018-03-10',
            'gender' => 'F', 'affiliation_1' => 'Maria', 'degree_of_kinship' => 'mãe',
        ]);
        $this->enrollment = Enrollment::create([
            'student_id' => $student->id, 'classroom_id' => $this->classroom->id, 'academic_year_id' => $this->year->id,
            'plan_id' => $plan->id, 'enrollment_date' => '2026-12-01', 'status' => 'reserved', 'day_of_payment' => 10,
        ]);
    }

    private function actingAsRole(string $role): User
    {
        $user = User::factory()->create();
        $user->assignRole($role);
        $this->actingAs($user);

        return $user;
    }

    private function document(array $attributes = []): AssistantDocument
    {
        $path = AssistantDocument::DIRECTORY.'/'.uniqid().'.pdf';
        Storage::disk(AssistantDocument::DISK)->put($path, '%PDF-1.4 teste');

        return AssistantDocument::create(array_merge([
            'title' => 'Documento', 'file_path' => $path, 'file_name' => 'documento.pdf',
            'include_in_kit' => true, 'is_active' => true,
        ], $attributes));
    }

    public function test_kit_takes_only_documents_and_values_for_the_year_level_and_grade(): void
    {
        $other = Level::create(['name' => 'Infantil']);
        $otherYear = AcademicYear::create(['description' => '2026', 'year' => 2026]);

        $list = $this->document(['title' => 'Lista do 3º ano', 'academic_year_id' => $this->year->id, 'level_id' => $this->fundamental->id, 'grade_label' => '3º ANO']);
        $calendar = $this->document(['title' => 'Calendário']);
        $this->document(['title' => 'Lista do 4º ano', 'level_id' => $this->fundamental->id, 'grade_label' => '4º ano']);
        $this->document(['title' => 'Lista do Infantil', 'level_id' => $other->id]);
        $this->document(['title' => 'Calendário 2026', 'academic_year_id' => $otherYear->id]);
        $this->document(['title' => 'Fora do kit', 'include_in_kit' => false]);
        $this->document(['title' => 'Inativo', 'is_active' => false]);

        $book = SchoolItem::create(['academic_year_id' => $this->year->id, 'kind' => SchoolItemKind::Book, 'name' => 'Kit de livros 3º ano', 'level_id' => $this->fundamental->id, 'grade_label' => '3º ano', 'amount' => 950]);
        $shirt = SchoolItem::create(['academic_year_id' => $this->year->id, 'kind' => SchoolItemKind::Uniform, 'name' => 'Camiseta', 'amount' => 45, 'sizes' => ['6', '8']]);
        SchoolItem::create(['academic_year_id' => $this->year->id, 'kind' => SchoolItemKind::Book, 'name' => 'Kit Infantil', 'level_id' => $other->id, 'amount' => 600]);
        SchoolItem::create(['academic_year_id' => $otherYear->id, 'kind' => SchoolItemKind::Book, 'name' => 'Kit 2026', 'amount' => 900]);
        SchoolItem::create(['academic_year_id' => $this->year->id, 'kind' => SchoolItemKind::Fee, 'name' => 'Inativo', 'amount' => 10, 'is_active' => false]);

        $kit = EnrollmentKit::for($this->enrollment);

        $this->assertEqualsCanonicalizing([$list->id, $calendar->id], $kit->documents()->pluck('id')->all());
        $this->assertEqualsCanonicalizing([$book->id, $shirt->id], $kit->items()->pluck('id')->all());
    }

    public function test_texts_get_the_enrollment_data_escaped_and_clean_html(): void
    {
        $kit = EnrollmentKit::for($this->enrollment);

        $this->assertSame('Maria', $kit->variables()['{responsavel}']);
        $this->assertSame('dia 10', $kit->variables()['{vencimento}']);
        $this->assertSame('01/02/2027', $kit->variables()['{inicio_aulas}']);
        $this->assertStringContainsString('800,00', $kit->variables()['{mensalidade}']);

        $welcome = (string) $kit->render($this->year->kit_welcome);
        $this->assertStringContainsString('Boas-vindas a Ana Clara na turma 3º ano A (3º ano)', $welcome);

        $routine = (string) $kit->render($this->year->kit_routine);
        $this->assertStringContainsString('<li>Entrada às 7h30</li>', $routine);
        $this->assertStringNotContainsString('<script', $routine);

        // Nome com marcação entra como texto, nunca como HTML
        $this->year->update(['kit_welcome' => '<p>{aluno} e {responsavel}</p>']);
        $this->enrollment->student->customer->update(['name' => '<b>Maria</b> Silva']);
        $html = (string) EnrollmentKit::for($this->enrollment->fresh())->render($this->year->fresh()->kit_welcome);
        $this->assertStringContainsString('&lt;b&gt;Maria&lt;/b&gt;', $html);

        $this->assertNull($kit->render('<p></p>'));
    }

    public function test_office_downloads_the_guide_pdf_and_teachers_cannot(): void
    {
        $this->actingAsRole('secretary');

        $this->get(route('enrollments.guide', $this->enrollment))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->get(route('enrollments.guide', ['enrollment' => $this->enrollment, 'download' => 1]))
            ->assertOk()
            ->assertDownload('guia-do-aluno-ana-clara-2027.pdf');

        $this->actingAsRole('teacher');
        $this->get(route('enrollments.guide', $this->enrollment))->assertForbidden();
    }

    public function test_documents_are_served_only_to_the_office(): void
    {
        $document = $this->document(['title' => 'Lista de material 3º ano']);

        $this->get(route('assistant-documents.file', $document))->assertRedirect();

        $this->actingAsRole('secretary');
        $this->get(route('assistant-documents.file', ['assistantDocument' => $document, 'download' => 1]))
            ->assertOk()
            ->assertDownload('lista-de-material-3o-ano.pdf');

        Storage::disk(AssistantDocument::DISK)->delete($document->file_path);
        $this->get(route('assistant-documents.file', $document))->assertNotFound();

        $this->actingAsRole('teacher');
        $this->get(route('assistant-documents.file', $document))->assertForbidden();
    }

    public function test_replacing_or_deleting_a_document_removes_the_old_file(): void
    {
        $document = $this->document();
        $old = $document->file_path;

        $document->update(['file_path' => $new = AssistantDocument::DIRECTORY.'/novo.pdf']);
        Storage::disk(AssistantDocument::DISK)->assertMissing($old);

        Storage::disk(AssistantDocument::DISK)->put($new, 'x');
        $document->delete();
        Storage::disk(AssistantDocument::DISK)->assertMissing($new);
    }

    public function test_enrollment_page_offers_the_kit(): void
    {
        $this->actingAsRole('secretary');

        Livewire::test(ViewEnrollment::class, ['record' => $this->enrollment->id])
            ->assertActionExists('enrollmentKit')
            ->mountAction('enrollmentKit')
            ->assertMountedActionModalSee('Guia do aluno 2027')
            ->assertMountedActionModalSee('Contrato de matrícula');
    }

    public function test_office_registers_knowledge_documents_values_and_kit_texts(): void
    {
        $this->actingAsRole('secretary');

        Livewire::test(ManageKnowledgeItems::class)
            ->callAction('create', [
                'question' => 'Qual o horário da tarde?', 'answer' => 'Entrada às 13h e saída às 17h30.',
                'category' => KnowledgeCategory::Routine->value, 'level_ids' => [$this->fundamental->id], 'is_active' => true,
            ])
            ->assertHasNoActionErrors();
        $this->assertDatabaseHas('knowledge_items', ['question' => 'Qual o horário da tarde?', 'category' => 'routine']);

        Livewire::test(ManageAssistantDocuments::class)
            ->callAction('create', [
                'title' => 'Calendário 2027', 'file_path' => UploadedFile::fake()->create('calendario.pdf', 100, 'application/pdf'),
                'academic_year_id' => $this->year->id, 'include_in_kit' => true, 'is_active' => true,
            ])
            ->assertHasNoActionErrors();
        $document = AssistantDocument::query()->where('title', 'Calendário 2027')->firstOrFail();
        $this->assertSame('calendario.pdf', $document->file_name);
        Storage::disk(AssistantDocument::DISK)->assertExists($document->file_path);

        Livewire::test(SchoolItemsRelationManager::class, ['ownerRecord' => $this->year, 'pageClass' => ViewAcademicYear::class])
            ->callTableAction('create', data: [
                'kind' => SchoolItemKind::Uniform->value, 'name' => 'Camiseta manga curta', 'amount' => 45,
                'sizes' => ['4', '6', 'P'], 'required' => true, 'is_active' => true,
            ])
            ->assertHasNoTableActionErrors();
        $this->assertSame(['4', '6', 'P'], SchoolItem::query()->where('name', 'Camiseta manga curta')->firstOrFail()->sizes);

        Livewire::test(EditAcademicYear::class, ['record' => $this->year->id])
            ->fillForm(['kit_routine' => '<p>Entrada às 7h30.</p>'])
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertStringContainsString('Entrada às 7h30.', $this->year->fresh()->kit_routine);
    }

    public function test_only_admin_deletes_knowledge_items(): void
    {
        $item = KnowledgeItem::create(['question' => 'Uniforme?', 'answer' => 'Sim.', 'category' => KnowledgeCategory::Routine]);

        $this->actingAsRole('secretary');
        Livewire::test(ManageKnowledgeItems::class)->assertTableActionHidden('delete', $item);

        $this->actingAsRole('teacher');
        $this->get(KnowledgeItemResource::getUrl())->assertForbidden();
    }
}
