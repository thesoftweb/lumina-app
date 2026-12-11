<?php

use App\Http\Controllers\AsaasWebhookController;
use App\Http\Controllers\DocumentVerificationController;
use App\Http\Controllers\EnrollmentContractController;
use App\Http\Controllers\EnrollmentKitController;
use App\Http\Controllers\EnrollmentSheetController;
use App\Http\Controllers\Finance\BillFileController;
use App\Http\Controllers\IssuedDocumentController;
use App\Http\Controllers\Portal\PortalAgendaController;
use App\Http\Controllers\Portal\PortalAuthController;
use App\Http\Controllers\Portal\PortalController;
use App\Http\Controllers\Portal\PortalEnrollmentController;
use App\Http\Controllers\Portal\PortalEventController;
use App\Http\Controllers\Portal\PortalInvoiceController;
use App\Http\Controllers\ReportCardController;
use App\Http\Controllers\Reports\ReportPrintController;
use App\Http\Middleware\EnsurePortalCustomer;
use App\Http\Middleware\VerifyAsaasWebhookToken;
use App\Models\Company;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    // O site continua no ar mesmo se o banco falhar; só não mostra o telefone
    return view('welcome', ['company' => rescue(fn () => Company::current())]);
});

// A pré-matrícula pública foi retirada: links já divulgados levam à página inicial, sem erro
Route::redirect('pre-matricula/{path?}', '/')->where('path', '.*');

// Webhook do Asaas (sem CSRF; autenticado pelo token do cabeçalho asaas-access-token)
Route::post('/webhooks/asaas', [AsaasWebhookController::class, 'handle'])
    ->middleware(VerifyAsaasWebhookToken::class)
    ->name('webhook.asaas');

// Portal da família: acesso com o CPF do responsável e a data de nascimento de um dos alunos
Route::prefix('portal')->name('portal.')->group(function () {
    Route::get('login', [PortalAuthController::class, 'login'])->name('login');
    Route::post('access', [PortalAuthController::class, 'access'])->name('access');
    Route::post('sair', [PortalAuthController::class, 'logout'])->name('logout');

    Route::middleware(EnsurePortalCustomer::class)->group(function () {
        Route::get('aluno', [PortalController::class, 'home'])->name('show');
        Route::get('faturas', [PortalController::class, 'invoices'])->name('invoices.index');
        Route::get('matriculas', [PortalController::class, 'students'])->name('enrollments.index');
        Route::get('meus-dados', [PortalController::class, 'profile'])->name('profile');
        Route::post('meus-dados', [PortalController::class, 'updateProfile'])->middleware('throttle:10,1')->name('profile.update');

        Route::get('invoices/{invoice}/pix-qrcode', [PortalInvoiceController::class, 'pix'])->middleware('throttle:20,1')->name('invoices.pix-qrcode');
        Route::get('faturas/{invoice}/situacao', [PortalInvoiceController::class, 'status'])->middleware('throttle:60,1')->name('invoices.status');
        Route::get('faturas-em-aberto', [PortalInvoiceController::class, 'pending'])->middleware('throttle:30,1')->name('invoices.pending');
        Route::get('pagamentos/{payment}/recibo', [PortalInvoiceController::class, 'receipt'])->middleware('throttle:20,1')->name('payments.receipt');

        Route::get('matriculas/{enrollment}/boletim', [PortalEnrollmentController::class, 'reportCard'])->name('enrollments.report-card');
        Route::get('matriculas/{enrollment}/guia', [PortalEnrollmentController::class, 'guide'])->name('enrollments.guide');
        Route::get('matriculas/{enrollment}/contrato', [PortalEnrollmentController::class, 'contract'])->name('enrollments.contract');
        Route::get('matriculas/{enrollment}/documentos/{document}', [PortalEnrollmentController::class, 'document'])->name('enrollments.document');

        Route::get('eventos/{event}', [PortalEventController::class, 'show'])->whereNumber('event')->name('events.show');
        Route::post('eventos/{event}/alunos/{enrollment}/pagar', [PortalEventController::class, 'pay'])->middleware('throttle:20,1')->name('events.pay');

        Route::get('agendas', [PortalAgendaController::class, 'index'])->name('agendas.index');
        Route::get('agendas/{id}', [PortalAgendaController::class, 'show'])->whereNumber('id')->name('agendas.show');
    });

    Route::redirect('student', '/portal/aluno');
});

// Documentos emitidos: impressão para a equipe e verificação pública de autenticidade
Route::get('documentos-emitidos/{issuedDocument}', [IssuedDocumentController::class, 'show'])
    ->middleware('auth')
    ->name('issued-documents.print');
Route::get('documentos-emitidos/{issuedDocument}/pdf', [IssuedDocumentController::class, 'pdf'])
    ->middleware('auth')
    ->name('issued-documents.pdf');
Route::get('carteirinhas/imprimir', [IssuedDocumentController::class, 'cards'])
    ->middleware('auth')
    ->name('pickup-cards.print');

Route::middleware('throttle:30,1')->group(function () {
    Route::get('verificar', [DocumentVerificationController::class, 'form'])->name('documents.verify.form');
    Route::get('verificar/{code}', [DocumentVerificationController::class, 'show'])->name('documents.verify');
});

Route::prefix('enrollments')->name('enrollments.')->group(function () {
    Route::get('{enrollment}/sheet', [EnrollmentSheetController::class, 'show'])->middleware('auth')->name('sheet');
    Route::get('{enrollment}/contract', [EnrollmentContractController::class, 'show'])->middleware('auth')->name('contract');
    Route::get('{enrollment}/guia', [EnrollmentKitController::class, 'guide'])->middleware('auth')->name('guide');
});

Route::get('documentos-para-envio/{assistantDocument}', [EnrollmentKitController::class, 'document'])
    ->middleware('auth')
    ->name('assistant-documents.file');

Route::get('relatorios/{report}/imprimir', [ReportPrintController::class, 'show'])
    ->middleware('auth')
    ->name('reports.print');

Route::get('financeiro/contas-a-pagar/{bill}/{file}', [BillFileController::class, 'show'])
    ->middleware('auth')
    ->whereIn('file', ['anexo', 'comprovante'])
    ->name('bills.file');

Route::middleware('auth')->prefix('report-cards')->name('report-cards.')->group(function () {
    Route::get('{enrollment}', [ReportCardController::class, 'show'])->name('show');
    Route::get('{enrollment}/pdf', [ReportCardController::class, 'download'])->name('pdf');
});
