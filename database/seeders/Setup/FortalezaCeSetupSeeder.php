<?php

namespace iEducar\Packages\BuritiSetup\Database\Seeders\Setup;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Log;

/**
 * Complementos de setup para Fortaleza/CE.
 * Expandir com seeders, configs ou dados municipais conforme necessário.
 */
class FortalezaCeSetupSeeder extends Seeder
{
    public function run(): void
    {
        Log::channel('daily')->info('ieducar:setup [fortaleza-ce] — rotina municipal executada (stub).');
    }
}
