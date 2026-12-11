<?php

namespace App\Http\Controllers\Reports;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Reports\Reports;
use Illuminate\Http\Request;

/** Versão A4 dos relatórios, para imprimir ou salvar em PDF pelo navegador. */
class ReportPrintController extends Controller
{
    public function show(Request $request, string $report)
    {
        [$reportClass, $page] = Reports::find($report) ?? abort(404);
        abort_unless($page::canAccess(), 403);

        $filters = $request->query('f', []);

        return view('reports.print', [
            'document' => app($reportClass)->document(is_array($filters) ? $filters : []),
            'company' => Company::current($request->user()),
            'generatedBy' => $request->user()->name,
            'autoPrint' => $request->boolean('print'),
        ]);
    }
}
