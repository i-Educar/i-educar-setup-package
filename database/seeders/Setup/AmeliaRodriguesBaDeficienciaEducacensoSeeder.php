<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Database\Seeders\Setup;

use iEducar\Packages\BuritiSetup\Shared\DeficienciaTranstornoEducacensoSynchronizer;
use Illuminate\Database\Seeder;

/**
 * Alinha deficiências e transtornos ao padrão INEP/Educacenso (Amélia Rodrigues e demais redes no mesmo banco).
 *
 * Execução: `php artisan ieducar:setup amelia-rodrigues-ba` ou seeder isolado.
 */
final class AmeliaRodriguesBaDeficienciaEducacensoSeeder extends Seeder
{
    public function run(): void
    {
        (new DeficienciaTranstornoEducacensoSynchronizer($this->command))->sincronizar();
    }
}
