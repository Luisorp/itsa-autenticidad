<?php
// Define las cuentas, sus roles y relaciones.

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password', 'rol', 'activo'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    public const ROLES = [
        'administrador' => 'Administrador',
        'gestor' => 'Gestor',
        'usuario' => 'Usuario',
    ];

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    // Protege la contraseña y convierte fechas/campos sensibles al tipo correcto.
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }

    // Perfiles académicos y reportes asociados a esta cuenta.
    public function estudiante()
    {
        return $this->hasOne(Estudiante::class);
    }

    public function docente()
    {
        return $this->hasOne(Docente::class);
    }

    public function reportesGenerados()
    {
        return $this->hasMany(Reporte::class, 'generado_por');
    }

    // Atajos para aplicar permisos según el rol guardado en la cuenta.
    public function esAdministrador(): bool
    {
        return $this->rol === 'administrador';
    }

    public function esGestor(): bool
    {
        return $this->rol === 'gestor';
    }

    public function esUsuario(): bool
    {
        return $this->rol === 'usuario';
    }
}
