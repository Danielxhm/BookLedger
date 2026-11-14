<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use RuntimeException;

class ScrapedBooksSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $exitCode = $this->command
            ? $this->command->call('libros:import-scraped')
            : Artisan::call('libros:import-scraped');

        if ($exitCode !== 0) {
            throw new RuntimeException('No se pudo importar el catálogo de libros (libros:import-scraped falló).');
        }
    }
}
