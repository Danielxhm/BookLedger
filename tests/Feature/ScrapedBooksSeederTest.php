<?php

namespace Tests\Feature;

use App\Models\Ejemplar;
use App\Models\Libro;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ScrapedBooksSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_db_seed_importa_el_catalogo_desde_el_repositorio_con_portadas(): void
    {
        $jsonPath = database_path('data/scraping/libros_scraping.json');
        $this->assertFileExists($jsonPath);

        $expectedBooks = json_decode(File::get($jsonPath), true);
        $this->assertIsArray($expectedBooks);
        $expectedCount = count($expectedBooks);
        $this->assertGreaterThan(0, $expectedCount);

        $this->seed(DatabaseSeeder::class);

        $this->assertSame($expectedCount, Libro::count());
        $this->assertSame($expectedCount * 3, Ejemplar::count());

        Libro::query()->each(function (Libro $libro): void {
            $this->assertNotNull($libro->portada, "El libro {$libro->Codigo_ISBN} no tiene portada asignada.");
            $this->assertStringStartsWith('portadas/', $libro->portada);
            $this->assertFileExists(storage_path('app/public/' . $libro->portada));
        });

        // Verificar idempotencia al re-ejecutar el comando por defecto
        $this->artisan('libros:import-scraped')->assertSuccessful();
        $this->assertSame($expectedCount, Libro::count());
        $this->assertSame($expectedCount * 3, Ejemplar::count());
    }

    public function test_comando_acepta_ruta_relativa_al_proyecto(): void
    {
        $this->artisan('libros:import-scraped', [
            '--path' => 'database/data/scraping',
            '--copies' => 1,
        ])->assertSuccessful();

        $this->assertGreaterThan(0, Libro::count());
        $this->assertSame(Libro::count(), Ejemplar::count());
    }

    public function test_comando_acepta_ruta_personalizada_y_copia_portadas(): void
    {
        $tempDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bookledger_scraping_' . uniqid();
        $coversDir = $tempDir . DIRECTORY_SEPARATOR . 'portadas';
        $coverFilename = 'test_cover_' . uniqid() . '.jpg';
        $copiedCoverPath = storage_path('app/public/portadas/' . $coverFilename);

        try {
            File::makeDirectory($coversDir, 0755, true);
            File::put($coversDir . DIRECTORY_SEPARATOR . $coverFilename, 'fake-jpg-content');
            File::put($tempDir . DIRECTORY_SEPARATOR . 'libros_scraping.json', json_encode([
                [
                    'isbn' => '9789999999991',
                    'titulo' => 'Libro de prueba portátil',
                    'subtitulo' => 'Edición de prueba',
                    'portada_local_path' => 'portadas/' . $coverFilename,
                    'categoria' => ['categoria_principal' => 'Prueba'],
                    'editorial' => ['nombre' => 'Editorial Prueba', 'pais_origen' => 'El Salvador'],
                    'autor' => ['nombre' => 'Autor Prueba', 'nacionalidad' => 'Salvadoreña'],
                    'ficha_tecnica' => [
                        'numero_paginas' => 120,
                        'ano_primera_publicacion' => 2026,
                        'idiomas_disponibles' => ['Español'],
                    ],
                ],
            ], JSON_UNESCAPED_UNICODE));

            $this->artisan('libros:import-scraped', [
                '--path' => $tempDir,
                '--copies' => 2,
            ])->assertSuccessful();

            $libro = Libro::where('Codigo_ISBN', '9789999999991')->first();
            $this->assertNotNull($libro);
            $this->assertSame('portadas/' . $coverFilename, $libro->portada);
            $this->assertSame(2, Ejemplar::where('Codigo_ISBN', '9789999999991')->count());
            $this->assertFileExists($copiedCoverPath);
        } finally {
            File::deleteDirectory($tempDir);
            if (File::exists($copiedCoverPath)) {
                File::delete($copiedCoverPath);
            }
        }
    }

    public function test_comando_falla_cuando_el_directorio_no_existe(): void
    {
        $this->artisan('libros:import-scraped', [
            '--path' => sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'no_existe_' . uniqid(),
        ])->assertFailed();
    }
}
