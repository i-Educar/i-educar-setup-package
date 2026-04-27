<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use Database\Seeders\CalendarioEscolarSeeder;
use Database\Seeders\ConfiguracaoEscolarSeeder;
use Database\Seeders\PerfisUsuariosMunicipioSeeder;
use Illuminate\Database\Seeder;

/**
 * Passos comuns após sincronizar escolas (CSV ou seeder próprio): configuração escolar,
 * perfis municipais, AEE geral opcional e calendário escolar.
 *
 * @mixin Seeder
 */
trait MunicipalSetupSupport
{
    /**
     * @param  bool  $withMunicipalAeeGeral  false quando o município usa apenas AEE escopado (ex.: por CSV).
     */
    protected function runMunicipalStandardPostEscolasPipeline(bool $withMunicipalAeeGeral = true): void
    {
        $this->call(ConfiguracaoEscolarSeeder::class);
        $this->call(PerfisUsuariosMunicipioSeeder::class);

        if ($withMunicipalAeeGeral) {
            $this->call(MunicipalAeeGeralSeeder::class);
        }

        // Após o AEE (quando aplicável), garante a sequência correta de anos/séries para enturmação (infantil/fundamental).
        $this->call(GerarSequenciaEnturmacaoCursosSeeder::class);

        $this->call(CalendarioEscolarSeeder::class);
    }
}
