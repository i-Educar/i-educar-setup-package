<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use App\Models\LegacyCourse;
use App\Models\LegacyEducationLevel;
use App\Models\LegacyEducationType;
use App\Models\LegacyEvaluationRule;
use App\Models\LegacyGrade;
use App\Models\LegacyRegimeType;
use App\Models\LegacySchool;
use App\Models\LegacySchoolAcademicYear;
use App\Models\LegacySchoolCourse;
use App\Models\LegacySchoolGrade;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Habilita EJA em todas as escolas ativas (curso modalidade 3, séries, vínculos e ano letivo) — sem turmas.
 */
final class EjaPreparacaoService
{
    private const USUARIO_CAD = 1;

    public function __construct(
        private readonly ?Command $command = null,
    ) {}

    /**
     * @param  array<int>  $instituicaoIds
     * @param  list<int>  $anosLetivos
     * @param  list<array{
     *   nm_serie: string,
     *   etapa_curso: int,
     *   etapa_educacenso?: int,
     *   subetapa?: string,
     *   concluinte?: int,
     *   idade_inicial?: int,
     *   idade_final?: int,
     *   idade_ideal?: int,
     *   carga_horaria?: int,
     *   dias_letivos?: int
     * }>  $series
     */
    public function aplicar(
        array $instituicaoIds,
        array $anosLetivos,
        string $nomeCurso = EjaDefinicoes::CURSO_NOME,
        array $series = [],
        bool $dryRun = false,
    ): EjaPreparacaoResultado {
        $resultado = new EjaPreparacaoResultado;

        if ($instituicaoIds === []) {
            $resultado->avisos[] = 'Nenhuma instituição informada.';

            return $resultado;
        }

        $series = $series !== [] ? $series : EjaDefinicoes::seriesPadrao();
        $anosLetivos = array_values(array_unique(array_map('intval', $anosLetivos)));
        sort($anosLetivos);
        $anosPg = '{'.implode(',', $anosLetivos).'}';

        foreach ($instituicaoIds as $instituicaoId) {
            $curso = $this->garantirCursoEja($instituicaoId, $nomeCurso, count($series), $dryRun);
            if ($curso === null) {
                $resultado->avisos[] = sprintf(
                    'Instituição %d: nível/tipo de ensino ausente — curso EJA não criado.',
                    $instituicaoId
                );

                continue;
            }

            $resultado->cursosEjaGarantidos++;

            $seriesGarantidas = $this->garantirSeriesEja((int) $curso->cod_curso, $series, $dryRun);
            $resultado->seriesEjaGarantidas += count($seriesGarantidas);

            if ($seriesGarantidas === [] && $dryRun) {
                $resultado->seriesEjaGarantidas += count($series);
            }

            if (!$dryRun && $seriesGarantidas !== []) {
                $this->desativarSeriesLegadasAnuais((int) $curso->cod_curso);
            }

            $regra = LegacyEvaluationRule::query()
                ->where('instituicao_id', $instituicaoId)
                ->orderBy('id')
                ->first();

            $escolas = LegacySchool::query()
                ->where('ref_cod_instituicao', $instituicaoId)
                ->where('ativo', 1)
                ->get(['cod_escola']);

            foreach ($escolas as $escola) {
                $codEscola = (int) $escola->cod_escola;

                foreach ($anosLetivos as $ano) {
                    if (!$dryRun) {
                        LegacySchoolAcademicYear::query()->firstOrCreate(
                            [
                                'ref_cod_escola' => $codEscola,
                                'ano' => $ano,
                            ],
                            [
                                'ref_usuario_cad' => self::USUARIO_CAD,
                                'andamento' => LegacySchoolAcademicYear::IN_PROGRESS,
                                'ativo' => 1,
                            ]
                        );
                    }
                    $resultado->escolaAnoLetivoGarantidos++;
                }

                if (!$dryRun) {
                    LegacySchoolCourse::query()->updateOrCreate(
                        [
                            'ref_cod_escola' => $codEscola,
                            'ref_cod_curso' => $curso->cod_curso,
                        ],
                        [
                            'ref_usuario_cad' => self::USUARIO_CAD,
                            'data_cadastro' => now(),
                            'ativo' => 1,
                            'anos_letivos' => $anosPg,
                        ]
                    );
                }
                $resultado->escolaCursoGarantidos++;

                foreach ($seriesGarantidas as $serie) {
                    if (!$dryRun) {
                        LegacySchoolGrade::query()->updateOrCreate(
                            [
                                'ref_cod_escola' => $codEscola,
                                'ref_cod_serie' => $serie->cod_serie,
                            ],
                            [
                                'ref_usuario_cad' => self::USUARIO_CAD,
                                'data_cadastro' => now(),
                                'ativo' => 1,
                                'anos_letivos' => $anosPg,
                            ]
                        );

                        if ($regra !== null) {
                            foreach ($anosLetivos as $ano) {
                                DB::table('modules.regra_avaliacao_serie_ano')->upsert(
                                    [
                                        [
                                            'serie_id' => $serie->cod_serie,
                                            'ano_letivo' => $ano,
                                            'regra_avaliacao_id' => $regra->id,
                                        ],
                                    ],
                                    ['serie_id', 'ano_letivo'],
                                    ['regra_avaliacao_id']
                                );
                                $resultado->regrasSerieAnoGarantidas++;
                            }
                        }
                    }
                    $resultado->escolaSerieGarantidos++;
                }
            }

            if (!$dryRun) {
                $codEscolas = $escolas->pluck('cod_escola')->map(fn ($v) => (int) $v)->all();
                (new EscolaSerieGarantidorService($this->command))
                    ->garantir($codEscolas, $anosLetivos);
            }
        }

        $this->command?->info(sprintf(
            '[EJA preparação] Curso: %d | séries: %d | escola/ano: %d | escola/curso: %d | escola/série: %d | regra/série/ano: %d (anos %s; sem turmas).',
            $resultado->cursosEjaGarantidos,
            $resultado->seriesEjaGarantidas,
            $resultado->escolaAnoLetivoGarantidos,
            $resultado->escolaCursoGarantidos,
            $resultado->escolaSerieGarantidos,
            $resultado->regrasSerieAnoGarantidas,
            implode(', ', array_map('strval', $anosLetivos))
        ));

        return $resultado;
    }

    private function garantirCursoEja(int $instituicaoId, string $nomeCurso, int $qtdEtapas, bool $dryRun): ?LegacyCourse
    {
        $nivel = LegacyEducationLevel::query()
            ->where('ref_cod_instituicao', $instituicaoId)
            ->where('ativo', 1)
            ->first();
        $tipo = LegacyEducationType::query()
            ->where('ref_cod_instituicao', $instituicaoId)
            ->where('ativo', 1)
            ->where(function ($q): void {
                $q->where('atividade_complementar', false)
                    ->orWhereNull('atividade_complementar');
            })
            ->orderBy('cod_tipo_ensino')
            ->first();

        if ($nivel === null || $tipo === null) {
            return null;
        }

        $regime = $this->garantirTipoRegimeSemestral($instituicaoId, $dryRun);

        $curso = LegacyCourse::query()
            ->where('ref_cod_instituicao', $instituicaoId)
            ->where(function ($q) use ($nomeCurso): void {
                $q->whereRaw('upper(nm_curso) = upper(?)', [$nomeCurso])
                    ->orWhereRaw('upper(nm_curso) like upper(?)', ['%EJA%'])
                    ->orWhereRaw('upper(nm_curso) like upper(?)', ['%JOVENS E ADULTOS%']);
            })
            ->orderByRaw('CASE WHEN upper(nm_curso) = upper(?) THEN 0 ELSE 1 END', [$nomeCurso])
            ->first();

        if ($curso === null && !$dryRun) {
            $curso = LegacyCourse::query()->create([
                'nm_curso' => $nomeCurso,
                'descricao' => 'Educação de Jovens e Adultos',
                'sgl_curso' => EjaDefinicoes::CURSO_SIGLA,
                'ref_cod_instituicao' => $instituicaoId,
                'ref_cod_nivel_ensino' => $nivel->cod_nivel_ensino,
                'ref_cod_tipo_ensino' => $tipo->cod_tipo_ensino,
                'ref_cod_tipo_regime' => $regime?->cod_tipo_regime,
                'qtd_etapas' => $qtdEtapas,
                'carga_horaria' => 800,
                'hora_falta' => 0.75,
                'padrao_ano_escolar' => false,
                'modalidade_curso' => EjaDefinicoes::MODALIDADE_CURSO,
                'ref_usuario_cad' => self::USUARIO_CAD,
                'data_cadastro' => now(),
                'ativo' => 1,
            ]);
        } elseif ($curso !== null && !$dryRun) {
            $curso->update([
                'ativo' => 1,
                'nm_curso' => $nomeCurso,
                'qtd_etapas' => $qtdEtapas,
                'ref_cod_tipo_regime' => $regime?->cod_tipo_regime,
                'padrao_ano_escolar' => false,
                'modalidade_curso' => EjaDefinicoes::MODALIDADE_CURSO,
            ]);
        }

        return $curso;
    }

    private function desativarSeriesLegadasAnuais(int $codCurso): void
    {
        $nomesLegados = array_keys(EjaDefinicoes::mapeamentoSeriesLegadas());
        if ($nomesLegados === []) {
            return;
        }

        LegacyGrade::query()
            ->where('ref_cod_curso', $codCurso)
            ->where('ativo', 1)
            ->whereIn('nm_serie', $nomesLegados)
            ->update(['ativo' => 0]);
    }

    private function garantirTipoRegimeSemestral(int $instituicaoId, bool $dryRun): ?LegacyRegimeType
    {
        $regime = LegacyRegimeType::query()
            ->where('ref_cod_instituicao', $instituicaoId)
            ->where('ativo', 1)
            ->whereRaw('upper(nm_tipo) = upper(?)', [EjaDefinicoes::TIPO_REGIME_SEMESTRAL])
            ->first();

        if ($regime !== null) {
            return $regime;
        }

        if ($dryRun) {
            return LegacyRegimeType::query()
                ->where('ref_cod_instituicao', $instituicaoId)
                ->where('ativo', 1)
                ->first();
        }

        return LegacyRegimeType::query()->create([
            'nm_tipo' => EjaDefinicoes::TIPO_REGIME_SEMESTRAL,
            'ref_cod_instituicao' => $instituicaoId,
            'ref_usuario_cad' => self::USUARIO_CAD,
            'ativo' => 1,
            'data_cadastro' => now(),
        ]);
    }

    /**
     * @param  list<array{
     *   nm_serie: string,
     *   etapa_curso: int,
     *   etapa_educacenso?: int,
     *   subetapa?: string,
     *   concluinte?: int,
     *   idade_inicial?: int,
     *   idade_final?: int,
     *   idade_ideal?: int,
     *   carga_horaria?: int,
     *   dias_letivos?: int
     * }>  $series
     * @return list<LegacyGrade>
     */
    private function garantirSeriesEja(int $codCurso, array $series, bool $dryRun): array
    {
        $garantidas = [];

        foreach ($series as $def) {
            $nome = trim($def['nm_serie']);
            $etapa = (int) $def['etapa_curso'];

            $serie = LegacyGrade::query()
                ->where('ref_cod_curso', $codCurso)
                ->whereRaw('upper(nm_serie) = upper(?)', [$nome])
                ->first();

            $payload = SerieMetadadosCatalogo::atributosGravacaoSerie(array_merge(
                [
                    'concluinte' => 1,
                    'bloquear_matricula_faixa_etaria' => true,
                    'alerta_faixa_etaria' => false,
                ],
                $def,
                ['etapa_curso' => $etapa],
            ));

            if ($serie !== null) {
                if (!$dryRun) {
                    $serie->update(array_merge(['ativo' => 1], $payload));
                }
                $garantidas[] = $serie;

                continue;
            }

            if ($dryRun) {
                continue;
            }

            $garantidas[] = LegacyGrade::query()->create(array_merge([
                'ref_cod_curso' => $codCurso,
                'nm_serie' => $nome,
                'ref_usuario_cad' => self::USUARIO_CAD,
                'data_cadastro' => now(),
                'ativo' => 1,
            ], $payload));
        }

        return $garantidas;
    }
}
