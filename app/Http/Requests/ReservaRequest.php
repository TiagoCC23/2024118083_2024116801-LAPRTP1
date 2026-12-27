<?php

namespace App\Http\Requests;

use App\Enums\EstadoReserva;
use App\Models\Horario;
use App\Models\Reserva;
use App\Models\Sala;
use Carbon\Carbon;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ReservaRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true; // A autorização fina é feita pela ReservaPolicy no controller
    }

    public function rules(): array
    {
        /** @var Reserva|null $reserva */
        $reserva = $this->route('reserva');

        $salaId = $this->input('sala_id');
        $sala = is_numeric($salaId) ? Sala::find((int) $salaId) : null;
        $capacidadeMaxima = $sala ? $sala->capacidade_maxima : 1;

        return [
            'data' => [
                'required',
                'date',
                'after_or_equal:today',
                function (string $attribute, mixed $value, Closure $fail) {
                    try {
                        if (Carbon::parse($value)->isSunday()) {
                            $fail('Não é permitido efetuar reservas ao Domingo.');
                        }
                    } catch (\Throwable) {
                        // A regra 'date' já trata datas inválidas
                    }
                },
            ],
            'quantidade_pessoas' => 'required|integer|min:1|max:' . $capacidadeMaxima,
            'tipo_de_uso' => 'required|string|in:AulaPratica,AulaTeorica,Estudo,Defesa,Palestra,Leitura,Outro,SalaDeEstudo,Laboratorio',
            'sala_id' => 'required|integer|exists:salas,id',
            'horarios' => [
                'required',
                'array',
                'min:1',
                'max:3',
                function (string $attribute, mixed $value, Closure $fail) use ($reserva, $salaId) {
                    if (!is_array($value) || empty($value)) {
                        return;
                    }

                    $idsValidos = array_values(array_filter($value, 'is_numeric'));
                    if (count($idsValidos) !== count($value)) {
                        return;
                    }

                    if (count($idsValidos) > 1) {
                        $blocos = Horario::whereIn('id', $idsValidos)
                            ->orderBy('hora_inicio')
                            ->get(['id', 'hora_inicio', 'hora_fim']);

                        for ($i = 0; $i < $blocos->count() - 1; $i++) {
                            if ($blocos[$i]->hora_fim !== $blocos[$i + 1]->hora_inicio) {
                                $fail('Os horários selecionados têm de ser consecutivos (máximo 3 blocos seguidos).');
                                return;
                            }
                        }
                    }

                    $data = $this->input('data');
                    if (is_numeric($salaId) && $data) {
                        try {
                            $dataNormalizada = Carbon::parse($data)->toDateString();
                        } catch (\Throwable) {
                            return;
                        }

                        $conflito = Reserva::where('sala_id', (int) $salaId)
                            ->whereDate('data', $dataNormalizada)
                            ->whereIn('estado', [EstadoReserva::Pendente, EstadoReserva::Confirmada])
                            ->when($reserva?->exists, fn ($q) => $q->where('id', '!=', $reserva->id))
                            ->whereHas('horarios', fn ($q) => $q->whereIn('horarios.id', $idsValidos))
                            ->exists();

                        if ($conflito) {
                            $fail('Um ou mais horários selecionados já estão ocupados ou com reserva pendente para esta sala neste dia.');
                        }
                    }
                },
            ],
            'horarios.*' => 'integer|exists:horarios,id',
            'estado' => ['sometimes', Rule::enum(EstadoReserva::class)],
        ];
    }
}
