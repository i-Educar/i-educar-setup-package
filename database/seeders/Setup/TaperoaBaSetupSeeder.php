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
use App\Models\LegacySchoolClass;
use App\Models\LegacySchoolClassStage;
use App\Models\LegacyStageType;
use App\Models\LegacyValueRoundingTable;
use iEducar\Packages\BuritiSetup\Shared\MunicipalSetupSupport;
use iEducar\Packages\BuritiSetup\TaperoaBa\TaperoaBaMunicipalData;
use iEducar\Packages\BuritiSetup\TaperoaBa\TaperoaBaSchoolCsvSynchronizer;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Setup municipal Taperoá/BA: identidade (SME), regra mista (conceitos 1º–2º + numérica 5,0),
 * 3 unidades letivas, escolas via CSV, infantil Berçário + G1–G5 (padrão setup) e pipeline municipal.
 *
 * Execução: `php artisan ieducar:setup taperoa-ba`.
 */
class TaperoaBaSetupSeeder extends Seeder
{
    use MunicipalSetupSupport;

    private const USUARIO_CAD = 1;

    /** @see \RegraAvaliacao_Model_Nota_TipoValor::NUMERICACONCEITUAL */
    private const TIPO_NOTA_MISTA = 3;

    /** @see \RegraAvaliacao_Model_TipoProgressao::NAO_CONTINUADA_MEDIA_PRESENCA */
    private const TIPO_PROGRESSAO_MEDIA_E_PRESENCA = 2;

    /** @see \RegraAvaliacao_Model_TipoPresenca::GERAL */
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
            $tabelaConceitosId = $this->garantirTabelaConceitosTaperoa($id);
            $this->aplicarRegraAvaliacaoMista($id, $tabelaConceitosId);
            $this->garantirModuloTrimestre($id);
        }

        $instituicaoAlvoCsv = (int) $instituicoes->first();
        (new TaperoaBaSchoolCsvSynchronizer($this->command))->sync($instituicaoAlvoCsv);

        $this->runMunicipalStandardPostEscolasPipeline(
            withMunicipalAeeGeral: true,
            anoLetivoEducacaoInfantil: TaperoaBaMunicipalData::ANO_TRIMESTRES,
        );

        $this->aplicarDatasTrimestresCalendarioMunicipal($instituicoes->map(fn ($v) => (int) $v)->values()->all());

        $this->command?->info('Setup municipal Taperoá/BA concluído (CSV escolas, identidade, regra mista, infantil padrão, trimestres e calendário).');
    }

    private function aplicarIdentidadeInstituicao(int $codInstituicao): void
    {
        LegacyInstitution::query()->where('cod_instituicao', $codInstituicao)->update([
            'nm_instituicao' => TaperoaBaMunicipalData::NOME_INSTITUICAO,
            'orgao_regional' => TaperoaBaMunicipalData::ORGAO_REGIONAL,
            'cidade' => TaperoaBaMunicipalData::CIDADE,
            'ref_sigla_uf' => TaperoaBaMunicipalData::UF,
            'cep' => TaperoaBaMunicipalData::CEP,
            'nm_responsavel' => TaperoaBaMunicipalData::NOME_SECRETARIA_EDUCACAO,
        ]);

        $cfg = LegacyGeneralConfiguration::query()->where('ref_cod_instituicao', $codInstituicao)->first();
        if ($cfg) {
            $cfg->update([
                'ieducar_entity_name' => TaperoaBaMunicipalData::NOME_INSTITUICAO,
                'ieducar_internal_footer' => TaperoaBaMunicipalData::rodapeInstitucionalHtml(),
            ]);

            return;
        }

        LegacyGeneralConfiguration::query()->create([
            'ref_cod_instituicao' => $codInstituicao,
            'ieducar_entity_name' => TaperoaBaMunicipalData::NOME_INSTITUICAO,
            'ieducar_internal_footer' => TaperoaBaMunicipalData::rodapeInstitucionalHtml(),
        ]);
    }

    /**
     * Escala conceitual alinhada ao Art. 27 (equivalência nota–objetivos), em faixa 0–10.
     */
    private function garantirTabelaConceitosTaperoa(int $instituicaoId): int
    {
        $tabela = LegacyRoundingTable::query()->firstOrCreate(
            [
                'instituicao_id' => $instituicaoId,
                'nome' => TaperoaBaMunicipalData::NOME_TABELA_CONCEITOS,
            ],
            [
                'tipo_nota' => 2,
            ]
        );
        $tabela->update(['tipo_nota' => 2]);

        $conceitos = [
            ['nome' => 'I', 'descricao' => 'Insuficiente — não atingiu objetivos essenciais (0,0 a 2,0)', 'min' => 0.0, 'max' => 2.0],
            ['nome' => 'AM', 'descricao' => 'Alcance mínimo — parte dos objetivos (2,5 a 4,5)', 'min' => 2.5, 'max' => 4.5],
            ['nome' => 'AE', 'descricao' => 'Atingiu objetivos essenciais (5,0 a 6,5)', 'min' => 5.0, 'max' => 6.5],
            ['nome' => 'AP', 'descricao' => 'Atingiu a maioria dos objetivos (7,0 a 8,5)', 'min' => 7.0, 'max' => 8.5],
            ['nome' => 'AS', 'descricao' => 'Atingiu plenamente todos os objetivos (9,0 a 10,0)', 'min' => 9.0, 'max' => 10.0],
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
     * Regra mista: conceitos (Ed. Infantil e 1º–2º ano) + numérica (média 5,0); recuperação ao fim de cada unidade.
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
            'nome' => TaperoaBaMunicipalData::NOME_REGRA_AVALIACAO,
            'tipo_nota' => self::TIPO_NOTA_MISTA,
            'tipo_progressao' => self::TIPO_PROGRESSAO_MEDIA_E_PRESENCA,
            'tipo_presenca' => self::TIPO_PRESENCA_GERAL,
            'tabela_arredondamento_id' => $tabelaNumericaId,
            'tabela_arredondamento_id_conceitual' => $tabelaConceitosId,
            'media' => TaperoaBaMunicipalData::MEDIA_APROVACAO,
            'porcentagem_presenca' => TaperoaBaMunicipalData::FREQUENCIA_MINIMA_PERCENTUAL,
            'parecer_descritivo' => 0,
            'media_recuperacao' => TaperoaBaMunicipalData::MEDIA_APROVACAO,
            'tipo_recuperacao_paralela' => LegacyEvaluationRule::PARALLEL_REMEDIAL_PER_STAGE,
            'tipo_calculo_recuperacao_paralela' => LegacyEvaluationRule::PARALLEL_REMEDIAL_AVERAGE_SCORE,
            'media_recuperacao_paralela' => TaperoaBaMunicipalData::MEDIA_APROVACAO,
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
                'descricao' => 'Períodos avaliativos trimestrais (rede municipal Taperoá/BA).',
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
        $ano = TaperoaBaMunicipalData::ANO_TRIMESTRES;
        $periodos = TaperoaBaMunicipalData::periodosTrimestres();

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
                        'Escola cod_escola=%s, ano %d: escola_ano_letivo sem `id`; trimestres municipais não aplicados.',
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

                $turmas = LegacySchoolClass::query()
                    ->where('ativo', 1)
                    ->where('ano', $ano)
                    ->where('ref_ref_cod_escola', (int) $escola->cod_escola)
                    ->get(['cod_turma']);

                foreach ($turmas as $turma) {
                    foreach ($periodos as $p) {
                        LegacySchoolClassStage::query()->updateOrCreate(
                            [
                                'ref_cod_turma' => (int) $turma->cod_turma,
                                'ref_cod_modulo' => (int) $modulo->cod_modulo,
                                'sequencial' => (int) $p['seq'],
                            ],
                            [
                                'data_inicio' => $p['start'],
                                'data_fim' => $p['end'],
                                'dias_letivos' => (int) $p['days'],
                            ]
                        );
                    }
                }
            }
        }
    }
}
