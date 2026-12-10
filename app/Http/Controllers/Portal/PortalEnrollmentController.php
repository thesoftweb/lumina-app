<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\AssistantDocument;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Enrollment;
use App\Services\Admissions\ContractClauses;
use App\Services\Admissions\EnrollmentKit;
use App\Services\ReportCardService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/** Documentos de uma matrícula da família: boletim, guia do aluno, contrato e arquivos do kit. */
class PortalEnrollmentController extends Controller
{
    public function reportCard(Request $request, Enrollment $enrollment, ReportCardService $service)
    {
        $this->authorizeEnrollment($request, $enrollment);
        abort_unless(PortalController::hasSchoolRecords($enrollment), 404);

        $filename = 'boletim-'.str($enrollment->student->name)->slug().'-'.($enrollment->academicYear?->year ?? $enrollment->id).'.pdf';

        return Pdf::loadView('report-cards.pdf', $service->forEnrollment($enrollment))->setPaper('a4')->stream($filename);
    }

    public function guide(Request $request, Enrollment $enrollment)
    {
        $this->authorizeEnrollment($request, $enrollment);
        $kit = EnrollmentKit::for($enrollment);
        abort_unless($kit->isAvailable(), 404);

        return Pdf::loadView('pdf.enrollment-guide', ['kit' => $kit])->setPaper('a4')->stream($kit->guideFilename());
    }

    public function contract(Request $request, Enrollment $enrollment)
    {
        $this->authorizeEnrollment($request, $enrollment);

        $enrollment->load(['student.customer.city.state', 'classroom.level', 'academicYear', 'plan']);
        $company = Company::current()?->loadMissing('city.state');

        return response()->view('enrollments.contract', [
            'enrollment' => $enrollment,
            'student' => $enrollment->student,
            'customer' => $enrollment->student?->customer,
            'company' => $company,
            'clauses' => ContractClauses::render($enrollment, $company?->name, $company?->contract_clauses, $enrollment->tuitionBreakdown()),
            'autoPrint' => false,
            'generatedBy' => 'Portal da família',
        ])->header('X-Robots-Tag', 'noindex, nofollow');
    }

    /** Arquivo do kit (lista de material, calendário): só os documentos do ano e da série da matrícula. */
    public function document(Request $request, Enrollment $enrollment, AssistantDocument $document)
    {
        $this->authorizeEnrollment($request, $enrollment);
        abort_unless(EnrollmentKit::for($enrollment)->documents()->contains('id', $document->id), 404);

        $disk = Storage::disk(AssistantDocument::DISK);
        abort_unless($disk->exists($document->file_path), 404);

        return $disk->response($document->file_path, $document->downloadName());
    }

    private function authorizeEnrollment(Request $request, Enrollment $enrollment): void
    {
        /** @var Customer $customer */
        $customer = $request->attributes->get('portalCustomer');

        abort_unless($enrollment->student && (int) $enrollment->student->customer_id === (int) $customer->id, 404);
    }
}
