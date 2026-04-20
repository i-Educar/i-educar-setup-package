<?php

namespace iEducar\Packages\BuritiSetup\Database\Seeders\Setup;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Log;

/**
 * Complementos de setup para Porto Alegre/RS.
 * Expandir com seeders, configs ou dados municipais conforme necessário.
 */
class PortoAlegreRsSetupSeeder extends Seeder
{
    public function run(): void
    {
        Log::channel('daily')->info('ieducar:setup [porto-alegre-rs] — rotina municipal executada (stub).');
    }
}
