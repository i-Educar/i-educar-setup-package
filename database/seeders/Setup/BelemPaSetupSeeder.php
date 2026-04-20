<?php

namespace iEducar\Packages\BuritiSetup\Database\Seeders\Setup;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Log;

/**
 * Complementos de setup para Belém/PA.
 * Expandir com seeders, configs ou dados municipais conforme necessário.
 */
class BelemPaSetupSeeder extends Seeder
{
    public function run(): void
    {
        Log::channel('daily')->info('ieducar:setup [belem-pa] — rotina municipal executada (stub).');
    }
}
