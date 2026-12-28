<?php

namespace Tests\Feature;

use App\Enums\Disponibilidade;
use App\Enums\EstadoReserva;
use App\Enums\TipoUtilizador;
use App\Models\Avaliacao;
use App\Models\Edificio;
use App\Models\Reserva;
use App\Models\Sala;
use App\Models\Utilizador;
use Illuminate\Contracts\Encryption\Encrypter;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SecurityTest extends TestCase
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

    private function criarSala(string $nome = 'Sala 101'): Sala
    {
        $edificio = Edificio::firstOrCreate(
            ['sigla' => 'UFP'],
            ['nome' => 'Universidade Fernando Pessoa']
        );

        return Sala::create([
            'nome_numero' => $nome,
            'capacidade_maxima' => 30,
            'tipo_sala' => 'SalaDeAula',
            'piso' => 1,
            'disponibilidade' => Disponibilidade::Disponivel->value,
            'edificio_id' => $edificio->id,
        ]);
    }

    private function ativarCsrfNosTestes(): void
    {
        $this->app->bind(PreventRequestForgery::class, function ($app) {
            return new class($app, $app->make(Encrypter::class)) extends PreventRequestForgery {
                protected function runningUnitTests(): bool
                {
                    return false;
                }
            };
        });
    }

    public function test_csrf_bloqueia_post_sem_token_com_419_e_aceita_com_token_valido(): void
    {
        $user = $this->criarUtilizador('csrf@ufp.test');
        $this->ativarCsrfNosTestes();

        // POST sem token CSRF -> 419 Page Expired
        $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password123',
        ])->assertStatus(419);

        $this->assertGuest();

        // POST com token CSRF válido na sessão -> passa pelo middleware e autentica
        $this->withSession(['_token' => 'token-csrf-valido'])
            ->post(route('login'), [
                '_token' => 'token-csrf-valido',
                'email' => $user->email,
                'password' => 'password123',
            ])
            ->assertRedirect(route('reservas.index'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_xss_comentario_da_avaliacao_e_escapado_no_html(): void
    {
        $user = $this->criarUtilizador('xss@ufp.test');
        $sala = $this->criarSala('Sala XSS');

        $reserva = Reserva::create([
            'data' => now()->subDay()->toDateString(),
            'quantidade_pessoas' => 2,
            'estado' => EstadoReserva::Confirmada,
            'tipo_de_uso' => 'Estudo',
            'sala_id' => $sala->id,
            'utilizador_id' => $user->id,
        ]);

        $payloadXss = "<script>alert('xss')</script>";

        $this->actingAs($user);

        $this->post(route('avaliacoes.store'), [
            'nota' => 5,
            'comentario' => $payloadXss,
            'reserva_id' => $reserva->id,
        ])->assertRedirect(route('avaliacoes.index'));

        $avaliacao = Avaliacao::where('reserva_id', $reserva->id)->firstOrFail();

        // Verifica na listagem (/avaliacoes) que o HTML está escapado e nunca cru
        $indexResponse = $this->get(route('avaliacoes.index'));
        $indexResponse->assertStatus(200);
        $indexResponse->assertSee('&lt;script&gt;', false);
        $indexResponse->assertDontSee($payloadXss, false);
        $indexResponse->assertDontSee('<script>alert', false);

        // Verifica também na página de detalhe (/avaliacoes/{id})
        $showResponse = $this->get(route('avaliacoes.show', $avaliacao));
        $showResponse->assertStatus(200);
        $showResponse->assertSee('&lt;script&gt;', false);
        $showResponse->assertDontSee($payloadXss, false);
        $showResponse->assertDontSee('<script>alert', false);
    }

    public function test_sql_injection_na_pesquisa_de_reservas_nao_expoe_dados_nem_gera_erro(): void
    {
        $estudante1 = $this->criarUtilizador('sqli1@ufp.test');
        $estudante2 = $this->criarUtilizador('sqli2@ufp.test');
        $admin = $this->criarUtilizador('admin.sqli@ufp.test', TipoUtilizador::Admin);

        $sala1 = $this->criarSala('Sala Alfa');
        $sala2 = $this->criarSala('Sala Beta');

        $data = now()->addDays(2);
        if ($data->isSunday()) {
            $data->addDay();
        }

        Reserva::create([
            'data' => $data->toDateString(),
            'quantidade_pessoas' => 2,
            'estado' => EstadoReserva::Pendente,
            'tipo_de_uso' => 'Estudo',
            'sala_id' => $sala1->id,
            'utilizador_id' => $estudante1->id,
        ]);

        Reserva::create([
            'data' => $data->toDateString(),
            'quantidade_pessoas' => 4,
            'estado' => EstadoReserva::Confirmada,
            'tipo_de_uso' => 'Defesa',
            'sala_id' => $sala2->id,
            'utilizador_id' => $estudante2->id,
        ]);

        $payloadSqlInjection = "' OR '1'='1";

        // Estudante 1: não devolve erro SQL nem reservas próprias/de terceiros
        $responseEstudante = $this->actingAs($estudante1)
            ->get(route('reservas.index', ['q' => $payloadSqlInjection]));

        $responseEstudante->assertStatus(200);
        $responseEstudante->assertViewHas('reservas', fn ($reservas) => $reservas->isEmpty());
        $responseEstudante->assertDontSee('Sala Alfa');
        $responseEstudante->assertDontSee('Sala Beta');

        // Admin: mesmo sem filtro por utilizador, o LIKE parametrizado não é contornado
        $responseAdmin = $this->actingAs($admin)
            ->get(route('reservas.index', ['q' => $payloadSqlInjection]));

        $responseAdmin->assertStatus(200);
        $responseAdmin->assertViewHas('reservas', fn ($reservas) => $reservas->isEmpty());
        $responseAdmin->assertDontSee('Sala Alfa');
        $responseAdmin->assertDontSee('Sala Beta');
    }
}
