<?php

namespace App\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class FeriadosService{
    public function getNomeFeriados(CarbonInterface $date):? String{
        $feriados = $this->feriadoAno($date->year);
        return $feriados[$date->toDateString()] ?? null;
    }

    public function feriadoAno(int $year): array{
    $pais = config('services.feriados.pais', 'PT');
    $cacheKey = "feriados_{$pais}_{$year}";

    if(Cache::has($cacheKey)){
        return Cache::get($cacheKey, []);
    }
    $baseUrl = rtrim(config('services.feriados.base_url'), '/');
    $url = "{$baseUrl}/{$pais}/{$year}/";

    try{
        $response = Http::connectTimeout((int) config('services.feriados.connect_timeout', 2))
            ->timeout((int) config('services.feriados.timeout', 3))
            ->acceptJson()
            ->get($url);

        if(!$response->successful()){
            Log::warning('API dos feriados devolveu erro HTTP', [
                'url' => $url,
                'status' => $response->status(),
            ]);
            return [];
        }

        $dados = $response->json();
        if(!is_array($dados)){
            return [];
        }
        $mapa = collect($dados)
            ->filter(fn ($item) => isset($item['date']) && ($item['global'] ?? true))
            ->mapWithKeys(fn ($item) => [
                $item['date'] => $item['localName'] ?? $item['name'] ?? 'Feriado',
            ])
            ->all();
        /*Só guarda na cache quando a chamada a API é bem sucedida*/
        Cache::put($cacheKey,$mapa,now()->addDays(7));

        return $mapa;
    } catch (\Throwable $e){
        Log::warning('Falha ao consultar a API dos feriados', [
            'url' => $url,
            'erro' => $e->getMessage(),
        ]);
        return [];
    }
    }
}
