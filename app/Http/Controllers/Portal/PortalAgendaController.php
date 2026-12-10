<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Services\AgendaService;
use Illuminate\Http\Request;

class PortalAgendaController extends Controller
{
    public function __construct(private AgendaService $agendas) {}

    public function index(Request $request)
    {
        return view('portal.agendas.index', [
            'agendas' => $this->agendas->getStudentAgendasForClassrooms(
                PortalController::activeClassroomIds($request->attributes->get('portalCustomer')),
            ),
        ]);
    }

    public function show(Request $request, int $id)
    {
        $agenda = $this->agendas->getStudentAgendasForClassrooms(
            PortalController::activeClassroomIds($request->attributes->get('portalCustomer')),
        )->firstWhere('id', $id);

        abort_unless($agenda, 404);

        return view('portal.agendas.show', ['agenda' => $agenda]);
    }
}
