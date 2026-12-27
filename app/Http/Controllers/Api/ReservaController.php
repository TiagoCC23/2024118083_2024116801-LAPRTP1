<?php

namespace App\Http\Controllers\Api;

use App\Enums\EstadoReserva;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReservaRequest;
use App\Http\Resources\ReservaResource;
use App\Mail\ReservaAprovada;
use App\Mail\ReservaCriada;
use App\Models\Reserva;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class ReservaController extends Controller
{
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
        $dados = $request->validated();

        $reserva = Reserva::create([
            'data' => $dados['data'],
            'quantidade_pessoas' => $dados['quantidade_pessoas'],
            'tipo_de_uso' => $dados['tipo_de_uso'],
            'sala_id' => $dados['sala_id'],
            'utilizador_id' => $request->user()->id,
            'estado' => EstadoReserva::Pendente,
        ]);

        $reserva->horarios()->sync($dados['horarios']);
        $reserva->load(['utilizador', 'sala.edificio', 'horarios', 'avaliacao']);

        Mail::to($request->user()->email)->send(new ReservaCriada($reserva));

        return (new ReservaResource($reserva))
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
        $dados = $request->validated();

        $atualizacao = [
            'data' => $dados['data'],
            'quantidade_pessoas' => $dados['quantidade_pessoas'],
            'tipo_de_uso' => $dados['tipo_de_uso'],
            'sala_id' => $dados['sala_id'],
        ];

        if ($request->user()->isAdmin() && isset($dados['estado'])) {
            $atualizacao['estado'] = $dados['estado'];
        }

        $reserva->update($atualizacao);
        $reserva->horarios()->sync($dados['horarios']);
        $reserva->load(['utilizador', 'sala.edificio', 'horarios', 'avaliacao']);

        return new ReservaResource($reserva);
    }

    public function destroy(Reserva $reserva): Response
    {
        Gate::authorize('delete', $reserva);
        $reserva->delete();

        return response()->noContent();
    }

    public function alterarEstado(Request $request, Reserva $reserva): ReservaResource
    {
        $validated = $request->validate([
            'estado' => ['required', Rule::enum(EstadoReserva::class)],
        ]);

        $novoEstado = EstadoReserva::from($validated['estado']);
        Gate::authorize('alterarEstado', [$reserva, $novoEstado]);

        $reserva->update(['estado' => $novoEstado]);
        $reserva->load(['utilizador', 'sala.edificio', 'horarios', 'avaliacao']);

        if ($novoEstado === EstadoReserva::Confirmada) {
            Mail::to($reserva->utilizador->email)->send(new ReservaAprovada($reserva));
        }

        return new ReservaResource($reserva);
    }
}
