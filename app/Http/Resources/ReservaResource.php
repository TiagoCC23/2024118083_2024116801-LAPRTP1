<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReservaResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'data_reserva' => $this->data?->format('Y-m-d'),
            'quantidade_pessoas' => $this->quantidade_pessoas,
            'tipo_de_uso' => $this->tipo_de_uso,
            'tipo_de_uso_label' => $this->tipo_de_uso_label,
            'estado' => $this->estado?->value ?? $this->estado,
            'criado_em' => $this->criado_em?->toIso8601String(),
            'sala' => $this->whenLoaded('sala', fn () => [
                'id' => $this->sala->id,
                'nome_numero' => $this->sala->nome_numero,
                'capacidade_maxima' => $this->sala->capacidade_maxima,
                'edificio' => $this->sala->relationLoaded('edificio') && $this->sala->edificio ? [
                    'id' => $this->sala->edificio->id,
                    'nome' => $this->sala->edificio->nome,
                    'sigla' => $this->sala->edificio->sigla,
                ] : null,
            ]),
            'utilizador' => $this->whenLoaded('utilizador', fn () => [
                'id' => $this->utilizador->id,
                'nome' => $this->utilizador->nome,
                'email' => $this->utilizador->email,
            ]),
            'horarios' => $this->whenLoaded('horarios', fn () => $this->horarios->map(fn ($h) => [
                'id' => $h->id,
                'hora_inicio' => substr($h->hora_inicio, 0, 5),
                'hora_fim' => substr($h->hora_fim, 0, 5),
                'intervalo' => $h->intervalo,
            ])->values()),
            'avaliacao' => $this->whenLoaded('avaliacao', fn () => $this->avaliacao ? [
                'id' => $this->avaliacao->id,
                'nota' => $this->avaliacao->nota,
                'comentario' => $this->avaliacao->comentario,
            ] : null),
        ];
    }
}
