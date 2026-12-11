<?php

namespace App\Http\Controllers\Finance;

use App\Http\Controllers\Controller;
use App\Models\Bill;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/** Boleto/nota e comprovante das contas a pagar ficam em área privada: só a equipe do financeiro abre. */
class BillFileController extends Controller
{
    public function show(Request $request, Bill $bill, string $file)
    {
        Gate::authorize('view', $bill);

        $path = $file === 'anexo' ? $bill->attachment_path : $bill->receipt_path;
        $disk = Storage::disk(Bill::DISK);
        abort_unless($path && $disk->exists($path), 404, 'Arquivo não encontrado.');

        return $disk->response($path, basename($path));
    }
}
