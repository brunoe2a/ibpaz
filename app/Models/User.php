<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Support\Permissoes;
use Carbon\CarbonInterface;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Fortify\Contracts\PasskeyUser;
use Laravel\Fortify\PasskeyAuthenticatable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Spatie\Activitylog\Models\Concerns\HasActivity;
use Spatie\Activitylog\Support\LogOptions;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property int|null $congregacao_id
 * @property int|null $membro_id
 * @property bool $ativo
 * @property string|null $foto
 * @property CarbonInterface|null $email_verified_at
 * @property string $password
 * @property string|null $two_factor_secret
 * @property string|null $two_factor_recovery_codes
 * @property CarbonInterface|null $two_factor_confirmed_at
 * @property string|null $remember_token
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 * @property CarbonInterface|null $deleted_at
 */
#[Fillable(['name', 'email', 'password', 'congregacao_id', 'membro_id', 'ativo', 'foto'])]
#[Hidden(['password', 'two_factor_secret', 'two_factor_recovery_codes', 'remember_token'])]
class User extends Authenticatable implements PasskeyUser
{
    /** @use HasFactory<UserFactory> */
    // HasActivity = LogsActivity + CausesActivity: o usuario e ao mesmo tempo
    // assunto (alteraram o cadastro dele) e autor (ele mexeu em outra coisa).
    use HasActivity, HasFactory, HasRoles, Notifiable, PasskeyAuthenticatable, SoftDeletes, TwoFactorAuthenticatable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'ativo' => 'boolean',
            /* @chisel-2fa */
            'two_factor_confirmed_at' => 'datetime',
            /* @end-chisel-2fa */
        ];
    }

    /**
     * O que o Activity Log guarda de um usuario.
     *
     * `password` fica de fora de proposito: o hash nao pertence a uma trilha de
     * auditoria que a secretaria pode ler.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['name', 'email', 'congregacao_id', 'ativo'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges()
            ->useLogName('usuario');
    }

    /** @return BelongsTo<Congregacao, $this> */
    public function congregacao(): BelongsTo
    {
        return $this->belongsTo(Congregacao::class);
    }

    /**
     * Ficha da própria pessoa, que abre o portal do membro.
     *
     * @return BelongsTo<Membro, $this>
     */
    public function membro(): BelongsTo
    {
        return $this->belongsTo(Membro::class);
    }

    /** @return BelongsToMany<Recado, $this> */
    public function recadosLidos(): BelongsToMany
    {
        return $this->belongsToMany(Recado::class, 'recado_leituras')->withPivot('lido_em');
    }

    /** Papel principal (o sistema trabalha com um papel por usuario). */
    public function papel(): ?string
    {
        $papel = $this->roles->first();

        return $papel instanceof Role ? $papel->name : null;
    }

    /** Entra so para ver o portal, sem nenhum modulo de gestao? */
    public function ehSomenteMembro(): bool
    {
        return $this->membro_id !== null && $this->papel() === Permissoes::PAPEL_MEMBRO;
    }

    /** Este usuario e administrador? */
    public function ehAdministrador(): bool
    {
        return $this->hasRole(Permissoes::PAPEL_ADMINISTRADOR);
    }

    /**
     * Usuario ve todas as congregacoes ou so a sua?
     *
     * Administradores e pastores enxergam a igreja inteira; os demais ficam
     * restritos a congregacao a que estao vinculados (quem nao tem vinculo
     * tambem ve tudo — e o caso do admin inicial antes da Etapa 03).
     */
    public function veTodasCongregacoes(): bool
    {
        return $this->congregacao_id === null
            || $this->hasAnyRole([
                Permissoes::PAPEL_ADMINISTRADOR,
                Permissoes::PAPEL_PASTOR,
            ]);
    }

    /** Pode mexer em registros desta congregacao? Quem nao ve todas fica so na propria. */
    public function alcancaCongregacao(?int $congregacaoId): bool
    {
        return $this->veTodasCongregacoes() || (int) $congregacaoId === (int) $this->congregacao_id;
    }
}
