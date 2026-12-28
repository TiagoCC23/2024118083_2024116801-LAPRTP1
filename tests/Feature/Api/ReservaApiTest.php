<?php

namespace Tests\Feature\Api;

use App\Enums\Disponibilidade;
use App\Enums\EstadoReserva;
use App\Enums\TipoUtilizador;
use App\Mail\ReservaAprovada;
use App\Models\Edificio;
use App\Models\Horario;
use App\Models\Reserva;
use App\Models\Sala;
use App\Models\Utilizador;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use Carbon\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Mockery;

class ReservaApiTest extends TestCase
{
    use RefreshDatabase;

    private function criarUtilizador(string $email, TipoUtilizador $tipo = TipoUtilizador::Estudante): Utilizador
    {
        return Utilizador::create([
            'nome' => 'User ' . $email,
            'email' => $email,
            'password_hash' => Hash::make('password123'),
            'tipo_user' => $tipo,
            'verificado_em' => now(),
        ]);
    }

    private function criarSala(): Sala
    {
        $edificio = Edificio::firstOrCreate(['sigla' => 'UFP'], ['nome' => 'Universidade Fernando Pessoa']);

        return Sala::create([
            'nome_numero' => 'Sala 302',
            'capacidade_maxima' => 30,
            'tipo_sala' => 'SalaDeAula',
            'piso' => 3,
            'disponibilidade' => Disponibilidade::Disponivel->value,
            'edificio_id' => $edificio->id,
        ]);
    }

    private function diaUtilFrente(int $dias = 2): string
    {
        $data = now()->addDays($dias);
        if ($data->isSunday()) {
            $data->addDay();
        }
        return $data->toDateString();
    }

    public function test_rotas_protegidas_rejeitam_sem_token(): void
    {
        $this->getJson('/api/reservas')->assertStatus(401);
        $this->postJson('/api/reservas', [])->assertStatus(401);
        $this->postJson('/api/logout')->assertStatus(401);
    }

    public function test_login_devolve_token_e_rejeita_credenciais_invalidas(): void
    {
        $this->criarUtilizador('api@ufp.test');

        $this->postJson('/api/login', [
            'email' => 'api@ufp.test',
            'password' => 'errada',
        ])->assertStatus(401);

        $this->postJson('/api/login', [
            'email' => 'api@ufp.test',
            'password' => 'password123',
        ])
            ->assertStatus(200)
            ->assertJsonStructure(['token', 'token_type', 'user' => ['id', 'nome', 'email', 'tipo_user']]);
    }

    public function test_logout_revoga_o_token_atual(): void
    {
        $user = $this->criarUtilizador('logout@ufp.test');
        $token = $user->createToken('api')->plainTextToken;

        $this->assertDatabaseCount('personal_access_tokens', 1);

        $this->withToken($token)
            ->postJson('/api/logout')
            ->assertNoContent();

        $this->assertDatabaseCount('personal_access_tokens', 0);

        // Limpa o cache do guard na instância de teste para validar nova requisição com o token revogado
        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/reservas')
            ->assertStatus(401);
    }

    public function test_crud_completo_de_reservas_via_api(): void
    {
        Mail::fake();
        Http::fake(['*' => Http::response([], 200)]);

        $user = $this->criarUtilizador('dono@ufp.test');
        $outro = $this->criarUtilizador('outro@ufp.test');
        $sala = $this->criarSala();
        $h1 = Horario::create(['hora_inicio' => '09:00:00', 'hora_fim' => '10:00:00']);
        $h2 = Horario::create(['hora_inicio' => '10:00:00', 'hora_fim' => '11:00:00']);
        $data = $this->diaUtilFrente(2);

        Sanctum::actingAs($user);

        // CREATE -> 201
        $createRes = $this->postJson('/api/reservas', [
            'data' => $data,
            'quantidade_pessoas' => 4,
            'tipo_de_uso' => 'Estudo',
            'sala_id' => $sala->id,
            'horarios' => [$h1->id, $h2->id],
        ])
            ->assertStatus(201)
            ->assertJsonPath('data.estado', EstadoReserva::Pendente->value)
            ->assertJsonCount(2, 'data.horarios');

        $reservaId = $createRes->json('data.id');

        // READ (lista) -> 200
        $this->getJson('/api/reservas')
            ->assertStatus(200)
            ->assertJsonFragment(['id' => $reservaId]);

        // READ (detalhe) -> 200
        $this->getJson("/api/reservas/{$reservaId}")
            ->assertStatus(200)
            ->assertJsonPath('data.id', $reservaId);

        // UPDATE -> 200
        $this->putJson("/api/reservas/{$reservaId}", [
            'data' => $data,
            'quantidade_pessoas' => 6,
            'tipo_de_uso' => 'Leitura',
            'sala_id' => $sala->id,
            'horarios' => [$h1->id],
        ])
            ->assertStatus(200)
            ->assertJsonPath('data.quantidade_pessoas', 6)
            ->assertJsonPath('data.tipo_de_uso', 'Leitura');

        // AUTORIZAÇÃO (outro estudante) -> 403
        Sanctum::actingAs($outro);
        $this->getJson("/api/reservas/{$reservaId}")->assertStatus(403);
        $this->deleteJson("/api/reservas/{$reservaId}")->assertStatus(403);

        // DELETE (dono) -> 204
        Sanctum::actingAs($user);
        $this->deleteJson("/api/reservas/{$reservaId}")->assertStatus(204);
        $this->assertDatabaseMissing('reservas', ['id' => $reservaId]);
    }

    public function test_alterar_estado_via_api_permite_admin_da_sala_e_nega_estudante(): void
    {
        Mail::fake();

        $estudante = $this->criarUtilizador('estudante.estado@ufp.test');
        $outroEstudante = $this->criarUtilizador('outro.estado@ufp.test');
        $admin = $this->criarUtilizador('admin.sala@ufp.test', TipoUtilizador::Admin);
        $sala = $this->criarSala();

        $admin->salasAdministradas()->attach($sala->id);

        $reserva = Reserva::create([
            'data' => $this->diaUtilFrente(2),
            'quantidade_pessoas' => 3,
            'estado' => EstadoReserva::Pendente,
            'tipo_de_uso' => 'Estudo',
            'sala_id' => $sala->id,
            'utilizador_id' => $estudante->id,
        ]);

        // Estudante (dono) não pode confirmar a reserva -> 403
        Sanctum::actingAs($estudante);
        $this->patchJson("/api/reservas/{$reserva->id}/estado", [
            'estado' => EstadoReserva::Confirmada->value,
        ])->assertStatus(403);

        // Outro estudante não pode cancelar a reserva -> 403
        Sanctum::actingAs($outroEstudante);
        $this->patchJson("/api/reservas/{$reserva->id}/estado", [
            'estado' => EstadoReserva::Cancelada->value,
        ])->assertStatus(403);

        Mail::assertNotSent(ReservaAprovada::class);

        // Admin da sala pode confirmar -> 200 e envia email
        Sanctum::actingAs($admin);
        $this->patchJson("/api/reservas/{$reserva->id}/estado", [
            'estado' => EstadoReserva::Confirmada->value,
        ])
            ->assertStatus(200)
            ->assertJsonPath('data.estado', EstadoReserva::Confirmada->value);

        $this->assertDatabaseHas('reservas', [
            'id' => $reserva->id,
            'estado' => EstadoReserva::Confirmada->value,
        ]);

        Mail::assertSent(ReservaAprovada::class, fn ($mail) => $mail->hasTo($estudante->email));
    }

    public function test_store_e_update_via_api_rejeitam_feriado_com_422(): void
    {
        Mail::fake();

        $user = $this->criarUtilizador('feriado.api@ufp.test');
        $sala = $this->criarSala();
        $h1 = Horario::create(['hora_inicio' => '09:00:00', 'hora_fim' => '10:00:00']);

        $dataFeriado = $this->diaUtilFrente(3);
        $dataNormal = $this->diaUtilFrente(5);
        if ($dataNormal === $dataFeriado) {
            $dataNormal = Carbon::parse($dataNormal)->addDay();
            if ($dataNormal->isSunday()) {
                $dataNormal->addDay();
            }
            $dataNormal = $dataNormal->toDateString();
        }

        Http::fake([
            '*' => Http::response([
                ['date' => $dataFeriado, 'localName' => 'Feriado Municipal'],
            ], 200),
        ]);

        Sanctum::actingAs($user);

        // Store em feriado -> 422
        $this->postJson('/api/reservas', [
            'data' => $dataFeriado,
            'quantidade_pessoas' => 2,
            'tipo_de_uso' => 'Estudo',
            'sala_id' => $sala->id,
            'horarios' => [$h1->id],
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['data']);

        $this->assertDatabaseCount('reservas', 0);

        // Store em dia normal -> 201
        $res = $this->postJson('/api/reservas', [
            'data' => $dataNormal,
            'quantidade_pessoas' => 2,
            'tipo_de_uso' => 'Estudo',
            'sala_id' => $sala->id,
            'horarios' => [$h1->id],
        ])->assertStatus(201);

        $reservaId = $res->json('data.id');

        // Update para feriado -> 422 e mantém data original
        $this->putJson("/api/reservas/{$reservaId}", [
            'data' => $dataFeriado,
            'quantidade_pessoas' => 3,
            'tipo_de_uso' => 'Estudo',
            'sala_id' => $sala->id,
            'horarios' => [$h1->id],
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['data']);

        $this->assertDatabaseHas('reservas', [
            'id' => $reservaId,
            'quantidade_pessoas' => 2,
        ]);
    }

    public function test_falha_no_envio_de_email_nao_devolve_500_na_api_e_regista_log(): void
    {
        Http::fake(['*' => Http::response([], 200)]);

        $estudante = $this->criarUtilizador('smtp.estudante@ufp.test');
        $admin = $this->criarUtilizador('smtp.admin@ufp.test', TipoUtilizador::Admin);
        $sala = $this->criarSala();
        $admin->salasAdministradas()->attach($sala->id);
        $h1 = Horario::create(['hora_inicio' => '09:00:00', 'hora_fim' => '10:00:00']);
        $data = $this->diaUtilFrente(2);

        Log::spy();

        $pendingMail = Mockery::mock();
        $pendingMail->shouldReceive('send')
            ->twice()
            ->andThrow(new \RuntimeException('SMTP indisponível'));

        Mail::shouldReceive('to')
            ->twice()
            ->with($estudante->email)
            ->andReturn($pendingMail);

        // 1. Store quando SMTP falha -> 201 e meta.email_enviado = false
        Sanctum::actingAs($estudante);
        $createRes = $this->postJson('/api/reservas', [
            'data' => $data,
            'quantidade_pessoas' => 2,
            'tipo_de_uso' => 'Estudo',
            'sala_id' => $sala->id,
            'horarios' => [$h1->id],
        ])
            ->assertStatus(201)
            ->assertJsonPath('meta.email_enviado', false);

        $reservaId = $createRes->json('data.id');
        $this->assertDatabaseHas('reservas', ['id' => $reservaId]);

        // 2. AlterarEstado para confirmada quando SMTP falha -> 200 e meta.email_enviado = false
        Sanctum::actingAs($admin);
        $this->patchJson("/api/reservas/{$reservaId}/estado", [
            'estado' => EstadoReserva::Confirmada->value,
        ])
            ->assertStatus(200)
            ->assertJsonPath('data.estado', EstadoReserva::Confirmada->value)
            ->assertJsonPath('meta.email_enviado', false);

        $this->assertDatabaseHas('reservas', [
            'id' => $reservaId,
            'estado' => EstadoReserva::Confirmada->value,
        ]);

        Log::shouldHaveReceived('info')->atLeast()->times(2);
        Log::shouldHaveReceived('error')->twice();
    }
}
