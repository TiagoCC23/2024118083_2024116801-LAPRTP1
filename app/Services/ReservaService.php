<?php

namespace App\Services;

use App\Enums\EstadoReserva;
use App\Mail\ReservaCriada;
use App\Models\Ocupacao;
use App\Models\Reserva;
use App\Models\Utilizador;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;

class ReservaService
{

    public function __construct(
        private FeriadosService $feriadosService,
    )
    {
    }

    /**
     * Cria a reserva com todas as regras de negócio, independentemente
     * de o pedido vir do formulário Web ou da API da Ray.
     *
     * @return array{reserva: Reserva, email_enviado: bool}
     */
    public function criar(Utilizador $utilizador, array $dados): array
    {
        $data = Carbon::parse($dados['data']); /* Converte a string da data (ex.: "2027-01-01") para um objeto Carbon para depois perguntar à API se é feriado.*/
        $feriado = $this->feriadosService->getNomeFeriados($data);

        if ($feriado !== null) {
            Log::info('Reserva bloqueada por feriado.', [
                'utilizador_id' => $utilizador->id,
                'data' => $data->toDateString(),
                'feriado' => $feriado,
            ]);

            throw ValidationException::withMessages([
                'data' => "Não é possível reservar salas em feriados ({$feriado} - {$data->format('d/m/Y')}).",
            ]);
        }
        /* Guarda na Base de dados*/
        $reserva = DB::transaction(function () use ($utilizador, $dados) {
            $reserva = Reserva::create([
                'data' => $dados['data'],
                'quantidade_pessoas' => $dados['quantidade_pessoas'],
                'tipo_de_uso' => $dados['tipo_de_uso'],
                'sala_id' => $dados['sala_id'],
                'utilizador_id' => $utilizador->id,
                'estado' => EstadoReserva::Pendente,
            ]);
            $reserva->horarios()->sync($dados['horarios']);
            return $reserva;
        });
        $reserva->load(['utilizador', 'sala', 'horarios']);

        Log::info('Reserva criada.', [
            'reserva_id' => $reserva->id,
            'utilizador_id' => $utilizador->id,
            'sala_id' => $reserva->sala_id,
            'data' => $data->toDateString(),
        ]);

        $emailEnviado = true;

        try {
            Mail::to($utilizador->email)->send(new ReservaCriada($reserva));
        } catch (\Throwable $e) {
            $emailEnviado = false;

            Log::error('Reserva criada, mas falhou o envio do email de confirmação.', [
                'reserva_id' => $reserva->id,
                'utilizador_id' => $utilizador->id,
                'erro' => $e->getMessage(),
            ]);
        }

        return [
            'reserva' => $reserva,
            'email_enviado' => $emailEnviado,
        ];
    }
}
