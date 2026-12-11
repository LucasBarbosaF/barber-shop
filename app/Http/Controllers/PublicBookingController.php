<?php

namespace App\Http\Controllers;

use App\Application\Agenda\Actions\ListAvailableSlots;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Superfície pública que sobreviveu à migração para o Portal do Cliente.
 *
 * A reserva em si (página e POST) mora no portal; aqui fica só a consulta de
 * horários, que os planos de recorrência usam para escolher o primeiro corte.
 */
class PublicBookingController extends Controller
{
    public function availability(Request $request, ListAvailableSlots $listAvailableSlots): JsonResponse
    {
        $attributes = $request->validate([
            'barber_id' => ['required', 'integer', 'min:1'],
            'service_id' => ['required', 'integer', 'min:1'],
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        $result = $listAvailableSlots->execute([
            'barber_id' => (int) $attributes['barber_id'],
            'service_id' => (int) $attributes['service_id'],
            'date' => $attributes['date'],
        ]);

        return response()->json(['data' => $result['slots']]);
    }
}
