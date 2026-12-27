<?php

namespace Tests\Feature\Api;

use App\Enums\Disponibilidade;
use App\Enums\EstadoReserva;
use App\Enums\TipoUtilizador;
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

    public function test_crud_completo_de_reservas_via_api(): void
    {
        Mail::fake();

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
}
