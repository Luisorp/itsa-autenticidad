<?php
// Guarda el PDF asociado y su texto extraído.

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Documento extends Model
{
    protected $fillable = [
        'proyecto_id',
        'nombre_archivo',
        'ruta_archivo',
        'tipo_archivo',
        'tamano_archivo',
        'hash_archivo',
        'contenido_extraido',
    ];

    // Proyecto dueño del PDF y comparaciones en las que participa.
    public function proyecto()
    {
        return $this->belongsTo(ProyectoTitulacion::class, 'proyecto_id');
    }

    // Comprueba si el archivo físico todavía existe en el almacenamiento.
    public function getArchivoDisponibleAttribute(): bool
    {
        return filled($this->ruta_archivo) && Storage::disk('public')->exists($this->ruta_archivo);
    }

    public function comparacionesComoA()
    {
        return $this->hasMany(Comparacion::class, 'documento_a_id');
    }

    public function comparacionesComoB()
    {
        return $this->hasMany(Comparacion::class, 'documento_b_id');
    }
}
