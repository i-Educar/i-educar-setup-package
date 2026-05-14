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
use iEducar\Packages\BuritiSetup\MunizFerreiraBa\MunizFerreiraBaMunicipalData;
use iEducar\Packages\BuritiSetup\MunizFerreiraBa\MunizFerreiraBaSchoolCsvSynchronizer;
use iEducar\Packages\BuritiSetup\Shared\MunicipalSetupSupport;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Setup municipal Muniz Ferreira/BA: identidade SME, regra numérica 6,0 com progressão continuada,
 * parecer descritivo por trimestre (geral), recuperação concentrada no fim do ano, 3 trimestres,
 * CSV `munizferreira-BA.csv`, usuários SME Apoio e pipeline municipal.
 *
 * Execução: `php artisan ieducar:setup muniz-ferreira-ba`.
 *
 * Instituição alvo: `IEDUCAR_SETUP_INSTITUICAO_ID` no .env, ou a de menor `cod_instituicao` (com aviso se houver várias).
 * Pode ser executado várias vezes: atualiza identidade, configurações gerais e corrige `orgao_regional` inválido para a UF.
 */
class MunizFerreiraBaSetupSeeder extends Seeder
{
    use MunicipalSetupSupport;

    private const USUARIO_CAD = 1;

    /** @see \RegraAvaliacao_Model_Nota_TipoValor::NUMERICA */
    private const TIPO_NOTA_NUMERICA = 1;

    /** @see \RegraAvaliacao_Model_TipoProgressao::CONTINUADA */
    private const TIPO_PROGRESSAO_CONTINUADA = 1;

    /** @see \RegraAvaliacao_Model_TipoPresenca::GERAL (frequência / assiduidade unificada) */
    private const TIPO_PRESENCA_GERAL = 1;

    /** @see \RegraAvaliacao_Model_TipoParecerDescritivo::ETAPA_GERAL */
    private const PARECER_DESCRITIVO_ETAPA_GERAL = 3;

    public function run(): void
    {
        $instituicoes = $this->instituicoesAlvo();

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
        (new MunizFerreiraBaSchoolCsvSynchronizer($this->command))->sync($instituicaoAlvoCsv);

        $this->runMunicipalStandardPostEscolasPipeline(withMunicipalAeeGeral: true);

        $this->aplicarDatasTrimestresCalendarioMunicipal($instituicoes->map(fn ($v) => (int) $v)->values()->all());

        $this->call(MunizFerreiraBaSmeApoioUsersSeeder::class);

        $this->command?->info('Setup municipal Muniz Ferreira/BA concluído (identidade, regra 6,0, trimestres, CSV, AEE e usuários SME Apoio).');
    }

    /**
     * @return Collection<int, int>
     */
    private function instituicoesAlvo(): Collection
    {
        $envId = env('IEDUCAR_SETUP_INSTITUICAO_ID');
        if ($envId !== null && $envId !== '') {
            return collect([(int) $envId]);
        }

        $primeiroId = LegacyInstitution::query()->orderBy('cod_instituicao')->value('cod_instituicao');
        if ($primeiroId === null) {
            return collect();
        }

        $id = (int) $primeiroId;
        $total = (int) LegacyInstitution::query()->count();
        if ($total > 1) {
            $this->command?->warn(
                "Foram encontradas {$total} instituições. Este setup altera apenas cod_instituicao={$id} (menor código). ".
                'Defina IEDUCAR_SETUP_INSTITUICAO_ID no .env para outra instituição.'
            );
        }

        return collect([$id]);
    }

    /**
     * Valores fora da tabela Educacenso quebram o select "Código do órgão regional" em educar_instituicao_cad.
     */
    private function limparOrgaoRegionalInvalidoParaUf(int $codInstituicao): void
    {
        DB::table('pmieducar.instituicao')
            ->where('cod_instituicao', $codInstituicao)
            ->whereNotNull('orgao_regional')
            ->whereRaw(
                'orgao_regional NOT IN (SELECT codigo FROM modules.educacenso_orgao_regional WHERE sigla_uf = ?)',
                [MunizFerreiraBaMunicipalData::UF]
            )
            ->update(['orgao_regional' => null]);
    }

    private function aplicarIdentidadeInstituicao(int $codInstituicao): void
    {
        $this->limparOrgaoRegionalInvalidoParaUf($codInstituicao);

        $linha1 = sprintf(
            '%s — %s/%s | Prefeito(a): %s | Secretário(a) de Educação: %s (%s)',
            MunizFerreiraBaMunicipalData::NOME_INSTITUICAO,
            MunizFerreiraBaMunicipalData::CIDADE,
            MunizFerreiraBaMunicipalData::UF,
            MunizFerreiraBaMunicipalData::NOME_PREFEITO,
            MunizFerreiraBaMunicipalData::NOME_SECRETARIA_EDUCACAO,
            MunizFerreiraBaMunicipalData::ATO_SECRETARIA
        );

        $footer = $linha1."\n\n".trim(MunizFerreiraBaMunicipalData::TEXTO_NORMAS_PEDAGOGICAS);

        $instituicao = [
            'nm_instituicao' => MunizFerreiraBaMunicipalData::NOME_INSTITUICAO,
            'cidade' => MunizFerreiraBaMunicipalData::CIDADE,
            'ref_sigla_uf' => MunizFerreiraBaMunicipalData::UF,
            'cep' => MunizFerreiraBaMunicipalData::CEP,
            'nm_responsavel' => MunizFerreiraBaMunicipalData::NOME_SECRETARIA_EDUCACAO,
        ];

        $codOrgao = MunizFerreiraBaMunicipalData::ORGAO_REGIONAL_EDUCACENSO;
        if ($codOrgao !== null && $codOrgao !== '') {
            $instituicao['orgao_regional'] = $codOrgao;
        }

        LegacyInstitution::query()->where('cod_instituicao', $codInstituicao)->update($instituicao);

        LegacyGeneralConfiguration::query()->updateOrCreate(
            ['ref_cod_instituicao' => $codInstituicao],
            [
                'ieducar_entity_name' => MunizFerreiraBaMunicipalData::NOME_INSTITUICAO,
                'ieducar_internal_footer' => $footer,
            ]
        );
    }

    /**
     * Ajusta a regra de avaliação padrão da instituição: nota numérica, média 6,0, progressão continuada,
     * presença geral, parecer descritivo por trimestre (geral) e recuperação concentrada no fim do ano.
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
            'nome' => MunizFerreiraBaMunicipalData::NOME_REGRA_AVALIACAO,
            'tipo_nota' => self::TIPO_NOTA_NUMERICA,
            'tipo_progressao' => self::TIPO_PROGRESSAO_CONTINUADA,
            'tipo_presenca' => self::TIPO_PRESENCA_GERAL,
            'tabela_arredondamento_id' => $tabelaNumericaId,
            'tabela_arredondamento_id_conceitual' => null,
            'disciplinas_aglutinadas' => null,
            'media' => MunizFerreiraBaMunicipalData::MEDIA_APROVACAO,
            'porcentagem_presenca' => MunizFerreiraBaMunicipalData::FREQUENCIA_MINIMA_PERCENTUAL,
            'parecer_descritivo' => self::PARECER_DESCRITIVO_ETAPA_GERAL,
            'media_recuperacao' => MunizFerreiraBaMunicipalData::MEDIA_APROVACAO,
            'tipo_recuperacao_paralela' => LegacyEvaluationRule::PARALLEL_REMEDIAL_NONE,
            'tipo_calculo_recuperacao_paralela' => LegacyEvaluationRule::PARALLEL_REMEDIAL_AVERAGE_SCORE,
            'media_recuperacao_paralela' => MunizFerreiraBaMunicipalData::MEDIA_APROVACAO,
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
                'descricao' => 'Períodos avaliativos trimestrais (rede municipal Muniz Ferreira/BA).',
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
        $ano = MunizFerreiraBaMunicipalData::ANO_TRIMESTRES;
        $periodos = MunizFerreiraBaMunicipalData::periodosTrimestres();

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
