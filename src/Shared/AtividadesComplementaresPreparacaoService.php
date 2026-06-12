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
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Habilita o curso de Atividades Complementares (tipo de ensino AC) em todas as escolas:
 * faixas etárias (séries), vínculos escola–curso/série e ano letivo — sem criar turmas.
 *
 * Turmas AC são multisseriadas, com tipo de atendimento somente «Atividade complementar» (4),
 * horários próprios e matrícula separada da escolarização regular (EF).
 */
final class AtividadesComplementaresPreparacaoService
{
    public const CURSO_NOME = 'Atividades Complementares';

    public const TIPO_ENSINO_NOME = 'Atividade Complementar';

    /** Faixas etárias padrão (turma multisseriada na intranet). */
    public const FAIXAS_ETARIAS_PADRAO = [
        ['nm_serie' => 'Educação Infantil', 'etapa_curso' => 1],
        ['nm_serie' => 'Anos iniciais', 'etapa_curso' => 2],
        ['nm_serie' => 'Anos finais', 'etapa_curso' => 3],
    ];

    private const USUARIO_CAD = 1;

    public function __construct(
        private readonly ?Command $command = null,
    ) {}

    /**
     * @param  array<int>  $instituicaoIds
     * @param  list<int>  $anosLetivos
     * @param  list<array{nm_serie: string, etapa_curso: int}>  $faixasEtarias
     */
    public function aplicar(
        array $instituicaoIds,
        array $anosLetivos,
        string $nomeCurso = self::CURSO_NOME,
        array $faixasEtarias = self::FAIXAS_ETARIAS_PADRAO,
        bool $dryRun = false,
    ): AtividadesComplementaresPreparacaoResultado {
        $resultado = new AtividadesComplementaresPreparacaoResultado;

        if ($instituicaoIds === []) {
            $resultado->avisos[] = 'Nenhuma instituição informada.';

            return $resultado;
        }

        $anosLetivos = array_values(array_unique(array_map('intval', $anosLetivos)));
        sort($anosLetivos);
        $anosPg = '{'.implode(',', $anosLetivos).'}';
        $faixasEtarias = $faixasEtarias !== [] ? $faixasEtarias : self::FAIXAS_ETARIAS_PADRAO;

        foreach ($instituicaoIds as $instituicaoId) {
            $nivel = LegacyEducationLevel::query()
                ->where('ref_cod_instituicao', $instituicaoId)
                ->where('ativo', 1)
                ->first();

            if ($nivel === null) {
                $resultado->avisos[] = sprintf('Instituição %d: nível de ensino ausente.', $instituicaoId);

                continue;
            }

            $tipoAc = $this->garantirTipoEnsinoAc($instituicaoId, $dryRun);
            if ($tipoAc === null) {
                $resultado->avisos[] = sprintf('Instituição %d: tipo de ensino AC não garantido.', $instituicaoId);

                continue;
            }

            $regime = LegacyRegimeType::query()
                ->where('ref_cod_instituicao', $instituicaoId)
                ->where('ativo', 1)
                ->first();

            $regra = LegacyEvaluationRule::query()
                ->where('instituicao_id', $instituicaoId)
                ->orderBy('id')
                ->first();

            $curso = $this->garantirCursoAc($instituicaoId, $nomeCurso, $nivel, $tipoAc, $regime, $faixasEtarias, $dryRun);
            if ($curso === null) {
                $resultado->avisos[] = sprintf('Instituição %d: curso AC não garantido.', $instituicaoId);

                continue;
            }

            $resultado->cursosAcGarantidos++;

            $series = $this->garantirFaixasEtarias((int) $curso->cod_curso, $faixasEtarias, $dryRun);
            $resultado->seriesAcGarantidas += count($series);

            if ($series === [] && $dryRun) {
                $resultado->seriesAcGarantidas += count($faixasEtarias);
            }

            $escolas = LegacySchool::query()
                ->where('ref_cod_instituicao', $instituicaoId)
                ->where('ativo', 1)
                ->pluck('cod_escola')
                ->map(fn ($v) => (int) $v)
                ->all();

            foreach ($escolas as $codEscola) {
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

                foreach ($series as $serie) {
                    if (!$dryRun) {
                        DB::table('pmieducar.escola_serie')->updateOrInsert(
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

            if (!$dryRun && $escolas !== []) {
                (new EscolaSerieGarantidorService($this->command))->garantir($escolas, $anosLetivos);
            }
        }

        $resultado->cursosFundamentalEncontrados = $resultado->cursosAcGarantidos;

        $this->command?->info(sprintf(
            '[AC preparação] Curso: %d | séries/faixas: %d | escola/ano: %d | escola/curso: %d | escola/série: %d | regra/série/ano: %d (anos %s; sem turmas).',
            $resultado->cursosAcGarantidos,
            $resultado->seriesAcGarantidas,
            $resultado->escolaAnoLetivoGarantidos,
            $resultado->escolaCursoGarantidos,
            $resultado->escolaSerieGarantidos,
            $resultado->regrasSerieAnoGarantidas,
            implode(', ', array_map('strval', $anosLetivos))
        ));

        return $resultado;
    }

    /**
     * @param  list<array{nm_serie: string, etapa_curso: int}>  $faixasEtarias
     */
    private function garantirCursoAc(
        int $instituicaoId,
        string $nomeCurso,
        LegacyEducationLevel $nivel,
        LegacyEducationType $tipoAc,
        ?LegacyRegimeType $regime,
        array $faixasEtarias,
        bool $dryRun,
    ): ?LegacyCourse {
        $curso = LegacyCourse::query()
            ->where('ref_cod_instituicao', $instituicaoId)
            ->where(function ($q) use ($nomeCurso): void {
                $q->whereRaw('upper(nm_curso) = upper(?)', [$nomeCurso])
                    ->orWhereRaw('upper(nm_curso) like upper(?)', ['%ATIVIDADE%COMPLEMENTAR%']);
            })
            ->orderByRaw('CASE WHEN upper(nm_curso) = upper(?) THEN 0 ELSE 1 END', [$nomeCurso])
            ->first();

        $qtdEtapas = count($faixasEtarias);

        if ($curso === null && !$dryRun) {
            $curso = LegacyCourse::query()->create([
                'nm_curso' => $nomeCurso,
                'descricao' => 'Atividades Complementares',
                'sgl_curso' => 'AC',
                'ref_cod_instituicao' => $instituicaoId,
                'ref_cod_nivel_ensino' => $nivel->cod_nivel_ensino,
                'ref_cod_tipo_ensino' => $tipoAc->cod_tipo_ensino,
                'ref_cod_tipo_regime' => $regime?->cod_tipo_regime,
                'qtd_etapas' => $qtdEtapas,
                'carga_horaria' => 800,
                'hora_falta' => 0.75,
                'padrao_ano_escolar' => false,
                'modalidade_curso' => CursosFluxoIeducarDefinicoes::MODALIDADE_ENSINO_REGULAR,
                'ref_usuario_cad' => self::USUARIO_CAD,
                'data_cadastro' => now(),
                'ativo' => 1,
            ]);
        } elseif ($curso !== null && !$dryRun) {
            $curso->update([
                'ativo' => 1,
                'nm_curso' => $nomeCurso,
                'ref_cod_tipo_ensino' => $tipoAc->cod_tipo_ensino,
                'qtd_etapas' => $qtdEtapas,
                'padrao_ano_escolar' => false,
                'modalidade_curso' => CursosFluxoIeducarDefinicoes::MODALIDADE_ENSINO_REGULAR,
            ]);
        }

        return $curso;
    }

    private function garantirTipoEnsinoAc(int $instituicaoId, bool $dryRun): ?LegacyEducationType
    {
        $tipo = LegacyEducationType::query()
            ->where('ref_cod_instituicao', $instituicaoId)
            ->where('ativo', 1)
            ->where('atividade_complementar', true)
            ->first();

        if ($tipo !== null) {
            return $tipo;
        }

        if ($dryRun) {
            return null;
        }

        return LegacyEducationType::query()->create([
            'nm_tipo' => self::TIPO_ENSINO_NOME,
            'ref_cod_instituicao' => $instituicaoId,
            'ref_usuario_cad' => self::USUARIO_CAD,
            'ativo' => 1,
            'atividade_complementar' => true,
            'data_cadastro' => now(),
        ]);
    }

    /**
     * @param  list<array{nm_serie: string, etapa_curso: int}>  $faixasEtarias
     * @return list<LegacyGrade>
     */
    private function garantirFaixasEtarias(int $codCurso, array $faixasEtarias, bool $dryRun): array
    {
        $series = [];

        foreach ($faixasEtarias as $faixa) {
            $nome = trim($faixa['nm_serie']);
            $etapa = (int) $faixa['etapa_curso'];

            $serie = LegacyGrade::query()
                ->where('ref_cod_curso', $codCurso)
                ->whereRaw('upper(nm_serie) = upper(?)', [$nome])
                ->first();

            if ($serie !== null) {
                if (!$dryRun) {
                    $serie->update(['ativo' => 1, 'etapa_curso' => $etapa]);
                }
                $series[] = $serie;

                continue;
            }

            if ($dryRun) {
                continue;
            }

            $series[] = LegacyGrade::query()->create([
                'ref_cod_curso' => $codCurso,
                'nm_serie' => $nome,
                'etapa_curso' => $etapa,
                'carga_horaria' => 800,
                'dias_letivos' => 200,
                'ref_usuario_cad' => self::USUARIO_CAD,
                'data_cadastro' => now(),
                'concluinte' => 2,
                'ativo' => 1,
            ]);
        }

        return $series;
    }
}
