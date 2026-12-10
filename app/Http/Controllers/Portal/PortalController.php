<?php

namespace App\Http\Controllers\Portal;

use App\Enums\EnrollmentStatus;
use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\ContactUpdateRequest;
use App\Models\Customer;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Services\AgendaService;
use App\Services\Portal\PortalInvoice;
use App\Services\ReportCardService;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class PortalController extends Controller
{
    public function home(Request $request, AgendaService $agendas)
    {
        $customer = $this->customer($request);
        $unpaid = $this->unpaidInvoices($customer);
        $company = Company::current();
        $overdue = $unpaid->filter(fn (Invoice $invoice): bool => $invoice->isPastDue());

        return view('portal.home', [
            'customer' => $customer,
            'students' => $this->studentsWithCurrentEnrollment($customer),
            'overdue' => $overdue,
            'overdueTotal' => $overdue->sum(fn (Invoice $invoice): float => PortalInvoice::amountDue($invoice, $company)['value']),
            'next' => $unpaid->reject(fn (Invoice $invoice): bool => $invoice->isPastDue())->first(),
            'agendas' => $agendas->getStudentAgendasForClassrooms($this->activeClassroomIds($customer), upcoming: true)->take(3),
            'company' => $company,
            'pendingIds' => $unpaid->pluck('id'),
        ]);
    }

    public function invoices(Request $request)
    {
        $customer = $this->customer($request);
        $students = $customer->students()->orderBy('name')->get(['id', 'name']);
        $studentId = $students->contains('id', (int) $request->query('aluno')) ? (int) $request->query('aluno') : null;
        $tab = $request->query('aba') === 'pagas' ? 'pagas' : 'pagar';

        $base = fn () => Invoice::query()
            ->where('customer_id', $customer->id)
            ->with(['enrollment.student', 'payments'])
            ->when($studentId, fn ($query) => $query->whereHas('enrollment', fn ($query) => $query->where('student_id', $studentId)));

        $unpaid = $base()->unpaid()->orderBy('due_date')->get();

        return view('portal.invoices', [
            'tab' => $tab,
            'students' => $students,
            'studentId' => $studentId,
            'unpaid' => $unpaid,
            'paid' => $tab === 'pagas'
                ? $base()->where('status', 'paid')->orderByDesc('due_date')->paginate(12)->withQueryString()
                : null,
            'company' => Company::current(),
            'pendingIds' => $this->unpaidInvoices($customer)->pluck('id'),
        ]);
    }

    public function students(Request $request, ReportCardService $reportCards)
    {
        $customer = $this->customer($request);

        $students = $customer->students()->orderBy('name')
            ->with(['enrollments' => fn ($query) => $query
                ->where('status', '!=', EnrollmentStatus::Canceled->value)
                ->with(['academicYear', 'classroom.level', 'plan'])])
            ->get();

        // Frequência do ano de cada matrícula que já tem aulas
        $attendance = $students->flatMap->enrollments
            ->filter(fn (Enrollment $enrollment): bool => self::hasSchoolRecords($enrollment))
            ->mapWithKeys(fn (Enrollment $enrollment): array => [$enrollment->id => rescue(fn () => $reportCards->forEnrollment($enrollment)['attendance'], null, false)]);

        return view('portal.students', [
            'students' => $students,
            'attendance' => $attendance,
        ]);
    }

    public function profile(Request $request)
    {
        $customer = $this->customer($request);

        return view('portal.profile', [
            'customer' => $customer,
            'pending' => $customer->pendingContactUpdate,
        ]);
    }

    public function updateProfile(Request $request)
    {
        $customer = $this->customer($request);

        $data = $request->validate([
            'phone' => ['nullable', 'string', 'regex:/^\D*(\d\D*){10,11}$/'],
            'email' => ['nullable', 'email', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'phone.regex' => 'Informe o celular com DDD.',
            'email.email' => 'Informe um e-mail válido.',
        ]);

        $phone = filled($data['phone'] ?? null) ? self::formatPhone($data['phone']) : null;
        $email = filled($data['email'] ?? null) ? mb_strtolower(trim($data['email'])) : null;
        $changes = array_filter([
            'phone' => $phone !== self::formatPhone((string) $customer->phone) ? $phone : null,
            'email' => $email !== mb_strtolower((string) $customer->email) ? $email : null,
        ]);

        if ($changes === []) {
            return back()->withErrors(['phone' => 'Informe um celular ou e-mail diferente do cadastro atual.'])->withInput();
        }

        // Um pedido em aberto por família: o novo substitui o anterior
        $customer->contactUpdateRequests()->pending()->delete();
        $customer->contactUpdateRequests()->create([...$changes, 'notes' => $data['notes'] ?? null, 'status' => ContactUpdateRequest::PENDING]);

        return redirect()->route('portal.profile')->with('status', 'Recebemos sua atualização. A secretaria vai conferir e atualizar o cadastro.');
    }

    /** Matrícula com notas e frequência: o ano já começou e ela está ou esteve em curso. */
    public static function hasSchoolRecords(Enrollment $enrollment): bool
    {
        $start = $enrollment->academicYear?->start_at;

        return in_array($enrollment->status, [EnrollmentStatus::Active, EnrollmentStatus::Started, EnrollmentStatus::Completed], true)
            && ($start === null || ! $start->isFuture());
    }

    private static function formatPhone(string $phone): ?string
    {
        $digits = preg_replace('/\D/', '', $phone);

        if (strlen($digits) === 11) {
            return '('.substr($digits, 0, 2).') '.substr($digits, 2, 5).'-'.substr($digits, 7);
        }

        return strlen($digits) === 10 ? '('.substr($digits, 0, 2).') '.substr($digits, 2, 4).'-'.substr($digits, 6) : null;
    }

    private function customer(Request $request): Customer
    {
        return $request->attributes->get('portalCustomer');
    }

    private function unpaidInvoices(Customer $customer): Collection
    {
        return Invoice::query()->where('customer_id', $customer->id)->unpaid()
            ->with(['enrollment.student', 'payments'])->orderBy('due_date')->get();
    }

    /** Alunos com a matrícula em curso (a ativa; sem ela, a mais recente que não foi cancelada). */
    private function studentsWithCurrentEnrollment(Customer $customer): Collection
    {
        return $customer->students()->orderBy('name')
            ->with(['enrollments' => fn ($query) => $query
                ->where('status', '!=', EnrollmentStatus::Canceled->value)
                ->with(['academicYear', 'classroom'])])
            ->get()
            ->map(function ($student) {
                $student->setRelation('currentEnrollment', $student->enrollments
                    ->sortByDesc(fn (Enrollment $enrollment) => [$enrollment->status === EnrollmentStatus::Active, $enrollment->academicYear?->year ?? 0, $enrollment->id])->first());

                return $student;
            });
    }

    public static function activeClassroomIds(Customer $customer): Collection
    {
        return Enrollment::query()
            ->whereIn('student_id', $customer->students()->select('id'))
            ->where('status', EnrollmentStatus::Active->value)
            ->pluck('classroom_id')->filter()->unique();
    }
}
