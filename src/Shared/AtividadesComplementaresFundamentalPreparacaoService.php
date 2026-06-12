<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use App\Models\LegacyCourse;
use App\Models\LegacyEvaluationRule;
use App\Models\LegacyGrade;
use App\Models\LegacySchool;
use App\Models\LegacySchoolCourse;
use App\Models\LegacySchoolAcademicYear;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Prepara o Ensino Fundamental para atividades complementares INEP (Educacenso reg. 20):
 * curso, vínculos escola–curso/série e regra de avaliação por série/ano — sem criar turmas
 * nem gravar códigos INEP em {@see pmieducar.turma}.
 */
final class AtividadesComplementaresFundamentalPreparacaoService
{
    private const USUARIO_CAD = 1;

    public function __construct(
        private readonly ?Command $command = null,
    ) {}

    /**
     * @param  array<int>  $instituicaoIds
     * @param  list<int>  $anosLetivos
     * @param  list<string>  $nomesCursoFundamental
     */
    public function aplicar(
        array $instituicaoIds,
        array $anosLetivos,
        array $nomesCursoFundamental = [],
        bool $dryRun = false,
    ): AtividadesComplementaresPreparacaoResultado {
        $resultado = new AtividadesComplementaresPreparacaoResultado;

        if ($instituicaoIds === []) {
            $resultado->avisos[] = 'Nenhuma instituição informada.';

            return $resultado;
        }

        $anosLetivos = array_values(array_unique(array_map('intval', $anosLetivos)));
        sort($anosLetivos);

        $nomesCurso = $nomesCursoFundamental !== []
            ? $nomesCursoFundamental
            : [CursosBnccMetadados::CURSO_FUNDAMENTAL, 'Ensino Fundamental', 'Ensino fundamental'];

        $anosPg = '{'.implode(',', $anosLetivos).'}';

        foreach ($instituicaoIds as $instituicaoId) {
            $regra = LegacyEvaluationRule::query()
                ->where('instituicao_id', $instituicaoId)
                ->orderBy('id')
                ->first();

            if ($regra === null) {
                $resultado->avisos[] = sprintf(
                    'Instituição %d: nenhuma regra de avaliação — vínculos série/ano não aplicados.',
                    $instituicaoId
                );

                continue;
            }

            $cursos = LegacyCourse::query()
                ->where('ref_cod_instituicao', $instituicaoId)
                ->where('ativo', 1)
                ->where(function ($q) use ($nomesCurso) {
                    foreach ($nomesCurso as $nome) {
                        $q->orWhereRaw('upper(nm_curso) = upper(?)', [$nome]);
                    }
                })
                ->get();

            if ($cursos->isEmpty()) {
                $resultado->avisos[] = sprintf(
                    'Instituição %d: curso Ensino Fundamental não encontrado (execute ConfiguracaoEscolarSeeder / ieducar:setup antes).',
                    $instituicaoId
                );

                continue;
            }

            $resultado->cursosFundamentalEncontrados += $cursos->count();

            $escolas = LegacySchool::query()
                ->where('ref_cod_instituicao', $instituicaoId)
                ->where('ativo', 1)
                ->get();

            foreach ($cursos as $curso) {
                $series = LegacyGrade::query()
                    ->where('ref_cod_curso', $curso->cod_curso)
                    ->where('ativo', 1)
                    ->get();

                foreach ($escolas as $escola) {
                    $codEscola = (int) $escola->cod_escola;

                    if (!$dryRun) {
                        foreach ($anosLetivos as $ano) {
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

                        DB::table('pmieducar.escola_curso')->updateOrInsert(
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

                    foreach ($series as $grade) {
                        if (!$dryRun) {
                            DB::table('pmieducar.escola_serie')->updateOrInsert(
                                [
                                    'ref_cod_escola' => $codEscola,
                                    'ref_cod_serie' => $grade->cod_serie,
                                ],
                                [
                                    'ref_usuario_cad' => self::USUARIO_CAD,
                                    'data_cadastro' => now(),
                                    'ativo' => 1,
                                    'anos_letivos' => $anosPg,
                                ]
                            );
                        }
                        $resultado->escolaSerieGarantidos++;

                        foreach ($anosLetivos as $ano) {
                            if (!$dryRun) {
                                DB::table('modules.regra_avaliacao_serie_ano')->upsert(
                                    [
                                        [
                                            'serie_id' => $grade->cod_serie,
                                            'ano_letivo' => $ano,
                                            'regra_avaliacao_id' => $regra->id,
                                        ],
                                    ],
                                    ['serie_id', 'ano_letivo'],
                                    ['regra_avaliacao_id']
                                );
                            }
                            $resultado->regrasSerieAnoGarantidas++;
                        }
                    }
                }
            }
        }

        if (!$dryRun) {
            $resultado->disciplinasBnccGarantidas = (new EscolaFundamentalBnccGarantidorService($this->command))
                ->garantir($instituicaoIds, $anosLetivos);
        }

        $this->command?->info(sprintf(
            '[AC EF preparação] Cursos EF: %d | escola/curso: %d | escola/série: %d | regra/série/ano: %d | disciplinas: %d (anos %s).',
            $resultado->cursosFundamentalEncontrados,
            $resultado->escolaCursoGarantidos,
            $resultado->escolaSerieGarantidos,
            $resultado->regrasSerieAnoGarantidas,
            $resultado->disciplinasBnccGarantidas,
            implode(', ', array_map('strval', $anosLetivos))
        ));

        return $resultado;
    }
}
