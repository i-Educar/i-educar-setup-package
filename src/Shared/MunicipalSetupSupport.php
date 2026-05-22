<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use Database\Seeders\CalendarioEscolarSeeder;
use Database\Seeders\ConfiguracaoEscolarSeeder;
use Database\Seeders\PerfisUsuariosMunicipioSeeder;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Passos comuns após sincronizar escolas (CSV ou seeder próprio): configuração escolar,
 * perfis municipais, AEE geral opcional, cadastro comum (infantil + metadados + sequência) e calendário escolar.
 *
 * @mixin Seeder
 */
trait MunicipalSetupSupport
{
    /**
     * @param  bool  $withMunicipalAeeGeral  false quando o município usa apenas AEE escopado (ex.: por CSV).
     * @param  bool  $aplicarEducacaoInfantil  false para pular reconfiguração da infantil (padrão vem de {@see IeducarSetupContext}).
     * @param  array<int>|null  $instituicaoIds  null = instituições alvo do setup (env ou todas).
     * @param  int|null  $anoLetivoEducacaoInfantil  ano de referência para vínculos escola/série (null = ano corrente).
     */
    protected function runMunicipalStandardPostEscolasPipeline(
        bool $withMunicipalAeeGeral = true,
        bool $aplicarEducacaoInfantil = true,
        ?array $instituicaoIds = null,
        ?int $anoLetivoEducacaoInfantil = null,
    ): void {
        // Perfis municipais (SME Apoio, Secretaria, etc.) + permissões de turma/matrícula/enturmação.
        $this->call(ConfiguracaoEscolarSeeder::class);
        $this->call(PerfisUsuariosMunicipioSeeder::class);

        if ($withMunicipalAeeGeral) {
            $this->call(MunicipalAeeGeralSeeder::class);
        }

        (new SetupCadastroComumService($this->command, $this))->aplicar(
            instituicaoIds: $instituicaoIds,
            anoLetivo: $anoLetivoEducacaoInfantil,
            aplicarInfantil: $aplicarEducacaoInfantil,
        );

        $this->call(CalendarioEscolarSeeder::class);
    }

    /**
     * Aplica o padrão de Educação Infantil (`ieducar:setup --infantil=…`): séries, sequência e vínculos — sem turmas.
     *
     * @param  array<int>|null  $instituicaoIds
     */
    protected function runEducacaoInfantilConformePadraoSetup(?array $instituicaoIds = null, ?int $anoLetivo = null): void
    {
        $ids = $instituicaoIds ?? $this->resolveInstituicoesAlvoSetup()->all();

        (new EducacaoInfantilConfigurator(
            padrao: IeducarSetupContext::educacaoInfantilPadrao(),
            artisan: $this->command,
            anoCalendario: $anoLetivo,
        ))->aplicar($ids);
    }

    /**
     * @return Collection<int, int>
     */
    protected function resolveInstituicoesAlvoSetup(): Collection
    {
        return collect(EducacaoInfantilInstituicaoResolver::ids());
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
