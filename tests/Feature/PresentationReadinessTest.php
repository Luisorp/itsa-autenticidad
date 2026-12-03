<?php
// Comprueba permisos y flujos principales para la presentación.

namespace Tests\Feature;

use App\Models\Carrera;
use App\Models\Comparacion;
use App\Models\Docente;
use App\Models\Documento;
use App\Models\Estudiante;
use App\Models\ProyectoTitulacion;
use App\Models\Reporte;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestDox;
use Tests\TestCase;

#[TestDox('Permisos y gestión del sistema')]
class PresentationReadinessTest extends TestCase
{
    use RefreshDatabase;

    private function escenario(): array
    {
        Storage::fake('public');
        config(['filesystems.backups_path' => storage_path('framework/testing/backups/'.bin2hex(random_bytes(6)))]);
        $admin = User::factory()->create(['rol' => 'administrador', 'activo' => true]);
        $gestor = User::factory()->create(['rol' => 'gestor', 'activo' => true]);
        $usuario = User::factory()->create(['name' => "Estudiante D'Angelo", 'rol' => 'usuario', 'activo' => true]);
        $carrera = Carrera::create(['nombre' => 'Sistemas', 'codigo' => 'SIS']);
        $estudiante = Estudiante::create(['carrera_id' => $carrera->id, 'user_id' => $usuario->id]);
        $gestor->update(['name' => 'Docente de prueba']);
        $docente = Docente::create(['user_id' => $gestor->id]);
        $docente->carreras()->attach($carrera);
        $proyecto = ProyectoTitulacion::create([
            'titulo' => 'Proyecto de presentación', 'modalidad' => 'proyecto_grado',
            'carrera_id' => $carrera->id, 'estudiante_id' => $estudiante->id,
            'tutor_id' => $docente->id, 'anio' => 2026,
        ]);
        Documento::create([
            'proyecto_id' => $proyecto->id, 'nombre_archivo' => 'prueba.pdf',
            'ruta_archivo' => 'documentos/prueba.pdf',
            'contenido_extraido' => "INTRODUCCIÓN\nEsta propuesta implementa un sistema original para registrar documentos académicos y analizar su contenido.",
        ]);

        return compact('admin', 'gestor', 'usuario', 'carrera', 'estudiante', 'docente', 'proyecto');
    }

    #[TestDox('Permite o deniega el acceso según el rol del usuario')]
    public function test_main_pages_and_permissions_for_all_three_roles(): void
    {
        $e = $this->escenario();
        $comunes = ['/dashboard', '/proyectos', '/reportes', '/profile', '/proyectos/'.$e['proyecto']->id.'/resultados'];
        $gestion = ['/analizar', '/estudiantes', '/estudiantes/create', '/docentes', '/docentes/create', '/proyectos/create', '/proyectos/'.$e['proyecto']->id.'/edit'];
        $administracion = ['/carreras', '/carreras/create', '/usuarios', '/usuarios/create', '/respaldos'];
        foreach (['admin', 'gestor', 'usuario'] as $rol) {
            $this->actingAs($e[$rol]);
            foreach ($comunes as $url) { $this->get($url)->assertOk(); }
            foreach ($gestion as $url) {
                $response = $this->get($url);
                $rol === 'usuario' ? $response->assertForbidden() : $response->assertOk();
            }
            foreach ($administracion as $url) {
                $response = $this->get($url);
                $rol === 'admin' ? $response->assertOk() : $response->assertForbidden();
            }
        }
        $this->post(route('logout'))->assertRedirect('/');
        foreach (array_merge($comunes, $gestion, $administracion) as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }

    #[TestDox('Filtra el historial de reportes por proyecto y datos académicos para gestión')]
    public function test_reports_can_be_filtered_without_exposing_other_projects_to_students(): void
    {
        $e = $this->escenario();
        Reporte::create([
            'proyecto_id' => $e['proyecto']->id,
            'generado_por' => $e['admin']->id,
            'ruta_pdf' => 'reportes/prueba.pdf',
        ]);

        $filtros = [
            'buscar' => 'presentación',
            'carrera_id' => $e['carrera']->id,
            'modalidad' => 'proyecto_grado',
            'fecha_desde' => now()->toDateString(),
            'fecha_hasta' => now()->toDateString(),
        ];

        $this->actingAs($e['gestor'])
            ->get(route('reportes.index', $filtros))
            ->assertOk()
            ->assertSee('Proyecto de presentación')
            ->assertSee('Sistemas')
            ->assertSee('Proyecto de grado');

        $this->actingAs($e['usuario'])
            ->get(route('reportes.index', $filtros))
            ->assertOk()
            ->assertDontSee('Historial institucional de reportes')
            ->assertSee('Proyecto de presentación');
    }

    #[TestDox('Resume en el informe agrupado la mayor coincidencia guardada por proyecto')]
    public function test_grouped_report_filters_projects_and_uses_the_highest_saved_match(): void
    {
        $e = $this->escenario();
        $e['proyecto']->update(['estado' => 'analizado']);

        $crearProyecto = function (string $titulo, Carrera $carrera, int $anio, string $modalidad = 'proyecto_grado') {
            $estudiante = Estudiante::create([
                'codigo' => 'AGR-'.strtoupper(substr(sha1($titulo), 0, 10)),
                'nombre' => 'Estudiante '.$titulo,
                'carrera_id' => $carrera->id,
            ]);
            $proyecto = ProyectoTitulacion::create([
                'titulo' => $titulo,
                'modalidad' => $modalidad,
                'estudiante_id' => $estudiante->id,
                'anio' => $anio,
                'estado' => 'analizado',
            ]);
            $documento = Documento::create([
                'proyecto_id' => $proyecto->id,
                'nombre_archivo' => 'agrupado-'.substr(sha1($titulo), 0, 10).'.pdf',
                'ruta_archivo' => 'documentos/agrupado-'.substr(sha1($titulo), 0, 10).'.pdf',
                'contenido_extraido' => 'Texto de prueba para el informe agrupado.',
            ]);

            return compact('proyecto', 'documento');
        };

        $otroMismoAnio = $crearProyecto('Proyecto mismo año', $e['carrera'], 2026);
        $otroAnio = $crearProyecto('Proyecto de otra gestión', $e['carrera'], 2025);
        $otraModalidad = $crearProyecto('Proyecto de otra modalidad', $e['carrera'], 2026, 'trabajo_dirigido_externo');

        foreach ([
            [$e['proyecto']->documento, $otroMismoAnio['documento'], 32.0],
            [$e['proyecto']->documento, $otroAnio['documento'], 88.8],
            [$e['proyecto']->documento, $otraModalidad['documento'], 99.0],
        ] as [$documentoA, $documentoB, $porcentaje]) {
            Comparacion::create([
                'documento_a_id' => $documentoA->id,
                'documento_b_id' => $documentoB->id,
                'porcentaje_similitud' => $porcentaje,
                'algoritmo_usado' => 'prueba',
            ]);
        }

        $this->actingAs($e['admin'])
            ->get(route('reportes.agrupado', [
                'carrera_id' => $e['carrera']->id,
                'modalidad' => 'proyecto_grado',
                'anio' => 2026,
            ]))
            ->assertOk()
            ->assertSee('88.80%')
            ->assertSee('Proyecto de otra gestión')
            ->assertSee('32.00%')
            ->assertDontSee('Proyecto de otra modalidad');

        $this->actingAs($e['usuario'])
            ->get(route('reportes.agrupado', [
                'carrera_id' => $e['carrera']->id,
                'modalidad' => 'proyecto_grado',
            ]))
            ->assertForbidden();
    }

    #[TestDox('Permite incluir todas las modalidades sin mezclar sus comparaciones')]
    public function test_grouped_report_can_include_all_modalities_without_cross_modal_matches(): void
    {
        $e = $this->escenario();
        $e['proyecto']->update(['estado' => 'analizado']);
        $estudiante = Estudiante::create([
            'codigo' => 'AGR-OTRA-MODALIDAD',
            'nombre' => 'Estudiante de otra modalidad',
            'carrera_id' => $e['carrera']->id,
        ]);
        $proyecto = ProyectoTitulacion::create([
            'titulo' => 'Proyecto sociocomunitario de prueba',
            'modalidad' => 'sociocomunitario_productivo',
            'estudiante_id' => $estudiante->id,
            'anio' => 2026,
            'estado' => 'analizado',
        ]);
        $documento = Documento::create([
            'proyecto_id' => $proyecto->id,
            'nombre_archivo' => 'otra-modalidad.pdf',
            'ruta_archivo' => 'documentos/otra-modalidad.pdf',
            'contenido_extraido' => 'Texto de prueba de otra modalidad.',
        ]);
        Comparacion::create([
            'documento_a_id' => $e['proyecto']->documento->id,
            'documento_b_id' => $documento->id,
            'porcentaje_similitud' => 95,
            'algoritmo_usado' => 'prueba',
        ]);

        $this->actingAs($e['admin'])
            ->get(route('reportes.agrupado', ['carrera_id' => $e['carrera']->id]))
            ->assertOk()
            ->assertSee('Todas las modalidades')
            ->assertSee('Proyecto de grado')
            ->assertSee('Proyecto sociocomunitario de prueba')
            ->assertSee('Proyecto sociocomunitario productivo')
            ->assertSee('Sin resultados');
    }

    #[TestDox('Valida que la gestión del informe esté entre 2000 y el próximo año')]
    public function test_grouped_report_validates_year_bounds(): void
    {
        $e = $this->escenario();
        $this->actingAs($e['admin']);
        $filtros = [
            'carrera_id' => $e['carrera']->id,
            'modalidad' => 'proyecto_grado',
        ];

        $this->get(route('reportes.agrupado', $filtros + ['anio' => 1999]))
            ->assertRedirect()
            ->assertSessionHasErrors('anio');

        $this->get(route('reportes.agrupado', $filtros + ['anio' => now()->year + 2]))
            ->assertRedirect()
            ->assertSessionHasErrors('anio');

        $this->get(route('reportes.agrupado', $filtros + ['anio' => now()->year + 1]))
            ->assertOk();
    }

    #[TestDox('Descarga el informe agrupado como PDF sin guardar un reporte individual')]
    public function test_grouped_report_pdf_download_does_not_create_report_records(): void
    {
        $e = $this->escenario();
        $e['proyecto']->update(['estado' => 'analizado']);
        $reportesAntes = Reporte::count();

        $this->actingAs($e['gestor'])
            ->get(route('reportes.agrupado.pdf', [
                'carrera_id' => $e['carrera']->id,
                'modalidad' => 'proyecto_grado',
            ]))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');

        $this->assertSame($reportesAntes, Reporte::count());
    }

    #[TestDox('Abre la comparación directa con los dos proyectos de una fila ya seleccionados')]
    public function test_comparison_result_link_prefills_both_projects(): void
    {
        $e = $this->escenario();
        $estudianteB = Estudiante::create([
            'codigo' => 'EST-COMPARACION-DIRECTA',
            'nombre' => 'Estudiante para comparación',
            'carrera_id' => $e['carrera']->id,
        ]);
        $proyectoB = ProyectoTitulacion::create([
            'titulo' => 'Proyecto comparado de prueba',
            'modalidad' => $e['proyecto']->modalidad,
            'estudiante_id' => $estudianteB->id,
            'anio' => 2026,
        ]);
        $documentoB = Documento::create([
            'proyecto_id' => $proyectoB->id,
            'nombre_archivo' => 'comparado.pdf',
            'ruta_archivo' => 'documentos/comparado.pdf',
            'contenido_extraido' => 'INTRODUCCIÓN '.str_repeat('Texto de prueba para comparar proyectos académicos. ', 20),
        ]);
        $documentoA = $e['proyecto']->documento;
        Comparacion::create([
            'documento_a_id' => $documentoA->id,
            'documento_b_id' => $documentoB->id,
            'porcentaje_similitud' => 12.5,
            'algoritmo_usado' => 'prueba',
        ]);

        $urlComparacion = route('analisis.index', [
            'proyecto_a' => $e['proyecto']->id,
            'proyecto_b' => $proyectoB->id,
        ]);

        $this->actingAs($e['admin'])
            ->get(route('proyectos.resultados', $e['proyecto']))
            ->assertOk()
            ->assertSee('Ver comparación')
            ->assertSee($urlComparacion);

        $this->get($urlComparacion)
            ->assertOk()
            ->assertSee('data-selected-id="'.$e['proyecto']->id.'"', false)
            ->assertSee('data-selected-id="'.$proyectoB->id.'"', false);
    }

    #[TestDox('Genera, descarga y restaura una copia de seguridad')]
    public function test_backup_download_and_restore_in_a_separate_sqlite_database(): void
    {
        $e = $this->escenario();
        $this->actingAs($e['admin'])->post(route('respaldos.generar'))->assertRedirect(route('respaldos.index'));
        $archivos = File::files(config('filesystems.backups_path'));
        $this->assertCount(1, $archivos);
        $sql = File::get($archivos[0]->getPathname());
        $this->get(route('respaldos.descargar', $archivos[0]->getFilename()))->assertOk();

        $restore = new \PDO('sqlite::memory:');
        foreach (DB::select("SELECT sql FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%'") as $tabla) {
            $restore->exec($tabla->sql);
        }
        $restore->exec($sql);
        foreach (['carreras', 'users', 'estudiantes', 'docentes', 'carrera_docente', 'proyectos_titulacion', 'documentos', 'comparaciones', 'reportes'] as $tabla) {
            $this->assertSame(DB::table($tabla)->count(), (int) $restore->query('SELECT COUNT(*) FROM '.$tabla)->fetchColumn());
        }
        $this->assertNull($restore->query('SELECT nombre FROM estudiantes')->fetchColumn());
        $this->assertSame("Estudiante D'Angelo", $restore->query('SELECT name FROM users WHERE id = '.$e['usuario']->id)->fetchColumn());
        $this->assertSame([], $restore->query('PRAGMA foreign_key_check')->fetchAll());
    }

    #[TestDox('Carga un PDF y genera informes independientes para proyectos con el mismo título')]
    public function test_upload_of_a_real_pdf_and_reports_with_identical_titles(): void
    {
        $e = $this->escenario();
        $nuevoEstudiante = Estudiante::create([
            'codigo' => 'EST-SEGUNDO-PROYECTO',
            'nombre' => 'Estudiante de segundo proyecto',
            'carrera_id' => $e['carrera']->id,
        ]);
        $pdf = Pdf::loadHTML('<h1>INTRODUCCIÓN</h1><p>Esta propuesta automatiza la recepción de documentos académicos y permite validar cada entrega mediante un registro específico para estudiantes.</p>')->output();
        $this->actingAs($e['admin'])->post(route('proyectos.store'), [
            'titulo' => $e['proyecto']->titulo, 'modalidad' => 'proyecto_grado',
            'carrera_id' => $e['carrera']->id, 'estudiante_id' => $nuevoEstudiante->id,
            'tutor_id' => $e['docente']->id, 'anio' => 2026,
            'documento' => UploadedFile::fake()->createWithContent('real.pdf', $pdf),
        ])->assertRedirect(route('proyectos.index'))->assertSessionHasNoErrors();
        $nuevo = ProyectoTitulacion::latest('id')->firstOrFail();
        $this->assertSame('Anual', $nuevo->periodo_academico_nombre);
        $this->assertStringContainsString('automatiza', $nuevo->documento->contenido_extraido);
        $this->get(route('proyectos.documento', $nuevo))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->post(route('proyectos.analizar', $nuevo))->assertRedirect(route('proyectos.resultados', $nuevo));
        foreach ([$e['proyecto'], $nuevo] as $proyecto) {
            $this->get(route('proyectos.reporte', $proyecto))->assertOk()->assertHeader('content-type', 'application/pdf');
        }
        $this->assertNotSame($e['proyecto']->reporte()->firstOrFail()->ruta_pdf, $nuevo->reporte()->firstOrFail()->ruta_pdf);
        foreach ([$e['proyecto'], $nuevo] as $proyecto) { Storage::disk('public')->assertExists($proyecto->reporte()->firstOrFail()->ruta_pdf); }
    }

    #[TestDox('El PDF incluye solo las cinco comparaciones con mayor porcentaje')]
    public function test_project_pdf_limits_results_to_the_top_five(): void
    {
        $e = $this->escenario();
        $documentoA = $e['proyecto']->documento;

        foreach (range(1, 6) as $numero) {
            $estudiante = Estudiante::create([
                'codigo' => 'EST-TOP-'.$numero,
                'nombre' => 'Estudiante '.$numero,
                'carrera_id' => $e['carrera']->id,
            ]);
            $proyecto = ProyectoTitulacion::create([
                'titulo' => 'Proyecto '.$numero,
                'modalidad' => $e['proyecto']->modalidad,
                'estudiante_id' => $estudiante->id,
                'anio' => 2026,
            ]);
            $documentoB = Documento::create([
                'proyecto_id' => $proyecto->id,
                'nombre_archivo' => 'proyecto-'.$numero.'.pdf',
                'ruta_archivo' => 'documentos/proyecto-'.$numero.'.pdf',
                'contenido_extraido' => 'Contenido de prueba '.$numero,
            ]);
            Comparacion::create([
                'documento_a_id' => $documentoA->id,
                'documento_b_id' => $documentoB->id,
                'porcentaje_similitud' => $numero * 10,
                'algoritmo_usado' => 'prueba',
            ]);
        }

        $datosVista = null;
        $pdf = \Mockery::mock(\Barryvdh\DomPDF\PDF::class);
        $pdf->shouldReceive('output')->once()->andReturn('%PDF-prueba');
        $pdf->shouldReceive('download')->once()->andReturn(response('%PDF-prueba', 200, ['Content-Type' => 'application/pdf']));
        Pdf::shouldReceive('loadView')
            ->once()
            ->with('reportes.pdf', \Mockery::on(function ($datos) use (&$datosVista) {
                $datosVista = $datos;
                return true;
            }))
            ->andReturn($pdf);

        $this->actingAs($e['admin'])->get(route('proyectos.reporte', $e['proyecto']))->assertOk();

        $this->assertSame(6, $datosVista['totalComparaciones']);
        $this->assertCount(5, $datosVista['comparaciones']);
        $this->assertSame([60.0, 50.0, 40.0, 30.0, 20.0], $datosVista['comparaciones']->pluck('porcentaje_similitud')->map(fn ($valor) => (float) $valor)->all());
    }

    #[TestDox('Administra cuentas y carreras conservando los proyectos relacionados')]
    public function test_career_and_account_management_preserves_historical_records(): void
    {
        $e = $this->escenario();
        $this->actingAs($e['admin'])->post(route('carreras.store'), ['nombre' => 'Carrera nueva', 'codigo' => 'NUE', 'periodicidad' => 'anual'])->assertSessionHasNoErrors()->assertRedirect(route('carreras.index'));
        $carrera = Carrera::where('codigo', 'NUE')->firstOrFail();
        $this->put(route('carreras.update', $carrera), ['nombre' => 'Carrera actualizada', 'codigo' => 'NUE', 'periodicidad' => 'semestral'])->assertSessionHasNoErrors();
        $this->assertSame('semestral', $carrera->fresh()->periodicidad);
        $this->patch(route('carreras.toggle-activo', $carrera))->assertRedirect();
        $this->assertFalse($carrera->fresh()->activo);
        $this->post(route('usuarios.store'), ['name' => 'Cuenta nueva', 'email' => 'cuenta-qa@example.com', 'rol' => 'gestor', 'password' => 'Prueba-QA2026!', 'password_confirmation' => 'Prueba-QA2026!'])->assertSessionHasNoErrors()->assertRedirect();
        $user = User::where('email', 'cuenta-qa@example.com')->firstOrFail();
        $this->put(route('usuarios.update', $user), ['name' => 'Cuenta actualizada', 'email' => $user->email, 'rol' => 'gestor'])->assertSessionHasNoErrors();
        $this->patch(route('usuarios.toggle-activo', $user))->assertRedirect();
        $this->assertFalse((bool) $user->fresh()->activo);
        $this->patch(route('usuarios.toggle-activo', $e['admin']))->assertSessionHas('error');
        $this->assertDatabaseHas('proyectos_titulacion', ['id' => $e['proyecto']->id]);
    }
}
