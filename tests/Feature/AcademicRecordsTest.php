<?php
// Comprueba la gestión de estudiantes, docentes y carreras.

namespace Tests\Feature;

use App\Models\Carrera;
use App\Models\Docente;
use App\Models\Estudiante;
use App\Models\ProyectoTitulacion;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AcademicRecordsTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_can_register_students_and_teachers_without_creating_accounts(): void
    {
        $carrera = Carrera::create(['nombre' => 'Sistemas', 'codigo' => 'SIS', 'activo' => true]);
        $gestor = User::factory()->create(['rol' => 'gestor', 'activo' => true]);

        $this->actingAs($gestor)->get(route('estudiantes.index'))->assertOk()->assertSee('Padrón de estudiantes');
        $this->actingAs($gestor)->get(route('estudiantes.create'))->assertOk();
        $this->actingAs($gestor)->get(route('docentes.index'))->assertOk()->assertSee('Directorio docente');
        $this->actingAs($gestor)->get(route('docentes.create'))->assertOk();

        $this->actingAs($gestor)->post(route('estudiantes.store'), [
            'codigo' => 'EST-001',
            'nombre' => 'Ana Pérez',
            'email' => 'ana@example.com',
            'carrera_id' => $carrera->id,
            'gestion_ingreso' => 2026,
        ])->assertRedirect(route('estudiantes.index'));

        $this->actingAs($gestor)->post(route('docentes.store'), [
            'codigo' => 'DOC-001',
            'nombre' => 'Carlos Flores',
            'email' => 'carlos@example.com',
            'especialidad' => 'Ingeniería de software',
            'carrera_ids' => [$carrera->id],
        ])->assertRedirect(route('docentes.index'));

        $this->assertDatabaseHas('estudiantes', ['codigo' => 'EST-001', 'user_id' => null]);
        $this->assertDatabaseHas('docentes', ['codigo' => 'DOC-001', 'user_id' => null]);
        $this->assertDatabaseHas('carrera_docente', ['carrera_id' => $carrera->id]);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_student_and_teacher_names_reject_digits_and_names_over_255_characters(): void
    {
        $carrera = Carrera::create(['nombre' => 'Sistemas', 'codigo' => 'SIS', 'activo' => true]);
        $gestor = User::factory()->create(['rol' => 'gestor', 'activo' => true]);

        $this->actingAs($gestor)->post(route('estudiantes.store'), [
            'codigo' => 'EST-NOMBRE-1', 'nombre' => 'Ana 2 Pérez', 'carrera_id' => $carrera->id,
        ])->assertSessionHasErrors('nombre');

        $this->post(route('estudiantes.store'), [
            'codigo' => 'EST-NOMBRE-2', 'nombre' => str_repeat('A', 256), 'carrera_id' => $carrera->id,
        ])->assertSessionHasErrors('nombre');

        $this->post(route('docentes.store'), [
            'codigo' => 'DOC-NOMBRE-1', 'nombre' => 'Carlos 5 Flores', 'carrera_ids' => [$carrera->id],
        ])->assertSessionHasErrors('nombre');

        $this->post(route('docentes.store'), [
            'codigo' => 'DOC-NOMBRE-2', 'nombre' => str_repeat('B', 256), 'carrera_ids' => [$carrera->id],
        ])->assertSessionHasErrors('nombre');

        $this->assertDatabaseCount('estudiantes', 0);
        $this->assertDatabaseCount('docentes', 0);
    }

    public function test_student_name_rule_accepts_accents_hyphens_and_apostrophes(): void
    {
        $carrera = Carrera::create(['nombre' => 'Sistemas', 'codigo' => 'SIS', 'activo' => true]);
        $gestor = User::factory()->create(['rol' => 'gestor', 'activo' => true]);

        $this->actingAs($gestor)->post(route('estudiantes.store'), [
            'codigo' => 'EST-NOMBRE-VALIDO', 'nombre' => "Ana D'Angelo-Quispe", 'carrera_id' => $carrera->id,
        ])->assertRedirect(route('estudiantes.index'))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('estudiantes', ['codigo' => 'EST-NOMBRE-VALIDO', 'nombre' => "Ana D'Angelo-Quispe"]);
    }

    public function test_student_list_can_be_filtered_by_entry_year_and_career(): void
    {
        $sistemas = Carrera::create(['nombre' => 'Sistemas', 'codigo' => 'SIS', 'activo' => true]);
        $contabilidad = Carrera::create(['nombre' => 'Contabilidad', 'codigo' => 'CON', 'activo' => true]);
        $gestor = User::factory()->create(['rol' => 'gestor', 'activo' => true]);
        Estudiante::create(['codigo' => 'EST-2025-SIS', 'nombre' => 'Ana Gestión 2025', 'carrera_id' => $sistemas->id, 'gestion_ingreso' => 2025]);
        Estudiante::create(['codigo' => 'EST-2026-SIS', 'nombre' => 'Luis Gestión 2026', 'carrera_id' => $sistemas->id, 'gestion_ingreso' => 2026]);
        Estudiante::create(['codigo' => 'EST-2025-CON', 'nombre' => 'María Otra Carrera', 'carrera_id' => $contabilidad->id, 'gestion_ingreso' => 2025]);

        $this->actingAs($gestor)
            ->get(route('estudiantes.index', ['carrera_id' => $sistemas->id, 'gestion_ingreso' => 2025]))
            ->assertOk()
            ->assertSee('Ana Gestión 2025')
            ->assertDontSee('Luis Gestión 2026')
            ->assertDontSee('María Otra Carrera');

        $this->get(route('estudiantes.index', ['gestion_ingreso' => 1999]))
            ->assertRedirect()
            ->assertSessionHasErrors('gestion_ingreso');
    }

    public function test_teacher_requires_a_career_and_shows_the_message_in_spanish(): void
    {
        $gestor = User::factory()->create(['rol' => 'gestor', 'activo' => true]);

        $this->actingAs($gestor)->post(route('docentes.store'), [
            'codigo' => 'DOC-SIN-CARRERA',
            'nombre' => 'Docente de prueba',
            'carrera_ids' => [],
        ])->assertSessionHasErrors([
            'carrera_ids' => 'Selecciona al menos una carrera para el docente.',
        ]);

        $this->assertDatabaseCount('docentes', 0);
    }

    public function test_manager_can_import_students_from_csv(): void
    {
        Carrera::create(['nombre' => 'Sistemas', 'codigo' => 'SIS', 'activo' => true]);
        $gestor = User::factory()->create(['rol' => 'gestor', 'activo' => true]);
        $cuenta = User::factory()->create([
            'name' => 'Nombre de cuenta', 'email' => 'cuenta@example.com', 'rol' => 'usuario', 'activo' => true,
        ]);
        $perfilVinculado = Estudiante::create([
            'codigo' => 'EST-100', 'user_id' => $cuenta->id, 'carrera_id' => Carrera::firstOrFail()->id,
        ]);
        $csv = "codigo,nombre,email,carrera,gestion\nEST-101,María López,maria@example.com,SIS,2026\nEST-102,Juan Quispe,,SIS,2025\n";

        $csv = str_replace('EST-101,', "EST-100,Nombre importado,importado@example.com,SIS,2026\nEST-101,", $csv);

        $this->actingAs($gestor)->post(route('estudiantes.importar'), [
            'archivo' => UploadedFile::fake()->createWithContent('estudiantes.csv', $csv),
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertDatabaseHas('estudiantes', ['codigo' => 'EST-101', 'nombre' => 'María López']);
        $this->assertDatabaseHas('estudiantes', ['codigo' => 'EST-102', 'gestion_ingreso' => 2025]);
        $this->assertDatabaseHas('estudiantes', [
            'id' => $perfilVinculado->id,
            'nombre' => 'Nombre importado',
            'email' => 'importado@example.com',
        ]);
        $this->assertSame('Nombre importado', $perfilVinculado->fresh()->nombre);
        $this->assertDatabaseCount('users', 2);
    }

    public function test_student_csv_import_rejects_names_with_digits_or_over_255_characters(): void
    {
        Carrera::create(['nombre' => 'Sistemas', 'codigo' => 'SIS', 'activo' => true]);
        $gestor = User::factory()->create(['rol' => 'gestor', 'activo' => true]);
        $csv = "codigo,nombre,email,carrera,gestion\nEST-400,Ana 2 Pérez,,SIS,2026\n";

        $this->actingAs($gestor)->post(route('estudiantes.importar'), [
            'archivo' => UploadedFile::fake()->createWithContent('estudiantes.csv', $csv),
        ])->assertRedirect()->assertSessionHasErrors('archivo');

        $csv = "codigo,nombre,email,carrera,gestion\nEST-401,".str_repeat('A', 256).",,SIS,2026\n";
        $this->post(route('estudiantes.importar'), [
            'archivo' => UploadedFile::fake()->createWithContent('estudiantes.csv', $csv),
        ])->assertRedirect()->assertSessionHasErrors('archivo');

        $this->assertDatabaseCount('estudiantes', 0);
    }

    public function test_regular_user_cannot_manage_academic_records(): void
    {
        $usuario = User::factory()->create(['rol' => 'usuario', 'activo' => true]);

        $this->actingAs($usuario)->get(route('estudiantes.index'))->assertForbidden();
        $this->actingAs($usuario)->get(route('docentes.index'))->assertForbidden();
        $this->actingAs($usuario)->get(route('analisis.index'))->assertForbidden();
    }

    public function test_linked_academic_profiles_keep_their_academic_identity_separate_from_accounts(): void
    {
        $carrera = Carrera::create(['nombre' => 'Sistemas', 'codigo' => 'SIS', 'activo' => true]);
        $estudianteCuenta = User::factory()->create([
            'name' => 'Ana Pérez', 'email' => 'ana@example.com', 'rol' => 'usuario', 'activo' => true,
        ]);
        $docenteCuenta = User::factory()->create([
            'name' => 'Luis Rojas', 'email' => 'luis@example.com', 'rol' => 'gestor', 'activo' => true,
        ]);
        $cuentaLegada = User::factory()->create([
            'name' => 'Estudiante legado', 'email' => 'legado@example.com', 'rol' => 'usuario', 'activo' => true,
        ]);

        $estudiante = Estudiante::create([
            'codigo' => 'EST-LINK', 'nombre' => 'Ana Pérez Académica', 'email' => 'ana.academica@example.com',
            'user_id' => $estudianteCuenta->id, 'carrera_id' => $carrera->id,
        ]);
        $docente = Docente::create([
            'codigo' => 'DOC-LINK', 'nombre' => 'Luis Rojas Docente', 'email' => 'luis.docente@example.com',
            'user_id' => $docenteCuenta->id,
        ]);
        $estudianteLegado = Estudiante::create([
            'codigo' => 'EST-LEGADO', 'user_id' => $cuentaLegada->id, 'carrera_id' => $carrera->id,
        ]);

        $this->assertFalse(Schema::hasColumn('users', 'carrera_id'));
        $this->assertDatabaseHas('estudiantes', ['id' => $estudiante->id, 'nombre' => 'Ana Pérez Académica']);
        $this->assertDatabaseHas('docentes', ['id' => $docente->id, 'nombre' => 'Luis Rojas Docente']);
        $this->assertSame('Ana Pérez Académica', $estudiante->fresh()->nombre);
        $this->assertSame('ana.academica@example.com', $estudiante->fresh()->email);
        $this->assertSame('Luis Rojas Docente', $docente->fresh()->nombre);
        $this->assertSame('luis.docente@example.com', $docente->fresh()->email);
        $this->assertSame('Estudiante legado', $estudianteLegado->fresh()->nombre);
        $this->assertSame('legado@example.com', $estudianteLegado->fresh()->email);

        $estudianteCuenta->update(['name' => 'Ana Pérez Actualizada', 'email' => 'ana.nueva@example.com']);
        $this->assertSame('Ana Pérez Académica', $estudiante->fresh()->nombre);
        $this->assertSame('ana.academica@example.com', $estudiante->fresh()->email);
    }

    public function test_linking_student_and_teacher_accounts_keeps_the_academic_names(): void
    {
        $carrera = Carrera::create(['nombre' => 'Sistemas', 'codigo' => 'SIS', 'activo' => true]);
        $gestor = User::factory()->create(['rol' => 'gestor', 'activo' => true]);
        $estudianteCuenta = User::factory()->create([
            'name' => 'Nombre de cuenta estudiante', 'email' => 'cuenta.estudiante@example.com',
            'rol' => 'usuario', 'activo' => true,
        ]);
        $docenteCuenta = User::factory()->create([
            'name' => 'Nombre de cuenta docente', 'email' => 'cuenta.docente@example.com',
            'rol' => 'gestor', 'activo' => true,
        ]);

        $this->actingAs($gestor)->post(route('estudiantes.store'), [
            'codigo' => 'EST-200', 'nombre' => 'Ana Pérez Académica', 'email' => 'ana.academica@example.com',
            'carrera_id' => $carrera->id, 'user_id' => $estudianteCuenta->id,
        ])->assertRedirect(route('estudiantes.index'));

        $this->actingAs($gestor)->post(route('docentes.store'), [
            'codigo' => 'DOC-200', 'nombre' => 'Gabriel Soto', 'email' => 'gabriel.soto@example.com',
            'user_id' => $docenteCuenta->id, 'carrera_ids' => [$carrera->id],
        ])->assertRedirect(route('docentes.index'));

        $this->assertDatabaseHas('estudiantes', [
            'codigo' => 'EST-200', 'nombre' => 'Ana Pérez Académica', 'email' => 'ana.academica@example.com',
            'user_id' => $estudianteCuenta->id,
        ]);
        $this->assertDatabaseHas('docentes', [
            'codigo' => 'DOC-200', 'nombre' => 'Gabriel Soto', 'email' => 'gabriel.soto@example.com',
            'user_id' => $docenteCuenta->id,
        ]);
    }

    public function test_updating_linked_academic_profiles_does_not_replace_their_names_with_account_names(): void
    {
        $carrera = Carrera::create(['nombre' => 'Sistemas', 'codigo' => 'SIS', 'activo' => true]);
        $gestor = User::factory()->create(['rol' => 'gestor', 'activo' => true]);
        $estudianteCuenta = User::factory()->create([
            'name' => 'Cuenta estudiante', 'email' => 'cuenta.estudiante@example.com', 'rol' => 'usuario', 'activo' => true,
        ]);
        $docenteCuenta = User::factory()->create([
            'name' => 'Cuenta docente', 'email' => 'cuenta.docente@example.com', 'rol' => 'gestor', 'activo' => true,
        ]);
        $estudiante = Estudiante::create([
            'codigo' => 'EST-UPD', 'nombre' => 'Ana Nombre Académico', 'email' => 'ana.academica@example.com',
            'carrera_id' => $carrera->id,
        ]);
        $docente = Docente::create([
            'codigo' => 'DOC-UPD', 'nombre' => 'Gabriel Soto', 'email' => 'gabriel.soto@example.com',
        ]);

        $this->actingAs($gestor)->put(route('estudiantes.update', $estudiante), [
            'codigo' => $estudiante->codigo, 'nombre' => 'Ana Nombre Académico',
            'email' => 'ana.academica@example.com', 'carrera_id' => $carrera->id,
            'user_id' => $estudianteCuenta->id,
        ])->assertRedirect(route('estudiantes.index'));

        $this->actingAs($gestor)->put(route('docentes.update', $docente), [
            'codigo' => $docente->codigo, 'nombre' => 'Gabriel Soto',
            'email' => 'gabriel.soto@example.com', 'user_id' => $docenteCuenta->id,
            'carrera_ids' => [$carrera->id],
        ])->assertRedirect(route('docentes.index'));

        $this->assertDatabaseHas('estudiantes', [
            'id' => $estudiante->id, 'nombre' => 'Ana Nombre Académico', 'user_id' => $estudianteCuenta->id,
        ]);
        $this->assertDatabaseHas('docentes', [
            'id' => $docente->id, 'nombre' => 'Gabriel Soto', 'user_id' => $docenteCuenta->id,
        ]);
    }

    public function test_an_email_already_on_an_academic_record_cannot_be_used_to_create_a_duplicate(): void
    {
        $carrera = Carrera::create(['nombre' => 'Sistemas', 'codigo' => 'SIS', 'activo' => true]);
        $gestor = User::factory()->create(['rol' => 'gestor', 'activo' => true]);
        $estudianteExistente = Estudiante::create([
            'codigo' => 'EST-300', 'nombre' => 'Estudiante existente', 'email' => 'repetido@example.com',
            'carrera_id' => $carrera->id,
        ]);
        $estudianteCuenta = User::factory()->create([
            'name' => 'Estudiante existente', 'email' => 'repetido@example.com', 'rol' => 'usuario', 'activo' => true,
        ]);
        $docenteExistente = Docente::create([
            'codigo' => 'DOC-300', 'nombre' => 'Docente existente', 'email' => 'docente.repetido@example.com',
        ]);
        $docenteCuenta = User::factory()->create([
            'name' => 'Docente existente', 'email' => 'docente.repetido@example.com', 'rol' => 'gestor', 'activo' => true,
        ]);

        $this->actingAs($gestor)->post(route('estudiantes.store'), [
            'codigo' => 'EST-301', 'nombre' => 'Estudiante duplicado', 'email' => 'repetido@example.com',
            'carrera_id' => $carrera->id, 'user_id' => $estudianteCuenta->id,
        ])->assertSessionHasErrors('email');

        $this->actingAs($gestor)->post(route('docentes.store'), [
            'codigo' => 'DOC-301', 'nombre' => 'Docente duplicado', 'email' => 'docente.repetido@example.com',
            'user_id' => $docenteCuenta->id, 'carrera_ids' => [$carrera->id],
        ])->assertSessionHasErrors('email');

        $this->actingAs($gestor)->post(route('estudiantes.importar'), [
            'archivo' => UploadedFile::fake()->createWithContent(
                'estudiantes.csv',
                "codigo,nombre,email,carrera,gestion\nEST-302,Estudiante duplicado,repetido@example.com,SIS,2026\n"
            ),
        ])->assertSessionHasErrors('archivo');

        $this->assertDatabaseCount('estudiantes', 1);
        $this->assertDatabaseCount('docentes', 1);
        $this->assertNull($estudianteExistente->fresh()->user_id);
        $this->assertNull($docenteExistente->fresh()->user_id);
    }

    public function test_linked_account_email_cannot_duplicate_an_academic_record_when_academic_email_is_blank(): void
    {
        $carrera = Carrera::create(['nombre' => 'Sistemas', 'codigo' => 'SIS', 'activo' => true]);
        $gestor = User::factory()->create(['rol' => 'gestor', 'activo' => true]);
        Estudiante::create([
            'codigo' => 'EST-EMAIL-1', 'nombre' => 'Estudiante previo',
            'email' => 'compartido@example.com', 'carrera_id' => $carrera->id,
        ]);
        Docente::create([
            'codigo' => 'DOC-EMAIL-1', 'nombre' => 'Docente previo',
            'email' => 'docente-compartido@example.com',
        ]);
        $cuentaEstudiante = User::factory()->create([
            'email' => 'compartido@example.com', 'rol' => 'usuario', 'activo' => true,
        ]);
        $cuentaDocente = User::factory()->create([
            'email' => 'docente-compartido@example.com', 'rol' => 'gestor', 'activo' => true,
        ]);

        $this->actingAs($gestor)->post(route('estudiantes.store'), [
            'codigo' => 'EST-EMAIL-2', 'nombre' => 'Estudiante duplicado', 'email' => '',
            'carrera_id' => $carrera->id, 'user_id' => $cuentaEstudiante->id,
        ])->assertSessionHasErrors('user_id');

        $this->actingAs($gestor)->post(route('docentes.store'), [
            'codigo' => 'DOC-EMAIL-2', 'nombre' => 'Docente duplicado', 'email' => '',
            'user_id' => $cuentaDocente->id, 'carrera_ids' => [$carrera->id],
        ])->assertSessionHasErrors('user_id');

        $this->assertDatabaseCount('estudiantes', 1);
        $this->assertDatabaseCount('docentes', 1);
    }

    public function test_new_academic_records_cannot_be_assigned_to_inactive_careers(): void
    {
        $carrera = Carrera::create(['nombre' => 'Sistemas', 'codigo' => 'SIS', 'activo' => false]);
        $gestor = User::factory()->create(['rol' => 'gestor', 'activo' => true]);

        $this->actingAs($gestor)->post(route('estudiantes.store'), [
            'codigo' => 'EST-INACTIVA', 'nombre' => 'Estudiante', 'carrera_id' => $carrera->id,
        ])->assertSessionHasErrors('carrera_id');

        $this->actingAs($gestor)->post(route('docentes.store'), [
            'codigo' => 'DOC-INACTIVA', 'nombre' => 'Docente', 'carrera_ids' => [$carrera->id],
        ])->assertSessionHasErrors('carrera_ids.0');

        $this->assertDatabaseCount('estudiantes', 0);
        $this->assertDatabaseCount('docentes', 0);
    }

    public function test_project_uses_student_career_and_student_career_cannot_change_after_project_registration(): void
    {
        $sistemas = Carrera::create(['nombre' => 'Sistemas', 'codigo' => 'SIS', 'activo' => true]);
        $contabilidad = Carrera::create(['nombre' => 'Contabilidad', 'codigo' => 'CON', 'activo' => true]);
        $gestor = User::factory()->create(['rol' => 'gestor', 'activo' => true]);
        $estudiante = Estudiante::create([
            'codigo' => 'EST-300', 'nombre' => 'Estudiante de prueba', 'carrera_id' => $sistemas->id,
        ]);
        $proyecto = ProyectoTitulacion::create([
            'titulo' => 'Proyecto de prueba', 'modalidad' => 'proyecto_grado',
            'estudiante_id' => $estudiante->id, 'anio' => 2026,
        ]);

        $this->assertFalse(Schema::hasColumn('proyectos_titulacion', 'carrera_id'));
        $this->assertSame($sistemas->id, $proyecto->carrera_id);
        $this->assertSame('Sistemas', $proyecto->carrera->nombre);

        $this->actingAs($gestor)->put(route('estudiantes.update', $estudiante), [
            'codigo' => $estudiante->codigo,
            'nombre' => $estudiante->nombre,
            'carrera_id' => $contabilidad->id,
        ])->assertSessionHasErrors('carrera_id');

        $this->assertSame($sistemas->id, $estudiante->fresh()->carrera_id);
        $this->assertDatabaseHas('proyectos_titulacion', ['id' => $proyecto->id]);
    }

    public function test_project_searches_only_people_assigned_to_the_selected_career(): void
    {
        $sistemas = Carrera::create(['nombre' => 'Sistemas', 'codigo' => 'SIS', 'activo' => true]);
        $contabilidad = Carrera::create(['nombre' => 'Contabilidad', 'codigo' => 'CON', 'activo' => true]);
        $gestor = User::factory()->create(['rol' => 'gestor', 'activo' => true]);

        $estudianteSistemas = Estudiante::create(['codigo' => 'SIS-01', 'nombre' => 'Estudiante Sistemas', 'carrera_id' => $sistemas->id]);
        Estudiante::create(['codigo' => 'CON-01', 'nombre' => 'Estudiante Contabilidad', 'carrera_id' => $contabilidad->id]);
        $docenteMulticarrera = Docente::create(['codigo' => 'DOC-01', 'nombre' => 'Tutor Multicarrera']);
        $docenteMulticarrera->carreras()->sync([$sistemas->id, $contabilidad->id]);
        $docenteContabilidad = Docente::create(['codigo' => 'DOC-02', 'nombre' => 'Tutor Contabilidad']);
        $docenteContabilidad->carreras()->sync([$contabilidad->id]);

        $this->actingAs($gestor)->getJson(route('proyectos.estudiantes.buscar', ['carrera_id' => $sistemas->id, 'q' => 'Estudiante']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $estudianteSistemas->id);

        $this->actingAs($gestor)->getJson(route('proyectos.docentes.buscar', ['carrera_id' => $sistemas->id, 'q' => 'Tutor']))
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $docenteMulticarrera->id);

        $this->actingAs($gestor)->from(route('proyectos.create'))->post(route('proyectos.store'), [
            'titulo' => 'Proyecto con tutor incompatible',
            'modalidad' => 'proyecto_grado',
            'carrera_id' => $sistemas->id,
            'estudiante_id' => $estudianteSistemas->id,
            'tutor_id' => $docenteContabilidad->id,
            'anio' => 2026,
            'documento' => UploadedFile::fake()->create('proyecto.pdf', 20, 'application/pdf'),
        ])->assertRedirect(route('proyectos.create'))->assertSessionHasErrors('tutor_id');
    }

    public function test_a_student_with_an_existing_project_is_hidden_and_cannot_be_assigned_again(): void
    {
        $carrera = Carrera::create(['nombre' => 'Sistemas', 'codigo' => 'SIS', 'activo' => true]);
        $estudiante = Estudiante::create([
            'codigo' => 'EST-REPETIDO', 'nombre' => 'Ana Estudiante', 'carrera_id' => $carrera->id, 'activo' => true,
        ]);
        $proyectoExistente = ProyectoTitulacion::create([
            'titulo' => 'Proyecto anterior', 'modalidad' => 'proyecto_grado',
            'estudiante_id' => $estudiante->id, 'anio' => 2025, 'activo' => false,
        ]);
        $gestor = User::factory()->create(['rol' => 'gestor', 'activo' => true]);

        $this->actingAs($gestor)
            ->getJson(route('proyectos.estudiantes.buscar', ['carrera_id' => $carrera->id, 'q' => 'Ana']))
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // En edición, el proyecto actual puede seguir mostrando a su estudiante asignado.
        $this->getJson(route('proyectos.estudiantes.buscar', [
            'carrera_id' => $carrera->id,
            'q' => 'Ana',
            'proyecto_id' => $proyectoExistente->id,
        ]))->assertOk()->assertJsonPath('data.0.id', $estudiante->id);

        $this->from(route('proyectos.create'))->post(route('proyectos.store'), [
            'titulo' => 'Segundo proyecto',
            'modalidad' => 'proyecto_grado',
            'carrera_id' => $carrera->id,
            'estudiante_id' => $estudiante->id,
            'anio' => 2026,
            'documento' => UploadedFile::fake()->create('segundo.pdf', 20, 'application/pdf'),
        ])->assertSessionHasErrors([
            'estudiante_id' => 'Este estudiante ya tiene un proyecto registrado. Selecciona otro estudiante.',
        ]);

        $this->assertDatabaseCount('proyectos_titulacion', 1);
    }

    public function test_project_can_be_edited_without_replacing_its_current_student(): void
    {
        $carrera = Carrera::create(['nombre' => 'Sistemas', 'codigo' => 'SIS', 'activo' => true]);
        $estudiante = Estudiante::create([
            'codigo' => 'EST-EDITAR', 'nombre' => 'Estudiante actual', 'carrera_id' => $carrera->id, 'activo' => true,
        ]);
        $proyecto = ProyectoTitulacion::create([
            'titulo' => 'Proyecto inicial', 'modalidad' => 'proyecto_grado',
            'estudiante_id' => $estudiante->id, 'anio' => 2026,
        ]);
        $gestor = User::factory()->create(['rol' => 'gestor', 'activo' => true]);

        $this->actingAs($gestor)->put(route('proyectos.update', $proyecto), [
            'titulo' => 'Proyecto actualizado',
            'modalidad' => 'proyecto_grado',
            'carrera_id' => $carrera->id,
            'estudiante_id' => $estudiante->id,
            'anio' => 2026,
        ])->assertRedirect(route('proyectos.index'));

        $this->assertDatabaseHas('proyectos_titulacion', [
            'id' => $proyecto->id,
            'titulo' => 'Proyecto actualizado',
            'estudiante_id' => $estudiante->id,
        ]);
    }
}
