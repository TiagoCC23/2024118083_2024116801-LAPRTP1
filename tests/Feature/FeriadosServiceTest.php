<?php

namespace Tests\Feature;

use App\Services\FeriadosService;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class FeriadosServiceTest extends TestCase
{
    private FeriadosService $service;

    protected function setUp(): void
    {
        parent::setUp();

        // Impede qualquer pedido real à internet
        Http::preventStrayRequests();

        // Limpa cache entre testes
        Cache::flush();

        // Configuração isolada do .env (barra final incluída para validar o rtrim)
        config([
            'services.feriados.base_url' => 'https://feriados.test/api/',
            'services.feriados.pais' => 'PT',
            'services.feriados.connect_timeout' => 2,
            'services.feriados.timeout' => 3,
        ]);

        $this->service = app(FeriadosService::class);
    }

    private function feriadosPt2026Fake(): array
    {
        return [
            [
                'date' => '2026-12-25',
                'localName' => 'Natal',
                'name' => 'Christmas Day',
            ],
            [
                'date' => '2026-01-01',
                'localName' => 'Ano Novo',
                'name' => "New Year's Day",
            ],
        ];
    }

    public function test_devolve_nome_do_feriado_e_null_para_dia_normal(): void
    {
        Http::fake([
            'feriados.test/*' => Http::response($this->feriadosPt2026Fake(), 200),
        ]);

        $this->assertSame('Natal', $this->service->getNomeFeriados(Carbon::create(2026, 12, 25)));
        $this->assertNull($this->service->getNomeFeriados(Carbon::create(2026, 12, 28)));

        Http::assertSentCount(1);
        Http::assertSent(fn (Request $request) =>
            $request->url() === 'https://feriados.test/api/PT/2026/'
            && $request->hasHeader('Accept', 'application/json')
        );
    }

    public function test_aplica_fallback_de_nome_e_ignora_itens_sem_date(): void
    {
        Http::fake([
            'feriados.test/*' => Http::response([
                ['date' => '2026-12-25', 'localName' => 'Natal', 'name' => 'Christmas Day'],
                ['date' => '2026-05-01', 'name' => 'Labour Day'],
                ['date' => '2026-06-10'],
                ['localName' => 'Item inválido sem data'],
            ], 200),
        ]);

        $mapa = $this->service->feriadoAno(2026);

        $this->assertSame([
            '2026-12-25' => 'Natal',
            '2026-05-01' => 'Labour Day',
            '2026-06-10' => 'Feriado',
        ], $mapa);
    }

    public function test_usa_cache_existente_sem_fazer_pedido_http(): void
    {
        Http::fake([
            'feriados.test/*' => Http::response([], 200),
        ]);

        Cache::put('feriados_PT_2026', ['2026-12-25' => 'Natal'], now()->addHour());

        $this->assertSame('Natal', $this->service->getNomeFeriados(Carbon::create(2026, 12, 25)));
        Http::assertNothingSent();
    }

    public function test_faz_cache_por_ano_e_por_pais(): void
    {
        Http::fake([
            'feriados.test/*' => Http::response($this->feriadosPt2026Fake(), 200),
        ]);

        $this->service->feriadoAno(2026);
        $this->service->feriadoAno(2026);
        $this->assertTrue(Cache::has('feriados_PT_2026'));

        $this->service->feriadoAno(2027);
        $this->assertTrue(Cache::has('feriados_PT_2027'));

        config(['services.feriados.pais' => 'ES']);
        $this->service->feriadoAno(2026);
        $this->assertTrue(Cache::has('feriados_ES_2026'));

        Http::assertSentCount(3);
    }

    public function test_erro_http_devolve_vazio_regista_warning_e_nao_guarda_cache(): void
    {
        Log::spy();

        Http::fake([
            'feriados.test/*' => Http::sequence()
                ->push(['error' => 'Internal Server Error'], 500)
                ->push('Service Unavailable', 503),
        ]);

        $this->assertSame([], $this->service->feriadoAno(2026));
        $this->assertFalse(Cache::has('feriados_PT_2026'));

        Log::shouldHaveReceived('warning')
            ->once()
            ->withArgs(fn (string $mensagem, array $contexto) =>
                str_contains($mensagem, 'erro HTTP')
                && ($contexto['status'] ?? null) === 500
            );

        // Segunda chamada volta à API porque o 500 não ficou em cache
        $this->assertSame([], $this->service->feriadoAno(2026));
        Http::assertSentCount(2);
    }

    public function test_timeout_devolve_null_regista_warning_e_nao_guarda_cache(): void
    {
        Log::spy();

        Http::fake([
            'feriados.test/*' => fn () => throw new ConnectionException('Connection timed out'),
        ]);

        $this->assertNull($this->service->getNomeFeriados(Carbon::create(2026, 12, 25)));
        $this->assertFalse(Cache::has('feriados_PT_2026'));

        Log::shouldHaveReceived('warning')
            ->once()
            ->withArgs(fn (string $mensagem, array $contexto) =>
                str_contains($mensagem, 'Falha ao consultar')
                && str_contains($contexto['erro'] ?? '', 'timed out')
            );
    }

    public function test_resposta_200_nao_json_nao_rebenta_nem_guarda_cache(): void
    {
        Http::fake([
            'feriados.test/*' => Http::response('<html>erro proxy</html>', 200, ['Content-Type' => 'text/html']),
        ]);

        $this->assertSame([], $this->service->feriadoAno(2026));
        $this->assertFalse(Cache::has('feriados_PT_2026'));
    }

    public function test_recupera_apos_falha_temporaria(): void
    {
        Http::fake([
            'feriados.test/*' => Http::sequence()
                ->push('', 500)
                ->push($this->feriadosPt2026Fake(), 200),
        ]);

        $this->assertNull($this->service->getNomeFeriados(Carbon::create(2026, 12, 25)));
        $this->assertFalse(Cache::has('feriados_PT_2026'));

        $this->assertSame('Natal', $this->service->getNomeFeriados(Carbon::create(2026, 12, 25)));
        $this->assertTrue(Cache::has('feriados_PT_2026'));
        Http::assertSentCount(2);
    }
}
