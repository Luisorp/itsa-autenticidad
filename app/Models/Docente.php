<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Docente extends Model
{
    protected $fillable = [
        'codigo',
        'nombre',
        'email',
        'user_id',
        'activo',
    ];

    protected function casts(): array
    {
        return ['activo' => 'boolean'];
    }

    public function getNombreAttribute(?string $value): string
    {
        return filled($value) ? $value : ($this->cuenta?->name ?? '');
    }

    public function getEmailAttribute(?string $value): ?string
    {
        return filled($value) ? $value : $this->cuenta?->email;
    }

    public function cuenta()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function proyectosTutorados()
    {
        return $this->hasMany(ProyectoTitulacion::class, 'tutor_id');
    }

    public function carreras()
    {
        return $this->belongsToMany(Carrera::class, 'carrera_docente');
    }
}
