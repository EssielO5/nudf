<?php

declare(strict_types=1);

namespace App\Models;

use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use Database\Factories\UserFactory;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;

/**
 * Compte utilisateur (ADR-018, ADR-026).
 *
 * `role` est le rôle primaire, source de vérité côté serveur. Spatie
 * Permission en est le miroir pour les permissions fines : les deux sont
 * synchronisés à chaque changement de `role`, jamais modifiés séparément.
 */
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasApiTokens, HasFactory, HasRoles, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'phone',
        'locale',
        'password',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    /**
     * Miroir Spatie du rôle primaire (ADR-026).
     *
     * Le rôle est créé à la demande pour qu'un utilisateur ne puisse jamais
     * exister sans son rôle Spatie, y compris dans les tests et les seeders.
     * Une sauvegarde qui ne touche pas `role` ne requête pas les rôles.
     */
    protected static function booted(): void
    {
        static::saved(static function (User $user): void {
            $primaryRole = $user->role;

            if (! is_string($primaryRole) || $primaryRole === '') {
                return;
            }

            if (! $user->wasChanged('role') && $user->roles()->exists()) {
                return;
            }

            $user->syncPrimaryRole();
        });
    }

    /**
     * Aligne le pivot Spatie sur `users.role`, de façon idempotente.
     *
     * `sync()` lit les lignes réellement présentes : il ne peut pas insérer
     * un doublon si le cache de relation de Spatie est périmé (incident du
     * seeder en suite complète). Utilisé par le modèle et par RoleSeeder.
     */
    public function syncPrimaryRole(): void
    {
        $primaryRole = (string) $this->role;

        if ($primaryRole === '') {
            return;
        }

        $role = Role::findOrCreate($primaryRole, $this->getDefaultGuardName());

        $this->roles()->sync([$role->getKey()]);
        $this->unsetRelation('roles');
    }

    public function restaurants(): HasMany
    {
        return $this->hasMany(Restaurant::class, 'owner_id');
    }

    public function sendEmailVerificationNotification(): void
    {
        $this->notify(new VerifyEmailNotification);
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification((string) $token));
    }
}
