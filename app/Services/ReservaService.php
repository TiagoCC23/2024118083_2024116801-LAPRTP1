<?php

namespace App\Services;

use App\Enums\EstadoReserva;
use App\Mail\ReservaCriada;
use App\Mail\ReservaAprovada;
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
        $this->validarDiaNormal($data, $utilizador);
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
    /**
     * Atualiza uma reserva existente e os seus horários associados.
     * Se o admin alterar o estado na edição, delega em alterarEstado()
     * para garantir o log de transição e o envio do email de aprovação.
     *
     * @param Reserva    $reserva    A reserva que já existe na BD (vinda do route model binding)
     * @param array      $dados      Os dados já validados pelo ReservaRequest ($request->validated())
     * @param Utilizador $utilizador Quem está a fazer a edição ($request->user())
     * @return Reserva               A reserva já atualizada e com as relações carregadas
     */
    public function atualizar(Reserva $reserva, array $dados, Utilizador $utilizador): Reserva
    {
        /* Impede editar uma reserva para um feriado */
        $data = Carbon::parse($dados['data']);
        $this->validarDiaNormal($data, $utilizador);

        /* Guarda o estado atual antes do update para só chamar alterarEstado() se mudar mesmo */
        $estadoAnterior = $reserva->estado instanceof EstadoReserva
            ? $reserva->estado->value
            : $reserva->estado;

        /* Só o admin pode alterar o estado através da edição */
        $novoEstado = null;
        if ($utilizador->isAdmin() && isset($dados['estado'])) {
            $novoEstado = $dados['estado'] instanceof EstadoReserva
                ? $dados['estado']
                : EstadoReserva::from($dados['estado']);
        }

        $campos = [
            'data'               => $dados['data'],
            'quantidade_pessoas' => $dados['quantidade_pessoas'],
            'tipo_de_uso'        => $dados['tipo_de_uso'],
            'sala_id'            => $dados['sala_id'],
        ];

        $reserva = DB::transaction(function () use ($reserva, $campos, $dados) {
            $reserva->update($campos);
            $reserva->horarios()->sync($dados['horarios']);

            return $reserva;
        });

        $contextoLog = [
            'reserva_id'    => $reserva->id,
            'utilizador_id' => $utilizador->id,
            'sala_id'       => $reserva->sala_id,
            'data'          => $data->toDateString(),
        ];

        if ($novoEstado !== null) {
            $contextoLog['estado'] = $novoEstado->value;
        }

        Log::info('Reserva atualizada.', $contextoLog);

        /* Se o admin mudou o estado, delega em alterarEstado() (log de transição + email) */
        if ($novoEstado !== null && $novoEstado->value !== $estadoAnterior) {
            $reserva = $this->alterarEstado($reserva, $novoEstado, $utilizador)['reserva'];
        }

        /* Carrega as relações necessárias para a resposta da API */
        $reserva->load(['utilizador', 'sala.edificio', 'horarios']);

        return $reserva;
    }

    /**
     * Altera o estado de uma reserva (aprovar, rejeitar, cancelar, etc.).
     * Não usa DB::transaction() porque é um único UPDATE numa tabela só (já é atómico).
     *
     * @return array{reserva: Reserva, email_enviado: bool}
     */
    public function alterarEstado(Reserva $reserva, EstadoReserva $novoEstado, Utilizador $admin): array
    {
        /* Guarda o estado anterior da reserva antes do update para ficar no log de onde -> para onde mudou*/
        $estadoAnterior = $reserva->estado;

        $reserva->update(['estado' => $novoEstado]);

        Log::info('Estado da reserva alterado.', [
            'reserva_id'      => $reserva->id,
            'estado_anterior' => $estadoAnterior instanceof EstadoReserva ? $estadoAnterior->value : $estadoAnterior,
            'estado_novo'     => $novoEstado->value,
            'admin_id'        => $admin->id,
        ]);


        $emailEnviado = true; /* Começa a true e só muda para false se o SMTP falhar na tentativa de envio de um email */

        if ($novoEstado === EstadoReserva::Confirmada) {
            $reserva->load(['utilizador', 'sala', 'horarios']);

            try {
                Mail::to($reserva->utilizador->email)->send(new ReservaAprovada($reserva));
            } catch (\Throwable $e) {
                $emailEnviado = false;

                Log::error('Estado atualizado para confirmada, mas falhou o envio do email de aprovação.', [
                    'reserva_id'    => $reserva->id,
                    'utilizador_id' => $reserva->utilizador_id,
                    'admin_id'      => $admin->id,
                    'erro'          => $e->getMessage(),
                ]);
            }
        }

        return [
            'reserva'       => $reserva,
            'email_enviado' => $emailEnviado,
        ];
    }
    private function validarDiaNormal(Carbon $data, Utilizador $utilizador): void{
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
    }

    }
