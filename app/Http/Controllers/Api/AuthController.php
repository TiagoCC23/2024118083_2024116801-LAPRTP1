<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Utilizador;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;

class AuthController extends Controller
{
    public function login(Request $request): JsonResponse
    {
        $dados = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $utilizador = Utilizador::where('email', $dados['email'])->first();

        if (!$utilizador || !Hash::check($dados['password'], $utilizador->password_hash)) {
            Log::warning('Tentativa de login via API falhada.', [
                'email' => $dados['email'],
                'ip'    => $request->ip(),
            ]);

            return response()->json([
                'message' => 'Credenciais inválidas.',
            ], 401);
        }

        $token = $utilizador->createToken('api')->plainTextToken;

        Log::info('Login via API efetuado.', [
            'utilizador_id' => $utilizador->id,
            'ip'            => $request->ip(),
        ]);

        return response()->json([
            'token' => $token,
            'token_type' => 'Bearer',
            'user' => [
                'id' => $utilizador->id,
                'nome' => $utilizador->nome,
                'email' => $utilizador->email,
                'tipo_user' => $utilizador->tipo_user?->value ?? $utilizador->tipo_user,
            ],
        ], 200);
    }

    public function logout(Request $request): Response
    {
        $utilizador = $request->user();
        $utilizador->currentAccessToken()?->delete();

        Log::info('Logout via API efetuado.', [
            'utilizador_id' => $utilizador->id,
            'ip'            => $request->ip(),
        ]);

        return response()->noContent();
    }
}
