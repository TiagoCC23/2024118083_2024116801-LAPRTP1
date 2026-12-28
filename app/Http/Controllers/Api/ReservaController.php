<?php

namespace App\Http\Controllers\Api;

use App\Enums\EstadoReserva;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReservaRequest;
use App\Http\Resources\ReservaResource;
use App\Models\Reserva;
use App\Services\ReservaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Log;

class ReservaController extends Controller
{
    public function __construct(
        private ReservaService $reservaService,
    ) {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();

        $reservas = Reserva::with(['utilizador', 'sala.edificio', 'horarios', 'avaliacao'])
            ->when(!$user->isAdmin(), fn ($q) => $q->where('utilizador_id', $user->id))
            ->when($request->filled('estado'), fn ($q) => $q->where('estado', $request->string('estado')))
            ->when($request->filled('data'), fn ($q) => $q->whereDate('data', $request->string('data')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $termo = '%' . $request->input('q') . '%';
                $q->where(function ($sub) use ($termo) {
                    $sub->where('tipo_de_uso', 'like', $termo)
                        ->orWhereHas('sala', fn ($s) => $s->where('nome_numero', 'like', $termo));
                });
            })
            ->orderByDesc('data')
            ->paginate(10)
            ->withQueryString();

        return ReservaResource::collection($reservas);
    }

    public function store(ReservaRequest $request): JsonResponse
    {
        $resultado = $this->reservaService->criar(
            $request->user(),
            $request->validated(),
        );

        $reserva = $resultado['reserva']->loadMissing([
            'utilizador',
            'sala.edificio',
            'horarios',
            'avaliacao',
        ]);

        return (new ReservaResource($reserva))
            ->additional([
                'meta' => [
                    'email_enviado' => $resultado['email_enviado'],
                ],
            ])
            ->response()
            ->setStatusCode(201);
    }

    public function show(Reserva $reserva): ReservaResource
    {
        Gate::authorize('view', $reserva);
        $reserva->load(['utilizador', 'sala.edificio', 'horarios', 'avaliacao']);

        return new ReservaResource($reserva);
    }

    public function update(ReservaRequest $request, Reserva $reserva): ReservaResource
    {
        Gate::authorize('update', $reserva);

        $reserva = $this->reservaService->atualizar(
            $reserva,
            $request->validated(),
            $request->user(),
        );

        $reserva->loadMissing([
            'utilizador',
            'sala.edificio',
            'horarios',
            'avaliacao',
        ]);

        return new ReservaResource($reserva);
    }

    public function destroy(Request $request, Reserva $reserva): Response
    {
        Gate::authorize('delete', $reserva);

        $id = $reserva->id;
        $salaId = $reserva->sala_id;
        $reserva->delete();

        Log::info('Reserva eliminada via API.', [
            'reserva_id'    => $id,
            'sala_id'       => $salaId,
            'utilizador_id' => $request->user()->id,
        ]);

        return response()->noContent();
    }

    public function alterarEstado(Request $request, Reserva $reserva): ReservaResource
    {
        $validated = $request->validate([
            'estado' => ['required', Rule::enum(EstadoReserva::class)],
        ]);

        $novoEstado = EstadoReserva::from($validated['estado']);
        Gate::authorize('alterarEstado', [$reserva, $novoEstado]);

        $resultado = $this->reservaService->alterarEstado(
            $reserva,
            $novoEstado,
            $request->user(),
        );

        $reserva = $resultado['reserva']->loadMissing([
            'utilizador',
            'sala.edificio',
            'horarios',
            'avaliacao',
        ]);

        return (new ReservaResource($reserva))
            ->additional([
                'meta' => [
                    'email_enviado' => $resultado['email_enviado'],
                ],
            ]);
    }
}
