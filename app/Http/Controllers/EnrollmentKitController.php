<?php

namespace App\Http\Controllers;

use App\Models\AssistantDocument;
use App\Models\Enrollment;
use App\Services\Admissions\EnrollmentKit;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/** Kit da matrícula: o guia do aluno em PDF e os documentos para envio, todos só para a equipe. */
class EnrollmentKitController extends Controller
{
    /** Guia do aluno em PDF (dompdf): abre no navegador ou, com ?download=1, baixa o arquivo. */
    public function guide(Request $request, Enrollment $enrollment)
    {
        Gate::authorize('view', $enrollment);

        $kit = EnrollmentKit::for($enrollment);
        abort_unless($kit->isAvailable(), 404, 'A matrícula não tem ano letivo.');

        $pdf = Pdf::loadView('pdf.enrollment-guide', ['kit' => $kit])->setPaper('a4');

        return $request->boolean('download') ? $pdf->download($kit->guideFilename()) : $pdf->stream($kit->guideFilename());
    }

    /** Arquivo de um documento para envio, guardado em disco privado. */
    public function document(Request $request, AssistantDocument $assistantDocument)
    {
        Gate::authorize('view', $assistantDocument);

        $disk = Storage::disk(AssistantDocument::DISK);
        abort_unless($disk->exists($assistantDocument->file_path), 404, 'Arquivo não encontrado.');

        return $request->boolean('download')
            ? $disk->download($assistantDocument->file_path, $assistantDocument->downloadName())
            : $disk->response($assistantDocument->file_path, $assistantDocument->downloadName());
    }
}
