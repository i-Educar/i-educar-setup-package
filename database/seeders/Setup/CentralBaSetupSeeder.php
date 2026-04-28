<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Database\Seeders\Setup;

use App\Models\LegacyEvaluationRule;
use App\Models\LegacyGeneralConfiguration;
use App\Models\LegacyInstitution;
use App\Models\LegacyRoundingTable;
use App\Models\LegacyStageType;
use iEducar\Packages\BuritiSetup\CentralBa\CentralBaMunicipalData;
use iEducar\Packages\BuritiSetup\CentralBa\CentralBaSchoolCsvSynchronizer;
use iEducar\Packages\BuritiSetup\Shared\MunicipalSetupSupport;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Setup municipal Central/BA: identidade (PM + Secretaria de Educação), regra quantitativa
 * (média 5,0 + frequência mínima 75%), 3 trimestres com recuperação paralela por etapa e recuperação final,
 * escolas via CSV, perfis (tipos de usuário) e AEE geral.
 *
 * Execução: `php artisan ieducar:setup central-ba`.
 */
class CentralBaSetupSeeder extends Seeder
{
    use MunicipalSetupSupport;

    private const USUARIO_CAD = 1;

    /** @see \RegraAvaliacao_Model_Nota_TipoValor::NUMERICA */
    private const TIPO_NOTA_NUMERICA = 1;

    /** @see \RegraAvaliacao_Model_TipoProgressao::NAO_CONTINUADA_MEDIA_PRESENCA */
    private const TIPO_PROGRESSAO_MEDIA_E_PRESENCA = 2;

    /** @see \RegraAvaliacao_Model_TipoPresenca::GERAL (frequência / assiduidade unificada) */
    private const TIPO_PRESENCA_GERAL = 1;

    public function run(): void
    {
        $envId = env('IEDUCAR_SETUP_INSTITUICAO_ID');
        if ($envId !== null && $envId !== '') {
            $instituicoes = collect([(int) $envId]);
        } else {
            $instituicoes = LegacyInstitution::query()->pluck('cod_instituicao');
        }

        if ($instituicoes->isEmpty()) {
            $this->command?->warn('Nenhuma instituição encontrada. Cadastre a instituição antes do setup municipal.');

            return;
        }

        foreach ($instituicoes as $instituicaoId) {
            $id = (int) $instituicaoId;
            $this->aplicarIdentidadeInstituicao($id);
            $this->aplicarRegraAvaliacaoQuantitativa($id);
            $this->garantirModuloTrimestre($id);
        }

        $instituicaoAlvoCsv = (int) $instituicoes->first();
        (new CentralBaSchoolCsvSynchronizer($this->command))->sync($instituicaoAlvoCsv);

        $this->runMunicipalStandardPostEscolasPipeline(withMunicipalAeeGeral: true);
        $this->call(CentralBaSmeApoioUsersSeeder::class);

        $this->command?->info('Setup municipal Central/BA concluído (CSV, identidade, regra quantitativa, trimestre, perfis, AEE e calendário).');
    }

    private function aplicarIdentidadeInstituicao(int $codInstituicao): void
    {
        $footer = sprintf(
            '%s | %s — %s/%s',
            CentralBaMunicipalData::RODAPE_SECRETARIA,
            CentralBaMunicipalData::NOME_INSTITUICAO,
            CentralBaMunicipalData::CIDADE,
            CentralBaMunicipalData::UF
        );

        LegacyInstitution::query()->where('cod_instituicao', $codInstituicao)->update([
            'nm_instituicao' => CentralBaMunicipalData::NOME_INSTITUICAO,
            'orgao_regional' => CentralBaMunicipalData::ORGAO_REGIONAL,
            'cidade' => CentralBaMunicipalData::CIDADE,
            'ref_sigla_uf' => CentralBaMunicipalData::UF,
            'cep' => CentralBaMunicipalData::CEP,
            'nm_responsavel' => CentralBaMunicipalData::RODAPE_SECRETARIA,
        ]);

        $cfg = LegacyGeneralConfiguration::query()->where('ref_cod_instituicao', $codInstituicao)->first();
        if ($cfg) {
            $cfg->update([
                'ieducar_entity_name' => CentralBaMunicipalData::NOME_INSTITUICAO,
                'ieducar_internal_footer' => $footer,
            ]);
        } else {
            LegacyGeneralConfiguration::query()->create([
                'ref_cod_instituicao' => $codInstituicao,
                'ieducar_entity_name' => CentralBaMunicipalData::NOME_INSTITUICAO,
                'ieducar_internal_footer' => $footer,
            ]);
        }
    }

    /**
     * Quantitativa: média mínima 5,0; frequência mínima 75%; progressão por média e presença;
     * recuperação paralela por trimestre; recuperação final (exame) com média mínima 5,0.
     */
    private function aplicarRegraAvaliacaoQuantitativa(int $instituicaoId): void
    {
        $regra = LegacyEvaluationRule::query()
            ->where('instituicao_id', $instituicaoId)
            ->orderBy('id')
            ->first();

        if ($regra === null) {
            $this->command?->warn("Instituição {$instituicaoId}: nenhuma regra de avaliação encontrada.");

            return;
        }

        $tabelaNumerica = LegacyRoundingTable::query()
            ->where('instituicao_id', $instituicaoId)
            ->where('tipo_nota', 1)
            ->orderBy('id')
            ->first();

        $tabelaNumericaId = $tabelaNumerica?->id ?? $regra->tabela_arredondamento_id;

        $formulaRecuperacaoId = $regra->formula_recuperacao_id
            ?? DB::table('modules.formula_media')
                ->where('instituicao_id', $instituicaoId)
                ->where('id', 2)
                ->value('id');

        $payload = [
            'nome' => CentralBaMunicipalData::NOME_REGRA_AVALIACAO,
            'tipo_nota' => self::TIPO_NOTA_NUMERICA,
            'tipo_progressao' => self::TIPO_PROGRESSAO_MEDIA_E_PRESENCA,
            'tipo_presenca' => self::TIPO_PRESENCA_GERAL,
            'tabela_arredondamento_id' => $tabelaNumericaId,
            'tabela_arredondamento_id_conceitual' => null,
            'disciplinas_aglutinadas' => null,
            'media' => CentralBaMunicipalData::MEDIA_APROVACAO,
            'porcentagem_presenca' => CentralBaMunicipalData::FREQUENCIA_MINIMA_PERCENTUAL,
            'parecer_descritivo' => 0,
            'media_recuperacao' => CentralBaMunicipalData::MEDIA_APROVACAO,
            'tipo_recuperacao_paralela' => LegacyEvaluationRule::PARALLEL_REMEDIAL_PER_STAGE,
            'tipo_calculo_recuperacao_paralela' => LegacyEvaluationRule::PARALLEL_REMEDIAL_AVERAGE_SCORE,
            'media_recuperacao_paralela' => CentralBaMunicipalData::MEDIA_APROVACAO,
            'nota_maxima_geral' => 10,
            'nota_maxima_exame_final' => 10,
            'nota_minima_geral' => 0,
            'qtd_casas_decimais' => 1,
        ];

        if ($formulaRecuperacaoId !== null) {
            $payload['formula_recuperacao_id'] = $formulaRecuperacaoId;
        }

        DB::table('modules.regra_avaliacao')
            ->where('id', $regra->id)
            ->where('instituicao_id', $instituicaoId)
            ->update($payload);
    }

    private function garantirModuloTrimestre(int $instituicaoId): void
    {
        LegacyStageType::query()->firstOrCreate(
            [
                'ref_cod_instituicao' => $instituicaoId,
                'nm_tipo' => 'Trimestre',
                'num_etapas' => 3,
            ],
            [
                'ref_usuario_cad' => self::USUARIO_CAD,
                'data_cadastro' => now(),
                'descricao' => 'Períodos avaliativos trimestrais (rede municipal Central/BA).',
                'ativo' => 1,
            ]
        );

        LegacyStageType::query()
            ->where('ref_cod_instituicao', $instituicaoId)
            ->where('nm_tipo', 'Trimestre')
            ->where('num_etapas', 3)
            ->update(['ativo' => 1]);
    }
}
