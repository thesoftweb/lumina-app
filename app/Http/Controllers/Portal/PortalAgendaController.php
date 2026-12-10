<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Services\AgendaService;
use App\Services\Portal\PortalAgenda;
use Illuminate\Http\Request;

class PortalAgendaController extends Controller
{
    public function __construct(private AgendaService $agendas) {}

    /** Comunicados e eventos: próximos primeiro, anteriores numa seção separada. */
    public function index(Request $request, PortalAgenda $agenda)
    {
        return view('portal.agendas.index', $agenda->split($agenda->items($request->attributes->get('portalCustomer'))));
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
