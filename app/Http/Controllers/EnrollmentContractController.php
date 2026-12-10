<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\Enrollment;
use App\Services\Admissions\ContractClauses;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class EnrollmentContractController extends Controller
{
    /**
     * Contrato de matrícula em A4, pronto para imprimir ou salvar em PDF pelo navegador e colher assinaturas.
     */
    public function show(Request $request, Enrollment $enrollment)
    {
        Gate::authorize('view', $enrollment);

        $enrollment->load(['student.customer.city.state', 'classroom.level', 'academicYear', 'plan']);
        $user = $request->user();
        $company = Company::current($user)?->loadMissing('city.state');

        return view('enrollments.contract', [
            'enrollment' => $enrollment,
            'student' => $enrollment->student,
            'customer' => $enrollment->student?->customer,
            'company' => $company,
            'clauses' => ContractClauses::render($enrollment, $company?->name, $company?->contract_clauses, $enrollment->tuitionBreakdown()),
            'autoPrint' => $request->boolean('print'),
            'generatedBy' => $user->name,
        ]);
    }
}
