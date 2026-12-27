<?php

namespace App\Http\Controllers;

use Illuminate\Validation\Rule;
use App\Models\Edificio;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Log;
use Illuminate\Http\Request;

class EdificioController extends Controller
{
    /**
     * @param Edificio|null $edificio
     * @return array
     */
    private function rules(?Edificio $edificio = null): array
    {
        return [
            'nome'  => ['required', 'string', 'max:255', Rule::unique('edificios', 'nome')->ignore($edificio)],
            'sigla'  => ['required', 'string', 'max:5', Rule::unique('edificios', 'sigla')->ignore($edificio)],
            'imagem' => ['nullable', 'string'],
        ];
    }


    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $edificios = Edificio::withCount('salas')->paginate(5);
        return view('edificios.index', compact('edificios'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        $edificio = new Edificio();
        return view('edificios.create', compact('edificio'));
    }


    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $validatedData = $request->validate($this->rules());
        $edificio= Edificio::create($validatedData);
        Log::info('Edifício criado.', [
            'edificio_id'   => $edificio->id,
            'utilizador_id' => auth()->id(),
        ]);
        return redirect()->route('edificios.index')->with('success', 'Edifício criado com sucesso!');
    }

    /**
     * Display the specified resource.
     */
    public function show(Edificio $edificio)
    {
        $edificio->load('salas');
        return view('edificios.show', compact('edificio'));
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Edificio $edificio)
    {
        return view('edificios.edit', compact('edificio'));
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, Edificio $edificio)
    {
        $validatedData = $request->validate($this->rules($edificio));
        $edificio -> update($validatedData);
        Log::info('Edifício atualizado.', [
            'edificio_id'   => $edificio->id,
            'utilizador_id' => auth()->id(),
        ]);
        return redirect()->route('edificios.index')->with('success', 'Atualizado com Sucesso');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Edificio $edificio)
    {
        /* Tentativa de apagar uma edifícios com salas*/
        if ($edificio->salas()->exists()) {
            Log::warning('Tentativa de eliminar edifício com salas associadas.', [
                'edificio_id'   => $edificio->id,
                'utilizador_id' => auth()->id(),
            ]);

            return back()->with('error', 'Não é possível apagar este edifício porque ainda tem salas associadas.');
        }

        try {
            $id = $edificio->id;
            $edificio->delete();

            Log::info('Edifício eliminado.', [
                'edificio_id'   => $id,
                'utilizador_id' => auth()->id(),
            ]);

            return redirect()->route('edificios.index')
                ->with('success', 'Registo apagado com sucesso');
        } catch (QueryException $e) {
            Log::warning('Falha ao eliminar edifício.', [
                'edificio_id'       => $edificio->id,
                'utilizador_id' => auth()->id(),
                'erro'          => $e->getMessage(),
            ]);

            return back()->with('error', 'Não é possível apagar este edifício porque existem registos associados.');
        }
    }
}
