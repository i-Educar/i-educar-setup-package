<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use Database\Seeders\CalendarioEscolarSeeder;
use Database\Seeders\ConfiguracaoEscolarSeeder;
use Database\Seeders\PerfisUsuariosMunicipioSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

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

    /**
     * PK numérica `pmieducar.escola_ano_letivo.id`, obrigatória em `pmieducar.ano_letivo_modulo.escola_ano_letivo_id`
     * após migrations recentes. Não usar `LegacySchoolAcademicYear::getKey()` para este fim.
     */
    protected function escolaAnoLetivoPk(int $codEscola, int $ano): ?int
    {
        $id = DB::table('pmieducar.escola_ano_letivo')
            ->where('ref_cod_escola', $codEscola)
            ->where('ano', $ano)
            ->value('id');

        return $id !== null ? (int) $id : null;
    }
}
