<?php

namespace App\Http\Controllers;

use App\Enums\Disponibilidade;
use App\Enums\EstadoReserva;
use App\Models\Horario;
use App\Models\Edificio;
use App\Models\Sala;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SalaController extends Controller
{

    /**
     * @param Sala|null $sala
     * @return array
     */
    private function rules(?Sala $sala = null): array
    {
        return[
            'nome_numero' => ['required', 'string', 'max:50', Rule::unique('salas')->where(fn ($q) => $q->where('edificio_id', request('edificio_id')))->ignore($sala),],
            'capacidade_maxima' => 'required|integer|min:1',
            'tipo_sala' =>'required|string|in:Exame,Trabalho,SalaDeAula,Outro',
            'disponibilidade' => ['required',Rule::enum(Disponibilidade::class)],
            'piso' => 'required|integer',
            'edificio_id' => 'required|integer|exists:edificios,id',
        ];
    }


    public function checkDisponibilidade(Request $request)
    {
        $dataRequest = $request->input('data', date('Y-m-d'));
        $capacidadeRequest = $request->input('capacidade_maxima', 1);

        $request->merge([
            'data' => $dataRequest,
            'capacidade_maxima' => $capacidadeRequest,
        ])->validate([
            'data' => 'required|date',
            'capacidade_maxima' => 'required|integer|min:0',
        ]);

        $totalHorarios = Horario::count(); /* conta a quantidade de blocos de horário que existem num dia*/

        $salasDisponiveis = Sala::with(['edificio',
            /* Carrega apenas as reservas ativas desse dia e os seus horários*/
            'reservas' => function ($query) use ($dataRequest) {
                $query->whereDate('data', $dataRequest)
                    ->whereIn('estado', [EstadoReserva::Pendente, EstadoReserva::Confirmada])
                    ->with('horarios');
            },
        ])
            ->where('capacidade_maxima', '>=', $capacidadeRequest)
            ->get()
            ->map(function (Sala $sala) use ($totalHorarios) {
                $horariosOcupados = $sala->reservas
                    ->flatMap(fn ($reserva) => $reserva->horarios)
                    ->pluck('id')
                    ->unique()
                    ->count();

                // Proteção extra: só marca como ocupada se existirem horários na tabela
                $estaOcupada = $totalHorarios > 0 && $horariosOcupados >= $totalHorarios;

                // Altera apenas em memória (sem save()), para não estragar outros dias
                // Usar ->value funciona quer o Model tenha cast para Enum ou não
                $sala->disponibilidade = $estaOcupada
                    ? Disponibilidade::Ocupado->value
                    : Disponibilidade::Disponivel->value;

                $sala->esta_ocupada = $estaOcupada;

                return $sala;
            })
            ->values();

        return view('salas.disponibilidade', compact('salasDisponiveis', 'dataRequest', 'capacidadeRequest'));
    }


    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $salas = Sala::with('edificio')->paginate(10);
        return view('salas.index', compact('salas'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $sala = new Sala();
        $edificios = Edificio::orderBy('nome')->get();
        $disponibilidades = Disponibilidade::cases();
        return view('salas.create', compact('sala', 'edificios', 'disponibilidades'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validateData = $request->validate($this->rules());
        $sala=Sala::create($validateData);
        Log::info('Sala criada.', [
            'sala_id'       => $sala->id,
            'utilizador_id' => auth()->id(),
        ]);
        return redirect()->route('salas.index')->with('success', 'Sala criada com sucesso');
    }

    /**
     * Display the specified resource.
     */
    public function show(Sala $sala)
    {
        $sala->load('edificio');
        return view('salas.show', compact('sala'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Sala $sala)
    {
        $edificios = Edificio::orderBy('nome')->get();
        $disponibilidades = Disponibilidade::cases();
        return view('salas.edit', compact('sala', 'edificios', 'disponibilidades'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Sala $sala)
    {
        $validadeData = $request->validate($this->rules($sala));
        $sala->update($validadeData);
        Log::info('Sala atualizada.', [
            'sala_id'       => $sala->id,
            'utilizador_id' => auth()->id(),
        ]);
        return redirect()->route('salas.index')->with('success', 'Atualizado com sucesso');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Sala $sala)
    {
        /* Tentativa de apagar uma sala com reservas ou ocupações*/
        if($sala->reservas()->exists() || $sala->ocupacoes()->exists()){
            Log::warning('Tentativa de eliminar sala com registos associados.', [
                'sala_id'       => $sala->id,
                'utilizador_id' => auth()->id(),
            ]);

            return back()->with('error', 'Não é possível apagar esta sala porque ainda tem reservas ou ocupações associadas.');
        }

        /*Evita cascade deletes*/
        try {
            $id = $sala->id;
            $sala->delete();

            Log::info('Sala eliminada.', [
                'sala_id'       => $id,
                'utilizador_id' => auth()->id(),
            ]);

            return redirect()->route('salas.index')
                ->with('success', 'Registo apagado com sucesso');
        } catch (QueryException $e) {
            Log::warning('Falha ao eliminar sala.', [
                'sala_id'       => $sala->id,
                'utilizador_id' => auth()->id(),
                'erro'          => $e->getMessage(),
            ]);

            return back()->with('error', 'Não foi possível apagar esta sala (pode ter registos associados).');
        }
    }
}
