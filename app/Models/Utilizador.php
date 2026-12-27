<?php

namespace App\Models;

use Laravel\Sanctum\HasApiTokens;
use App\Enums\TipoUtilizador;
use App\Models\Concerns\Atualizacoes;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Notifications\Notifiable;

class Utilizador extends Authenticatable implements MustVerifyEmail
{
    use HasApiTokens, SoftDeletes, Atualizacoes, Notifiable, HasFactory;

    protected $table = 'utilizadores';
    protected $fillable = ['nome', 'email', 'google_id' ,  'verificado_em', 'password_hash', 'tipo_user', 'edificio_id'];
    protected $hidden = ['password_hash'];

    protected function casts(): array
    {
        return [
            'verificado_em' => 'datetime', // -> coloca a data e hora
            'password_hash' => 'hashed', // -> faz hash automaticamente
            'tipo_user' => TipoUtilizador::class,
        ];
    }

    public function getAuthPassword()
    {
        return $this->password_hash;
    }

    public function getAuthPasswordName()
    {
        return 'password_hash';
    }

    public function getRememberTokenName()
    {
        return '';
    }

    public function isAdmin(): bool
    {
        return $this->tipo_user === TipoUtilizador::Admin;
    }

    public function hasVerifiedEmail()
    {
        return !is_null($this->verificado_em);
    }

    public function markEmailAsVerified()
    {
        return $this->forceFill(['verificado_em' => now()])->save();
    }

    public function edificio(): BelongsTo
    {
        return $this->belongsTo(Edificio::class);
    }

    public function reservas(): HasMany
    {
        return $this->hasMany(Reserva::class);
    }

    public function salasAdministradas(): BelongsToMany
    {
        return $this->belongsToMany(Sala::class, 'administra', 'utilizador_id', 'sala_id');
    }
}
