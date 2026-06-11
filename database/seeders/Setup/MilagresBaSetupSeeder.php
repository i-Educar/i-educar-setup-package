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
use App\Models\LegacyValueRoundingTable;
use iEducar\Packages\BuritiSetup\MilagresBa\MilagresBaMunicipalData;
use iEducar\Packages\BuritiSetup\MilagresBa\MilagresBaSchoolCsvSynchronizer;
use iEducar\Packages\BuritiSetup\Shared\MunicipalSetupSupport;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Setup municipal Milagres/BA: identidade (SMEC), regra mista (média 5,0 + conceitos IC/EC/C),
 * parecer descritivo por trimestre (geral), sem recuperação paralela por etapa (recuperação no fim do ano),
 * 3 trimestres com calendário municipal, escolas via CSV.
 *
 * Execução: `php artisan ieducar:setup milagres-ba`.
 */
class MilagresBaSetupSeeder extends Seeder
{
    use MunicipalSetupSupport;

    private const USUARIO_CAD = 1;

    /** @see \RegraAvaliacao_Model_Nota_TipoValor::NUMERICACONCEITUAL */
    private const TIPO_NOTA_MISTA = 3;

    /** @see \RegraAvaliacao_Model_TipoProgressao::NAO_CONTINUADA_MEDIA_PRESENCA */
    private const TIPO_PROGRESSAO_MEDIA_E_PRESENCA = 2;

    /** @see \RegraAvaliacao_Model_TipoPresenca::GERAL */
    private const TIPO_PRESENCA_GERAL = 1;

    /** @see \RegraAvaliacao_Model_TipoParecerDescritivo::ETAPA_GERAL */
    private const PARECER_DESCRITIVO_ETAPA_GERAL = 3;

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
            $tabelaConceitosId = $this->garantirTabelaConceitosMilagres($id);
            $this->aplicarRegraAvaliacaoMista($id, $tabelaConceitosId);
            $this->garantirModuloTrimestre($id);
        }

        $instituicaoAlvoCsv = (int) $instituicoes->first();
        (new MilagresBaSchoolCsvSynchronizer($this->command))->sync($instituicaoAlvoCsv);

        $this->runMunicipalStandardPostEscolasPipeline(withMunicipalAeeGeral: true);

        $this->aplicarDatasTrimestresCalendarioMunicipal($instituicoes->map(fn ($v) => (int) $v)->values()->all());

        $this->call(MilagresBaSmeApoioUsersSeeder::class);

        $this->command?->info('Setup municipal Milagres/BA concluído (CSV escolas, identidade, regra mista, trimestre, calendário e SME Apoio).');
    }

    private function aplicarIdentidadeInstituicao(int $codInstituicao): void
    {
        $linha1 = sprintf(
            '%s — %s/%s | Prefeito(a): %s | Secretário(a) de Educação: %s (%s)',
            MilagresBaMunicipalData::NOME_INSTITUICAO,
            MilagresBaMunicipalData::CIDADE,
            MilagresBaMunicipalData::UF,
            MilagresBaMunicipalData::NOME_PREFEITO,
            MilagresBaMunicipalData::NOME_SECRETARIA_EDUCACAO,
            MilagresBaMunicipalData::ATO_SECRETARIA
        );

        $footer = $linha1."\n\n".trim(MilagresBaMunicipalData::TEXTO_NORMAS_PEDAGOGICAS);

        LegacyInstitution::query()->where('cod_instituicao', $codInstituicao)->update([
            'nm_instituicao' => MilagresBaMunicipalData::NOME_INSTITUICAO,
            'orgao_regional' => MilagresBaMunicipalData::ORGAO_REGIONAL,
            'cidade' => MilagresBaMunicipalData::CIDADE,
            'ref_sigla_uf' => MilagresBaMunicipalData::UF,
            'cep' => MilagresBaMunicipalData::CEP,
            'nm_responsavel' => MilagresBaMunicipalData::NOME_SECRETARIA_EDUCACAO,
        ]);

        $cfg = LegacyGeneralConfiguration::query()->where('ref_cod_instituicao', $codInstituicao)->first();
        if ($cfg) {
            $cfg->update([
                'ieducar_entity_name' => MilagresBaMunicipalData::NOME_INSTITUICAO,
                'ieducar_internal_footer' => $footer,
            ]);

            return;
        }

        LegacyGeneralConfiguration::query()->create([
            'ref_cod_instituicao' => $codInstituicao,
            'ieducar_entity_name' => MilagresBaMunicipalData::NOME_INSTITUICAO,
            'ieducar_internal_footer' => $footer,
        ]);
    }

    /**
     * Escala conceitual IC / EC / C (faixas 0–10), alinhada à rede municipal.
     *
     * @return int id da tabela de arredondamento conceitual
     */
    private function garantirTabelaConceitosMilagres(int $instituicaoId): int
    {
        $tabela = LegacyRoundingTable::query()->firstOrCreate(
            [
                'instituicao_id' => $instituicaoId,
                'nome' => MilagresBaMunicipalData::NOME_TABELA_CONCEITOS,
            ],
            [
                'tipo_nota' => 2,
            ]
        );
        $tabela->update(['tipo_nota' => 2]);

        $conceitos = [
            ['nome' => 'IC', 'descricao' => 'Iniciando a Construção (0% a 33%)', 'min' => 0.0, 'max' => 3.333],
            ['nome' => 'EC', 'descricao' => 'Em Construção (34% a 66%)', 'min' => 3.334, 'max' => 6.666],
            ['nome' => 'C', 'descricao' => 'Construído (67% a 100%)', 'min' => 6.667, 'max' => 10.0],
        ];

        foreach ($conceitos as $row) {
            LegacyValueRoundingTable::query()->firstOrCreate(
                [
                    'tabela_arredondamento_id' => $tabela->id,
                    'nome' => $row['nome'],
                ],
                [
                    'descricao' => $row['descricao'],
                    'valor_minimo' => $row['min'],
                    'valor_maximo' => $row['max'],
                ]
            );
        }

        return (int) $tabela->id;
    }

    /**
     * Regra mista com parecer descritivo por etapa (geral) e recuperação paralela desligada (recuperação no fim do ano).
     */
    private function aplicarRegraAvaliacaoMista(int $instituicaoId, int $tabelaConceitosId): void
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
            'nome' => MilagresBaMunicipalData::NOME_REGRA_AVALIACAO,
            'tipo_nota' => self::TIPO_NOTA_MISTA,
            'tipo_progressao' => self::TIPO_PROGRESSAO_MEDIA_E_PRESENCA,
            'tipo_presenca' => self::TIPO_PRESENCA_GERAL,
            'tabela_arredondamento_id' => $tabelaNumericaId,
            'tabela_arredondamento_id_conceitual' => $tabelaConceitosId,
            'media' => MilagresBaMunicipalData::MEDIA_APROVACAO,
            'porcentagem_presenca' => MilagresBaMunicipalData::FREQUENCIA_MINIMA_PERCENTUAL,
            'parecer_descritivo' => self::PARECER_DESCRITIVO_ETAPA_GERAL,
            'media_recuperacao' => MilagresBaMunicipalData::MEDIA_APROVACAO,
            'tipo_recuperacao_paralela' => LegacyEvaluationRule::PARALLEL_REMEDIAL_NONE,
            'tipo_calculo_recuperacao_paralela' => LegacyEvaluationRule::PARALLEL_REMEDIAL_AVERAGE_SCORE,
            'media_recuperacao_paralela' => MilagresBaMunicipalData::MEDIA_APROVACAO,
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
                'descricao' => 'Períodos avaliativos trimestrais (rede municipal Milagres/BA).',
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
        $ano = MilagresBaMunicipalData::ANO_TRIMESTRES;
        $periodos = MilagresBaMunicipalData::periodosTrimestres();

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
