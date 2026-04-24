<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use Database\Seeders\AeeSeeder;
use Illuminate\Database\Seeder;

/**
 * Encapsula o {@see AeeSeeder} do aplicativo para o fluxo municipal do pacote.
 *
 * Cidades que não devem usar o AEE “geral” (ex.: AEE só por escola/CSV) não chamam este seeder.
 */
final class MunicipalAeeGeralSeeder extends Seeder
{
    public function run(): void
    {
        if (! class_exists(AeeSeeder::class)) {
            $this->command?->warn('Database\\Seeders\\AeeSeeder não encontrado; AEE geral ignorado.');

            return;
        }

        $this->call(AeeSeeder::class);
    }
}
