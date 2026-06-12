<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\AmeliaRodriguesBa;

use App\Models\LegacyAcademicYearStage;
use App\Models\LegacyEvaluationRule;
use App\Models\LegacyRoundingTable;
use App\Models\LegacySchool;
use App\Models\LegacySchoolAcademicYear;
use App\Models\LegacyStageType;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Regra quantitativa municipal (média 5,0) e calendário de trimestres do ano vigente.
 */
final class AmeliaRodriguesBaRegrasCalendarioService
{
    private const USUARIO_CAD = 1;

    /** @see \RegraAvaliacao_Model_Nota_TipoValor::NUMERICA */
    private const TIPO_NOTA_NUMERICA = 1;

    /** @see \RegraAvaliacao_Model_TipoProgressao::NAO_CONTINUADA_MEDIA_PRESENCA */
    private const TIPO_PROGRESSAO_MEDIA_E_PRESENCA = 2;

    /** @see \RegraAvaliacao_Model_TipoPresenca::GERAL */
    private const TIPO_PRESENCA_GERAL = 1;

    public function __construct(
        private readonly ?Command $command = null,
    ) {}

    /**
     * @param  array<int>  $instituicaoIds
     */
    public function aplicar(array $instituicaoIds, ?int $anoTrimestres = null, bool $dryRun = false): void
    {
        $ano = $anoTrimestres ?? AmeliaRodriguesBaMunicipalData::ANO_TRIMESTRES;

        foreach ($instituicaoIds as $instituicaoId) {
            if (!$dryRun) {
                $this->aplicarRegraAvaliacaoQuantitativa((int) $instituicaoId);
                $this->garantirModuloTrimestre((int) $instituicaoId);
            }
        }

        if (!$dryRun) {
            $this->aplicarDatasTrimestres($instituicaoIds, $ano);
        }

        $this->command?->info(sprintf(
            '[Regras/calendário Amélia] Regra média %.1f e trimestres %d aplicados em %d instituição(ões).',
            AmeliaRodriguesBaMunicipalData::MEDIA_APROVACAO,
            $ano,
            count($instituicaoIds)
        ));
    }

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
     * @param  array<int>  $instituicaoIds
     */
    private function aplicarDatasTrimestres(array $instituicaoIds, int $ano): void
    {
        $periodos = AmeliaRodriguesBaMunicipalData::periodosTrimestres();

        foreach ($instituicaoIds as $instituicaoId) {
            $modulo = LegacyStageType::query()
                ->where('ref_cod_instituicao', $instituicaoId)
                ->where('nm_tipo', 'Trimestre')
                ->where('num_etapas', 3)
                ->where('ativo', 1)
                ->first();

            if ($modulo === null) {
                $this->command?->warn("Instituição {$instituicaoId}: módulo Trimestre não encontrado.");

                continue;
            }

            $escolas = LegacySchool::query()
                ->where('ref_cod_instituicao', $instituicaoId)
                ->where('ativo', 1)
                ->get(['cod_escola']);

            foreach ($escolas as $escola) {
                $codEscola = (int) $escola->cod_escola;

                LegacySchoolAcademicYear::query()->firstOrCreate(
                    ['ref_cod_escola' => $codEscola, 'ano' => $ano],
                    [
                        'ref_usuario_cad' => self::USUARIO_CAD,
                        'andamento' => LegacySchoolAcademicYear::IN_PROGRESS,
                        'ativo' => 1,
                    ]
                );

                LegacySchoolAcademicYear::query()
                    ->where('ref_cod_escola', $codEscola)
                    ->where('ano', $ano)
                    ->update([
                        'andamento' => LegacySchoolAcademicYear::IN_PROGRESS,
                        'ativo' => 1,
                    ]);

                $ealPk = DB::table('pmieducar.escola_ano_letivo')
                    ->where('ref_cod_escola', $codEscola)
                    ->where('ano', $ano)
                    ->value('id');

                if ($ealPk === null) {
                    $this->command?->warn("Escola {$codEscola}, ano {$ano}: escola_ano_letivo sem id.");

                    continue;
                }

                foreach ($periodos as $p) {
                    LegacyAcademicYearStage::query()->updateOrCreate(
                        [
                            'ref_ano' => $ano,
                            'ref_ref_cod_escola' => $codEscola,
                            'sequencial' => (int) $p['seq'],
                            'ref_cod_modulo' => (int) $modulo->cod_modulo,
                        ],
                        [
                            'data_inicio' => $p['start'],
                            'data_fim' => $p['end'],
                            'dias_letivos' => (int) $p['days'],
                            'escola_ano_letivo_id' => (int) $ealPk,
                        ]
                    );
                }
            }
        }
    }
}
