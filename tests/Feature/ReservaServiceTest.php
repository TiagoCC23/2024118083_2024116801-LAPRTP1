<?php

namespace Tests\Feature;

use App\Enums\EstadoReserva;
use App\Enums\TipoUtilizador;
use App\Mail\ReservaAprovada;
use App\Mail\ReservaCriada;
use App\Models\Edificio;
use App\Models\Horario;
use App\Models\Reserva;
use App\Models\Sala;
use App\Models\Utilizador;
use App\Services\FeriadosService;
use App\Services\ReservaService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class ReservaServiceTest extends TestCase
{
    use RefreshDatabase;

    private function criarEdificio(string $sigla = 'EA'): Edificio
    {
        return Edificio::create([
            'nome' => 'Edifício ' . $sigla,
            'sigla' => $sigla,
            'imagem' => null,
        ]);
    }

    private function criarSala(Edificio $edificio, string $nomeNumero = '101'): Sala
    {
        return Sala::create([
            'nome_numero' => $nomeNumero,
            'capacidade_maxima' => 30,
            'tipo_sala' => 'aula',
            'disponibilidade' => 'disponivel',
            'piso' => 1,
            'edificio_id' => $edificio->id,
        ]);
    }

    private function criarHorario(string $inicio = '09:00:00', string $fim = '10:00:00'): Horario
    {
        return Horario::create([
            'hora_inicio' => $inicio,
            'hora_fim' => $fim,
        ]);
    }

    private function criarUtilizador(TipoUtilizador $tipo, string $email): Utilizador
    {
        return Utilizador::create([
            'nome' => 'Utilizador Teste',
            'email' => $email,
            'password_hash' => Hash::make('password123'),
            'verificado_em' => now(),
            'tipo_user' => $tipo,
        ]);
    }

    private function mockFeriados(string $dataEsperada, ?string $nomeFeriado): void
    {
        $this->mock(FeriadosService::class, function ($mock) use ($dataEsperada, $nomeFeriado) {
            $mock->shouldReceive('getNomeFeriados')
                ->once()
                ->with(Mockery::on(fn (Carbon $d) => $d->toDateString() === $dataEsperada))
                ->andReturn($nomeFeriado);
        });
    }

    public function test_criar_reserva_em_dia_normal_grava_como_pendente_sincroniza_horarios_e_envia_email(): void
    {
        Mail::fake();
        Log::spy();
        $this->mockFeriados('2027-02-10', null);

        $edificio = $this->criarEdificio();
        $sala = $this->criarSala($edificio);
        $h1 = $this->criarHorario('09:00:00', '10:00:00');
        $h2 = $this->criarHorario('10:00:00', '11:00:00');
        $aluno = $this->criarUtilizador(TipoUtilizador::Estudante, 'aluno@ufp.edu.pt');

        $service = app(ReservaService::class);
        $resultado = $service->criar($aluno, [
            'data' => '2027-02-10',
            'quantidade_pessoas' => 12,
            'tipo_de_uso' => 'Estudo',
            'sala_id' => $sala->id,
            'horarios' => [$h1->id, $h2->id],
            'estado' => EstadoReserva::Confirmada->value, // deve ser ignorado na criação
        ]);

        $reserva = $resultado['reserva'];

        $this->assertTrue($resultado['email_enviado']);
        $this->assertSame(EstadoReserva::Pendente, $reserva->estado);
        $this->assertSame($aluno->id, $reserva->utilizador_id);
        $this->assertSame($sala->id, $reserva->sala_id);
        $this->assertTrue($reserva->relationLoaded('utilizador'));
        $this->assertTrue($reserva->relationLoaded('sala'));
        $this->assertTrue($reserva->relationLoaded('horarios'));
        $this->assertEqualsCanonicalizing([$h1->id, $h2->id], $reserva->horarios->pluck('id')->all());

        $this->assertDatabaseHas('reservas', [
            'id' => $reserva->id,
            'estado' => EstadoReserva::Pendente->value,
        ]);

        Mail::assertSent(ReservaCriada::class, fn (ReservaCriada $mail) => $mail->hasTo($aluno->email));

        Log::shouldHaveReceived('info')
            ->once()
            ->withArgs(fn (string $msg, array $ctx) =>
                $msg === 'Reserva criada.' && ($ctx['reserva_id'] ?? null) === $reserva->id
            );
    }

    public function test_criar_reserva_em_feriado_lanca_validacao_e_nao_grava_nem_envia_email(): void
    {
        Mail::fake();
        Log::spy();
        $this->mockFeriados('2027-01-01', 'Ano Novo');

        $sala = $this->criarSala($this->criarEdificio());
        $horario = $this->criarHorario();
        $aluno = $this->criarUtilizador(TipoUtilizador::Estudante, 'aluno@ufp.edu.pt');

        $service = app(ReservaService::class);

        try {
            $service->criar($aluno, [
                'data' => '2027-01-01',
                'quantidade_pessoas' => 5,
                'tipo_de_uso' => 'Estudo',
                'sala_id' => $sala->id,
                'horarios' => [$horario->id],
            ]);
            $this->fail('Era esperado lançar ValidationException por feriado.');
        } catch (ValidationException $e) {
            $erroData = $e->errors()['data'][0] ?? '';
            $this->assertStringContainsString('Ano Novo', $erroData);
            $this->assertStringContainsString('01/01/2027', $erroData);
        }

        $this->assertDatabaseCount('reservas', 0);
        $this->assertDatabaseCount('reserva_horario', 0);
        Mail::assertNothingSent();

        Log::shouldHaveReceived('info')
            ->once()
            ->withArgs(fn (string $msg, array $ctx) =>
                $msg === 'Reserva bloqueada por feriado.' && ($ctx['feriado'] ?? null) === 'Ano Novo'
            );
    }

    public function test_criar_reserva_mantem_registo_na_bd_se_envio_de_email_falhar(): void
    {
        Log::spy();
        $this->mockFeriados('2027-02-10', null);

        $sala = $this->criarSala($this->criarEdificio());
        $horario = $this->criarHorario();
        $aluno = $this->criarUtilizador(TipoUtilizador::Estudante, 'aluno@ufp.edu.pt');

        $pendingMail = Mockery::mock();
        $pendingMail->shouldReceive('send')
            ->once()
            ->andThrow(new \RuntimeException('SMTP indisponível'));

        Mail::shouldReceive('to')
            ->once()
            ->with($aluno->email)
            ->andReturn($pendingMail);

        $service = app(ReservaService::class);
        $resultado = $service->criar($aluno, [
            'data' => '2027-02-10',
            'quantidade_pessoas' => 4,
            'tipo_de_uso' => 'Reunião',
            'sala_id' => $sala->id,
            'horarios' => [$horario->id],
        ]);

        $this->assertFalse($resultado['email_enviado']);
        $this->assertDatabaseHas('reservas', ['id' => $resultado['reserva']->id]);
        $this->assertDatabaseHas('reserva_horario', [
            'reserva_id' => $resultado['reserva']->id,
            'horario_id' => $horario->id,
        ]);

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(fn (string $msg, array $ctx) =>
                str_contains($msg, 'falhou o envio do email de confirmação')
                && str_contains($ctx['erro'] ?? '', 'SMTP indisponível')
            );
    }

    public function test_atualizar_como_nao_admin_atualiza_horarios_mas_ignora_estado(): void
    {
        Log::spy();
        $this->mockFeriados('2027-02-15', null);

        $edificio = $this->criarEdificio();
        $sala1 = $this->criarSala($edificio, '101');
        $sala2 = $this->criarSala($edificio, '102');
        $h1 = $this->criarHorario('09:00:00', '10:00:00');
        $h2 = $this->criarHorario('10:00:00', '11:00:00');
        $aluno = $this->criarUtilizador(TipoUtilizador::Estudante, 'aluno@ufp.edu.pt');

        $reserva = Reserva::create([
            'data' => '2027-02-10',
            'quantidade_pessoas' => 5,
            'tipo_de_uso' => 'Estudo',
            'sala_id' => $sala1->id,
            'utilizador_id' => $aluno->id,
            'estado' => EstadoReserva::Pendente,
        ]);
        $reserva->horarios()->sync([$h1->id]);

        $service = app(ReservaService::class);
        $atualizada = $service->atualizar($reserva, [
            'data' => '2027-02-15',
            'quantidade_pessoas' => 15,
            'tipo_de_uso' => 'Trabalho',
            'sala_id' => $sala2->id,
            'horarios' => [$h2->id],
            'estado' => EstadoReserva::Confirmada->value, // não-admin não pode alterar
        ], $aluno);

        $this->assertSame(EstadoReserva::Pendente, $atualizada->estado);
        $this->assertSame($sala2->id, $atualizada->sala_id);
        $this->assertSame('2027-02-15', $atualizada->data->toDateString());
        $this->assertSame(15, $atualizada->quantidade_pessoas);
        $this->assertSame('Trabalho', $atualizada->tipo_de_uso);
        $this->assertSame([$h2->id], $atualizada->horarios->pluck('id')->all());
        $this->assertTrue($atualizada->relationLoaded('utilizador'));
        $this->assertTrue($atualizada->relationLoaded('sala'));
        $this->assertTrue($atualizada->relationLoaded('horarios'));

        $this->assertDatabaseMissing('reserva_horario', [
            'reserva_id' => $reserva->id,
            'horario_id' => $h1->id,
        ]);
        $this->assertDatabaseHas('reserva_horario', [
            'reserva_id' => $reserva->id,
            'horario_id' => $h2->id,
        ]);

        Log::shouldHaveReceived('info')
            ->once()
            ->withArgs(fn (string $msg, array $ctx) =>
                $msg === 'Reserva atualizada.' && !array_key_exists('estado', $ctx)
            );
    }

    public function test_atualizar_como_admin_pode_alterar_estado_e_regista_no_log(): void
    {
        Log::spy();
        $this->mockFeriados('2027-02-10', null);

        $sala = $this->criarSala($this->criarEdificio());
        $horario = $this->criarHorario();
        $aluno = $this->criarUtilizador(TipoUtilizador::Estudante, 'aluno@ufp.edu.pt');
        $admin = $this->criarUtilizador(TipoUtilizador::Admin, 'admin@ufp.edu.pt'); // ajusta se for Administrador

        $reserva = Reserva::create([
            'data' => '2027-02-10',
            'quantidade_pessoas' => 5,
            'tipo_de_uso' => 'Estudo',
            'sala_id' => $sala->id,
            'utilizador_id' => $aluno->id,
            'estado' => EstadoReserva::Pendente,
        ]);
        $reserva->horarios()->sync([$horario->id]);

        $service = app(ReservaService::class);
        $atualizada = $service->atualizar($reserva, [
            'data' => '2027-02-10',
            'quantidade_pessoas' => 5,
            'tipo_de_uso' => 'Estudo',
            'sala_id' => $sala->id,
            'horarios' => [$horario->id],
            'estado' => EstadoReserva::Confirmada->value,
        ], $admin);

        $this->assertSame(EstadoReserva::Confirmada, $atualizada->estado);
        $this->assertDatabaseHas('reservas', [
            'id' => $reserva->id,
            'estado' => EstadoReserva::Confirmada->value,
        ]);

        Log::shouldHaveReceived('info')
            ->withArgs(fn (string $msg, array $ctx) =>
                $msg === 'Reserva atualizada.'
                && ($ctx['estado'] ?? null) === EstadoReserva::Confirmada->value
            )
            ->once();

    }

    public function test_atualizar_para_feriado_preserva_dados_e_horarios_anteriores(): void
    {
        $this->mockFeriados('2027-01-01', 'Ano Novo');

        $sala = $this->criarSala($this->criarEdificio());
        $h1 = $this->criarHorario('09:00:00', '10:00:00');
        $h2 = $this->criarHorario('10:00:00', '11:00:00');
        $aluno = $this->criarUtilizador(TipoUtilizador::Estudante, 'aluno@ufp.edu.pt');

        $reserva = Reserva::create([
            'data' => '2027-02-10',
            'quantidade_pessoas' => 8,
            'tipo_de_uso' => 'Estudo',
            'sala_id' => $sala->id,
            'utilizador_id' => $aluno->id,
            'estado' => EstadoReserva::Pendente,
        ]);
        $reserva->horarios()->sync([$h1->id]);

        $service = app(ReservaService::class);

        try {
            $service->atualizar($reserva, [
                'data' => '2027-01-01',
                'quantidade_pessoas' => 25,
                'tipo_de_uso' => 'Outro',
                'sala_id' => $sala->id,
                'horarios' => [$h2->id],
            ], $aluno);
            $this->fail('Era esperado lançar ValidationException por feriado.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('data', $e->errors());
        }

        $reserva->refresh();
        $this->assertSame('2027-02-10', $reserva->data->toDateString());
        $this->assertSame(8, $reserva->quantidade_pessoas);
        $this->assertSame([$h1->id], $reserva->horarios->pluck('id')->all());
    }

    public function test_alterar_estado_para_confirmada_envia_email_ao_dono_e_nao_ao_admin(): void
    {
        Mail::fake();
        Log::spy();

        $sala = $this->criarSala($this->criarEdificio());
        $horario = $this->criarHorario();
        $dono = $this->criarUtilizador(TipoUtilizador::Estudante, 'dono@ufp.edu.pt');
        $admin = $this->criarUtilizador(TipoUtilizador::Admin, 'admin@ufp.edu.pt'); // ajusta se for Administrador

        $reserva = Reserva::create([
            'data' => '2027-02-10',
            'quantidade_pessoas' => 6,
            'tipo_de_uso' => 'Estudo',
            'sala_id' => $sala->id,
            'utilizador_id' => $dono->id,
            'estado' => EstadoReserva::Pendente,
        ]);
        $reserva->horarios()->sync([$horario->id]);

        $service = app(ReservaService::class);
        $resultado = $service->alterarEstado($reserva, EstadoReserva::Confirmada, $admin);

        $this->assertTrue($resultado['email_enviado']);
        $this->assertSame(EstadoReserva::Confirmada, $resultado['reserva']->estado);

        Mail::assertSent(ReservaAprovada::class, fn (ReservaAprovada $mail) => $mail->hasTo($dono->email));
        Mail::assertNotSent(ReservaAprovada::class, fn (ReservaAprovada $mail) => $mail->hasTo($admin->email));

        Log::shouldHaveReceived('info')
            ->once()
            ->withArgs(fn (string $msg, array $ctx) =>
                $msg === 'Estado da reserva alterado.'
                && ($ctx['estado_anterior'] ?? null) === EstadoReserva::Pendente->value
                && ($ctx['estado_novo'] ?? null) === EstadoReserva::Confirmada->value
                && ($ctx['admin_id'] ?? null) === $admin->id
            );
    }

    public function test_alterar_estado_para_nao_confirmada_nao_envia_email(): void
    {
        Mail::fake();
        Log::spy();

        $sala = $this->criarSala($this->criarEdificio());
        $dono = $this->criarUtilizador(TipoUtilizador::Estudante, 'dono@ufp.edu.pt');
        $admin = $this->criarUtilizador(TipoUtilizador::Admin, 'admin@ufp.edu.pt'); // ajusta se for Administrador

        $reserva = Reserva::create([
            'data' => '2027-02-10',
            'quantidade_pessoas' => 6,
            'tipo_de_uso' => 'Estudo',
            'sala_id' => $sala->id,
            'utilizador_id' => $dono->id,
            'estado' => EstadoReserva::Confirmada,
        ]);

        $service = app(ReservaService::class);
        // Podes trocar EstadoReserva::Pendente por Rejeitada/Cancelada se quiseres
        $resultado = $service->alterarEstado($reserva, EstadoReserva::Pendente, $admin);

        $this->assertTrue($resultado['email_enviado']);
        $this->assertSame(EstadoReserva::Pendente, $resultado['reserva']->estado);
        Mail::assertNothingSent();
    }

    public function test_alterar_estado_para_confirmada_mantem_alteracao_se_email_falhar(): void
    {
        Log::spy();

        $sala = $this->criarSala($this->criarEdificio());
        $dono = $this->criarUtilizador(TipoUtilizador::Estudante, 'dono@ufp.edu.pt');
        $admin = $this->criarUtilizador(TipoUtilizador::Admin, 'admin@ufp.edu.pt'); // ajusta se for Administrador

        $reserva = Reserva::create([
            'data' => '2027-02-10',
            'quantidade_pessoas' => 6,
            'tipo_de_uso' => 'Estudo',
            'sala_id' => $sala->id,
            'utilizador_id' => $dono->id,
            'estado' => EstadoReserva::Pendente,
        ]);

        $pendingMail = Mockery::mock();
        $pendingMail->shouldReceive('send')
            ->once()
            ->andThrow(new \RuntimeException('Falha SMTP'));

        Mail::shouldReceive('to')
            ->once()
            ->with($dono->email)
            ->andReturn($pendingMail);

        $service = app(ReservaService::class);
        $resultado = $service->alterarEstado($reserva, EstadoReserva::Confirmada, $admin);

        $this->assertFalse($resultado['email_enviado']);
        $this->assertDatabaseHas('reservas', [
            'id' => $reserva->id,
            'estado' => EstadoReserva::Confirmada->value,
        ]);

        Log::shouldHaveReceived('error')
            ->once()
            ->withArgs(fn (string $msg, array $ctx) =>
                str_contains($msg, 'falhou o envio do email de aprovação')
                && str_contains($ctx['erro'] ?? '', 'Falha SMTP')
            );
    }
}
