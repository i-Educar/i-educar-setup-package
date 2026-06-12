<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use App\Models\LegacyCourse;
use App\Models\LegacyEducationLevel;
use App\Models\LegacyEducationType;
use App\Models\LegacyGrade;
use App\Models\LegacyRegimeType;
use App\Models\LegacySchool;
use App\Models\LegacySchoolAcademicYear;
use App\Models\LegacySchoolCourse;
use App\Models\LegacyEvaluationRule;
use App\Models\LegacySchoolGrade;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Habilita AEE em todas as escolas ativas (curso, série, escola–curso/série e ano letivo) — sem turmas.
 */
final class AeePreparacaoService
{
    public const CURSO_NOME = 'Atendimento Educacional Especializado - AEE';

    public const SERIE_NOME = 'AEE';

    private const USUARIO_CAD = 1;

    public function __construct(
        private readonly ?Command $command = null,
    ) {}

    /**
     * @param  array<int>  $instituicaoIds
     * @param  list<int>  $anosLetivos
     */
    public function aplicar(
        array $instituicaoIds,
        array $anosLetivos,
        bool $dryRun = false,
    ): AeePreparacaoResultado {
        $resultado = new AeePreparacaoResultado;

        if ($instituicaoIds === []) {
            $resultado->avisos[] = 'Nenhuma instituição informada.';

            return $resultado;
        }

        $anosLetivos = array_values(array_unique(array_map('intval', $anosLetivos)));
        sort($anosLetivos);
        $anosPg = '{'.implode(',', $anosLetivos).'}';

        foreach ($instituicaoIds as $instituicaoId) {
            $curso = $this->garantirCursoAee($instituicaoId, $dryRun);
            if ($curso === null) {
                $resultado->avisos[] = sprintf(
                    'Instituição %d: nível/tipo de ensino ausente — curso AEE não criado.',
                    $instituicaoId
                );

                continue;
            }

            $resultado->cursosAeeGarantidos++;

            $serie = $this->garantirSerieAee((int) $curso->cod_curso, $dryRun);
            if ($serie === null) {
                $resultado->avisos[] = sprintf('Instituição %d: série AEE não garantida.', $instituicaoId);

                continue;
            }

            $resultado->seriesAeeGarantidas++;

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
                        }
                    }
                }

                $resultado->escolaCursoGarantidos++;
                $resultado->escolaSerieGarantidos++;
            }

            if (!$dryRun) {
                $codEscolas = $escolas->pluck('cod_escola')->map(fn ($v) => (int) $v)->all();
                (new EscolaSerieGarantidorService($this->command))
                    ->garantir($codEscolas, $anosLetivos);
            }
        }

        $this->command?->info(sprintf(
            '[AEE preparação] Curso/série: %d | escola/ano: %d | escola/curso: %d | escola/série: %d (anos %s; sem turmas).',
            $resultado->cursosAeeGarantidos,
            $resultado->escolaAnoLetivoGarantidos,
            $resultado->escolaCursoGarantidos,
            $resultado->escolaSerieGarantidos,
            implode(', ', array_map('strval', $anosLetivos))
        ));

        return $resultado;
    }

    private function garantirCursoAee(int $instituicaoId, bool $dryRun): ?LegacyCourse
    {
        $nivel = LegacyEducationLevel::query()
            ->where('ref_cod_instituicao', $instituicaoId)
            ->where('ativo', 1)
            ->first();
        $tipo = LegacyEducationType::query()
            ->where('ref_cod_instituicao', $instituicaoId)
            ->where('ativo', 1)
            ->first();

        if ($nivel === null || $tipo === null) {
            return null;
        }

        $regime = LegacyRegimeType::query()
            ->where('ref_cod_instituicao', $instituicaoId)
            ->where('ativo', 1)
            ->first();

        $curso = LegacyCourse::query()
            ->where('ref_cod_instituicao', $instituicaoId)
            ->where(function ($q): void {
                $q->whereRaw('upper(nm_curso) = upper(?)', [self::CURSO_NOME])
                    ->orWhereRaw('upper(nm_curso) like upper(?)', ['%AEE%'])
                    ->orWhereRaw('upper(nm_curso) like upper(?)', ['%ATENDIMENTO EDUCACIONAL ESPECIALIZADO%']);
            })
            ->orderByRaw('CASE WHEN upper(nm_curso) = upper(?) THEN 0 ELSE 1 END', [self::CURSO_NOME])
            ->first();

        if ($curso === null && !$dryRun) {
            $curso = LegacyCourse::query()->create([
                'nm_curso' => self::CURSO_NOME,
                'descricao' => 'AEE',
                'sgl_curso' => 'AEE',
                'ref_cod_instituicao' => $instituicaoId,
                'ref_cod_nivel_ensino' => $nivel->cod_nivel_ensino,
                'ref_cod_tipo_ensino' => $tipo->cod_tipo_ensino,
                'ref_cod_tipo_regime' => $regime?->cod_tipo_regime,
                'qtd_etapas' => 1,
                'carga_horaria' => 800,
                'hora_falta' => 0.75,
                'padrao_ano_escolar' => true,
                'modalidade_curso' => CursosFluxoIeducarDefinicoes::MODALIDADE_ENSINO_REGULAR,
                'ref_usuario_cad' => self::USUARIO_CAD,
                'data_cadastro' => now(),
                'ativo' => 1,
            ]);
        } elseif ($curso !== null && !$dryRun) {
            $curso->update([
                'ativo' => 1,
                'nm_curso' => self::CURSO_NOME,
                'qtd_etapas' => 1,
                'padrao_ano_escolar' => true,
                'modalidade_curso' => CursosFluxoIeducarDefinicoes::MODALIDADE_ENSINO_REGULAR,
            ]);
        }

        return $curso;
    }

    private function garantirSerieAee(int $codCurso, bool $dryRun): ?LegacyGrade
    {
        $serie = LegacyGrade::query()
            ->where('ref_cod_curso', $codCurso)
            ->where(function ($q): void {
                $q->whereRaw('upper(nm_serie) = upper(?)', [self::SERIE_NOME])
                    ->orWhereRaw('upper(nm_serie) like upper(?)', ['%AEE%'])
                    ->orWhereRaw('upper(nm_serie) like upper(?)', ['%ATENDIMENTO EDUCACIONAL ESPECIALIZADO%']);
            })
            ->orderByRaw('CASE WHEN upper(nm_serie) = upper(?) THEN 0 ELSE 1 END', [self::SERIE_NOME])
            ->first();

        if ($serie !== null) {
            if (!$dryRun) {
                $serie->update(['ativo' => 1]);
            }

            return $serie;
        }

        if ($dryRun) {
            return null;
        }

        return LegacyGrade::query()->create([
            'ref_cod_curso' => $codCurso,
            'nm_serie' => self::SERIE_NOME,
            'etapa_curso' => 1,
            'carga_horaria' => 800,
            'dias_letivos' => 200,
            'ref_usuario_cad' => self::USUARIO_CAD,
            'data_cadastro' => now(),
            'concluinte' => 2,
            'ativo' => 1,
        ]);
    }
}
