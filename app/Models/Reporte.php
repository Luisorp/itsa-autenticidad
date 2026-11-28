<?php
// Representa el reporte PDF de un proyecto.

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Reporte extends Model
{
    protected $fillable = [
        'proyecto_id',
        'generado_por',
        'ruta_pdf',
    ];

    // Proyecto al que pertenece el reporte y cuenta que lo generó.
    public function proyecto()
    {
        return $this->belongsTo(ProyectoTitulacion::class, 'proyecto_id');
    }

    // Indica si el PDF del reporte se encuentra disponible.
    public function getArchivoDisponibleAttribute(): bool
    {
        return filled($this->ruta_pdf) && Storage::disk('public')->exists($this->ruta_pdf);
    }

    public function generadoPor()
    {
        return $this->belongsTo(User::class, 'generado_por');
    }
}
