<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Database\Seeders\Setup;

use App\Models\LegacyAcademicYearStage;
use App\Models\LegacyEvaluationRule;
use App\Models\LegacyGeneralConfiguration;
use App\Models\LegacyInstitution;
use App\Models\LegacyRoundingTable;
use App\Models\LegacySchool;
use App\Models\LegacySchoolAcademicYear;
use App\Models\LegacyStageType;
use iEducar\Packages\BuritiSetup\AmeliaRodriguesBa\AmeliaRodriguesBaMunicipalData;
use iEducar\Packages\BuritiSetup\AmeliaRodriguesBa\AmeliaRodriguesBaSchoolCsvSynchronizer;
use iEducar\Packages\BuritiSetup\Shared\MunicipalSetupSupport;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Setup municipal Amélia Rodrigues/BA: identidade (Secretaria Municipal), regra quantitativa (média 5,0),
 * 3 trimestres/unidades letivas (datas 2026), escolas via CSV e pipeline padrão municipal.
 *
 * Execução: `php artisan ieducar:setup amelia-rodrigues-ba`.
 */
class AmeliaRodriguesBaSetupSeeder extends Seeder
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
        (new AmeliaRodriguesBaSchoolCsvSynchronizer($this->command))->sync($instituicaoAlvoCsv);

        // AEE via preparação pedagógica (vínculos sem turmas); não usar AeeSeeder geral aqui.
        $this->runMunicipalStandardPostEscolasPipeline(withMunicipalAeeGeral: false);

        $this->aplicarDatasTrimestresCalendarioMunicipal($instituicoes->map(fn ($v) => (int) $v)->values()->all());

        $this->call(AmeliaRodriguesBaPreparacaoPedagogicaSeeder::class);

        $this->call(AmeliaRodriguesBaContinuidadeLetivaSeeder::class);

        $this->call(AmeliaRodriguesBaDeficienciaEducacensoSeeder::class);
        $this->call(AmeliaRodriguesBaAtividadesComplementaresFundamentalSeeder::class);

        $this->call(AmeliaRodriguesBaSmeApoioUsersSeeder::class);
        $this->call(AmeliaRodriguesBaSecretariaEscolarUsersSeeder::class);

        $this->command?->info('Setup municipal Amélia Rodrigues/BA concluído (CSV, identidade, regra, trimestre, preparação AEE/AC, continuidade, deficiências INEP, SME Apoio, secretaria escolar).');
    }

    private function aplicarIdentidadeInstituicao(int $codInstituicao): void
    {
        $linha1 = sprintf(
            'Secretaria Municipal de Educação — %s/%s | Prefeito(a): %s | Secretário(a) de Educação: %s (%s)',
            AmeliaRodriguesBaMunicipalData::CIDADE,
            AmeliaRodriguesBaMunicipalData::UF,
            AmeliaRodriguesBaMunicipalData::NOME_PREFEITO,
            AmeliaRodriguesBaMunicipalData::NOME_SECRETARIA_EDUCACAO,
            AmeliaRodriguesBaMunicipalData::ATO_SECRETARIA
        );

        $footer = $linha1."\n\n".trim(AmeliaRodriguesBaMunicipalData::TEXTO_ESTRUTURA_PEDAGOGICA);

        LegacyInstitution::query()->where('cod_instituicao', $codInstituicao)->update([
            'nm_instituicao' => AmeliaRodriguesBaMunicipalData::NOME_INSTITUICAO,
            'orgao_regional' => AmeliaRodriguesBaMunicipalData::ORGAO_REGIONAL,
            'cidade' => AmeliaRodriguesBaMunicipalData::CIDADE,
            'ref_sigla_uf' => AmeliaRodriguesBaMunicipalData::UF,
            'cep' => AmeliaRodriguesBaMunicipalData::CEP,
            'nm_responsavel' => AmeliaRodriguesBaMunicipalData::NOME_SECRETARIA_EDUCACAO,
        ]);

        $cfg = LegacyGeneralConfiguration::query()->where('ref_cod_instituicao', $codInstituicao)->first();
        if ($cfg) {
            $cfg->update([
                'ieducar_entity_name' => AmeliaRodriguesBaMunicipalData::NOME_INSTITUICAO,
                'ieducar_internal_footer' => $footer,
            ]);

            return;
        }

        LegacyGeneralConfiguration::query()->create([
            'ref_cod_instituicao' => $codInstituicao,
            'ieducar_entity_name' => AmeliaRodriguesBaMunicipalData::NOME_INSTITUICAO,
            'ieducar_internal_footer' => $footer,
        ]);
    }

    /**
     * Quantitativa (rede geral): média mínima 5,0; recuperação por etapa e recuperação paralela alinhada à média.
     * Normas qualitativas da Educação Infantil constam no rodapé institucional.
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
            'nome' => AmeliaRodriguesBaMunicipalData::NOME_REGRA_AVALIACAO,
            'tipo_nota' => self::TIPO_NOTA_NUMERICA,
            'tipo_progressao' => self::TIPO_PROGRESSAO_MEDIA_E_PRESENCA,
            'tipo_presenca' => self::TIPO_PRESENCA_GERAL,
            'tabela_arredondamento_id' => $tabelaNumericaId,
            'tabela_arredondamento_id_conceitual' => null,
            'disciplinas_aglutinadas' => null,
            'media' => AmeliaRodriguesBaMunicipalData::MEDIA_APROVACAO,
            'porcentagem_presenca' => 75.0,
            'parecer_descritivo' => 0,
            'media_recuperacao' => AmeliaRodriguesBaMunicipalData::MEDIA_APROVACAO,
            'tipo_recuperacao_paralela' => LegacyEvaluationRule::PARALLEL_REMEDIAL_PER_STAGE,
            'tipo_calculo_recuperacao_paralela' => LegacyEvaluationRule::PARALLEL_REMEDIAL_AVERAGE_SCORE,
            'media_recuperacao_paralela' => AmeliaRodriguesBaMunicipalData::MEDIA_APROVACAO,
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
                'descricao' => 'Períodos avaliativos em 3 unidades letivas (rede municipal Amélia Rodrigues/BA).',
                'ativo' => 1,
            ]
        );

        LegacyStageType::query()
            ->where('ref_cod_instituicao', $instituicaoId)
            ->where('nm_tipo', 'Trimestre')
            ->where('num_etapas', 3)
            ->update(['ativo' => 1]);
    }

    /**
     * @param  array<int>  $codInstituicoes
     */
    private function aplicarDatasTrimestresCalendarioMunicipal(array $codInstituicoes): void
    {
        $ano = AmeliaRodriguesBaMunicipalData::ANO_TRIMESTRES;
        $periodos = AmeliaRodriguesBaMunicipalData::periodosTrimestres();

        foreach ($codInstituicoes as $instituicaoId) {
            $modulo = LegacyStageType::query()
                ->where('ref_cod_instituicao', $instituicaoId)
                ->where('nm_tipo', 'Trimestre')
                ->where('num_etapas', 3)
                ->where('ativo', 1)
                ->first();

            if ($modulo === null) {
                $this->command?->warn("Instituição {$instituicaoId}: módulo Trimestre (3 etapas) não encontrado; datas municipais não aplicadas.");

                continue;
            }

            $escolas = LegacySchool::query()
                ->where('ref_cod_instituicao', $instituicaoId)
                ->where('ativo', 1)
                ->get(['cod_escola']);

            foreach ($escolas as $escola) {
                LegacySchoolAcademicYear::query()->firstOrCreate(
                    [
                        'ref_cod_escola' => (int) $escola->cod_escola,
                        'ano' => $ano,
                    ],
                    [
                        'ref_usuario_cad' => self::USUARIO_CAD,
                        'andamento' => LegacySchoolAcademicYear::IN_PROGRESS,
                        'ativo' => 1,
                    ]
                );

                $ealPk = $this->escolaAnoLetivoPk((int) $escola->cod_escola, $ano);
                if ($ealPk === null) {
                    $this->command?->warn(sprintf(
                        'Escola cod_escola=%s, ano %d: escola_ano_letivo sem `id`; trimestres municipais não aplicados (migrations / ConfiguracaoEscolarSeeder).',
                        $escola->cod_escola,
                        $ano
                    ));

                    continue;
                }

                foreach ($periodos as $p) {
                    LegacyAcademicYearStage::query()->updateOrCreate(
                        [
                            'ref_ano' => $ano,
                            'ref_ref_cod_escola' => (int) $escola->cod_escola,
                            'sequencial' => (int) $p['seq'],
                            'ref_cod_modulo' => (int) $modulo->cod_modulo,
                        ],
                        [
                            'data_inicio' => $p['start'],
                            'data_fim' => $p['end'],
                            'dias_letivos' => (int) $p['days'],
                            'escola_ano_letivo_id' => $ealPk,
                        ]
                    );
                }
            }
        }
    }
}
