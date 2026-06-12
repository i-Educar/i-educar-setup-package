<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use App\Models\LegacyCourse;
use App\Models\LegacyEducationType;
use App\Models\LegacyEvaluationRule;
use App\Models\LegacyGrade;
use App\Models\LegacyGradeSequence;
use App\Models\LegacyRegimeType;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Audita (e opcionalmente corrige) cursos do setup frente ao fluxo de matrícula do i-Educar.
 */
final class CursosFluxoAuditoriaService
{
    private const USUARIO_CAD = 1;

    public function __construct(
        private readonly ?Command $command = null,
    ) {}

    /**
     * @param  array<int>  $instituicaoIds
     */
    public function auditar(
        array $instituicaoIds,
        int $anoLetivo,
        bool $corrigir = false,
        bool $dryRun = false,
    ): CursosFluxoAuditoriaResultado {
        $resultado = new CursosFluxoAuditoriaResultado;

        foreach ($instituicaoIds as $instituicaoId) {
            $cursos = LegacyCourse::query()
                ->where('ref_cod_instituicao', $instituicaoId)
                ->where('ativo', 1)
                ->orderBy('cod_curso')
                ->get();

            foreach ($cursos as $curso) {
                $classificacao = CursosFluxoIeducarDefinicoes::classificarCurso((string) $curso->nm_curso);
                if ($classificacao === null) {
                    continue;
                }

                $resultado->cursosAuditados++;
                $prefixo = sprintf('Inst. %d | «%s» (cod %d)', $instituicaoId, $curso->nm_curso, $curso->cod_curso);
                $problemasCurso = [];

                $modalidade = CursosFluxoIeducarDefinicoes::modalidadeCursoEsperada($classificacao);
                if ($modalidade !== null && (int) ($curso->modalidade_curso ?? 0) !== $modalidade) {
                    $problemasCurso[] = sprintf(
                        'modalidade_curso=%s (esperado %d)',
                        $curso->modalidade_curso ?? 'null',
                        $modalidade
                    );
                    if ($corrigir && !$dryRun) {
                        $curso->update(['modalidade_curso' => $modalidade]);
                        $resultado->correcoesAplicadas++;
                        $resultado->correcoes[] = $prefixo.' → modalidade_curso='.$modalidade;
                    }
                }

                $padrao = CursosFluxoIeducarDefinicoes::padraoAnoEscolarEsperado($classificacao);
                if ($padrao !== null && (bool) $curso->padrao_ano_escolar !== $padrao) {
                    $problemasCurso[] = sprintf(
                        'padrao_ano_escolar=%s (esperado %s)',
                        $curso->padrao_ano_escolar ? 'true' : 'false',
                        $padrao ? 'true' : 'false'
                    );
                    if ($corrigir && !$dryRun) {
                        $curso->update(['padrao_ano_escolar' => $padrao]);
                        $resultado->correcoesAplicadas++;
                        $resultado->correcoes[] = $prefixo.' → padrao_ano_escolar='.($padrao ? 'true' : 'false');
                    }
                }

                if ($classificacao === CursosFluxoIeducarDefinicoes::TIPO_AC) {
                    $tipoAc = LegacyEducationType::query()
                        ->where('ref_cod_instituicao', $instituicaoId)
                        ->where('ativo', 1)
                        ->where('atividade_complementar', true)
                        ->first();
                    if ($tipoAc === null) {
                        $problemasCurso[] = 'tipo de ensino «Atividade Complementar» ausente';
                    } elseif ((int) $curso->ref_cod_tipo_ensino !== (int) $tipoAc->cod_tipo_ensino) {
                        $problemasCurso[] = 'ref_cod_tipo_ensino não aponta para tipo AC';
                        if ($corrigir && !$dryRun && $tipoAc !== null) {
                            $curso->update(['ref_cod_tipo_ensino' => $tipoAc->cod_tipo_ensino]);
                            $resultado->correcoesAplicadas++;
                            $resultado->correcoes[] = $prefixo.' → tipo ensino AC';
                        }
                    }
                }

                if ($classificacao === CursoGrupoMec::EJA) {
                    $regime = LegacyRegimeType::query()
                        ->where('ref_cod_instituicao', $instituicaoId)
                        ->where('ativo', 1)
                        ->whereRaw('upper(nm_tipo) = upper(?)', [EjaDefinicoes::TIPO_REGIME_SEMESTRAL])
                        ->first();
                    if ($regime === null) {
                        $problemasCurso[] = 'tipo de regime «Semestral» ausente';
                    } elseif ((int) $curso->ref_cod_tipo_regime !== (int) $regime->cod_tipo_regime) {
                        $problemasCurso[] = 'ref_cod_tipo_regime não aponta para Semestral';
                        if ($corrigir && !$dryRun && $regime !== null) {
                            $curso->update(['ref_cod_tipo_regime' => $regime->cod_tipo_regime]);
                            $resultado->correcoesAplicadas++;
                            $resultado->correcoes[] = $prefixo.' → regime Semestral';
                        }
                    }
                }

                $series = LegacyGrade::query()
                    ->where('ref_cod_curso', $curso->cod_curso)
                    ->where('ativo', 1)
                    ->orderBy('etapa_curso')
                    ->orderBy('cod_serie')
                    ->get();

                $qtdSeries = $series->count();
                if ($qtdSeries > 0 && (int) $curso->qtd_etapas < $qtdSeries) {
                    $problemasCurso[] = sprintf('qtd_etapas=%d (séries ativas: %d)', $curso->qtd_etapas, $qtdSeries);
                    if ($corrigir && !$dryRun) {
                        $curso->update(['qtd_etapas' => $qtdSeries]);
                        $resultado->correcoesAplicadas++;
                        $resultado->correcoes[] = $prefixo.' → qtd_etapas='.$qtdSeries;
                    }
                }

                if (CursosFluxoIeducarDefinicoes::exigeSequenciaEnturmacao($classificacao)) {
                    $ligacoes = $this->contarLigacoesSequencia($series);
                    $esperadas = max(0, $qtdSeries - 1);
                    if ($qtdSeries >= 2 && $ligacoes < $esperadas) {
                        $problemasCurso[] = sprintf(
                            'sequência série→série: %d ligação(ões) (esperado ≥ %d)',
                            $ligacoes,
                            $esperadas
                        );
                        if ($corrigir && !$dryRun) {
                            $criadas = $this->garantirSequenciaLinear($series);
                            if ($criadas > 0) {
                                $resultado->correcoesAplicadas += $criadas;
                                $resultado->correcoes[] = $prefixo.' → '.$criadas.' ligação(ões) de sequência';
                            }
                        }
                    }
                }

                if (CursosFluxoIeducarDefinicoes::exigeRegraAvaliacaoSerieAno($classificacao)) {
                    $regra = LegacyEvaluationRule::query()
                        ->where('instituicao_id', $instituicaoId)
                        ->orderBy('id')
                        ->first();
                    if ($regra === null) {
                        $problemasCurso[] = 'instituição sem regra de avaliação';
                    } else {
                        foreach ($series as $serie) {
                            $temRegra = DB::table('modules.regra_avaliacao_serie_ano')
                                ->where('serie_id', $serie->cod_serie)
                                ->where('ano_letivo', $anoLetivo)
                                ->exists();
                            if (!$temRegra) {
                                $problemasCurso[] = sprintf(
                                    'série «%s» sem regra_avaliacao_serie_ano para %d',
                                    $serie->nm_serie,
                                    $anoLetivo
                                );
                                if ($corrigir && !$dryRun) {
                                    DB::table('modules.regra_avaliacao_serie_ano')->upsert(
                                        [
                                            [
                                                'serie_id' => $serie->cod_serie,
                                                'ano_letivo' => $anoLetivo,
                                                'regra_avaliacao_id' => $regra->id,
                                            ],
                                        ],
                                        ['serie_id', 'ano_letivo'],
                                        ['regra_avaliacao_id']
                                    );
                                    $resultado->correcoesAplicadas++;
                                    $resultado->correcoes[] = sprintf(
                                        '%s | série «%s» → regra/ano %d',
                                        $prefixo,
                                        $serie->nm_serie,
                                        $anoLetivo
                                    );
                                }
                            }
                        }
                    }
                }

                if ($problemasCurso === []) {
                    $resultado->ok[] = $prefixo.' — OK';
                } else {
                    $resultado->cursosComProblemas++;
                    foreach ($problemasCurso as $p) {
                        $resultado->problemas[] = $prefixo.' — '.$p;
                    }
                }
            }
        }

        $this->command?->info(sprintf(
            '[Auditoria cursos] Auditados: %d | com problemas: %d | correções: %d',
            $resultado->cursosAuditados,
            $resultado->cursosComProblemas,
            $resultado->correcoesAplicadas
        ));

        return $resultado;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, LegacyGrade>  $series
     */
    private function contarLigacoesSequencia($series): int
    {
        if ($series->count() < 2) {
            return 0;
        }

        $ligacoes = 0;
        $lista = $series->values();

        for ($i = 0, $n = $lista->count(); $i < $n - 1; $i++) {
            $origem = (int) $lista[$i]->cod_serie;
            $destino = (int) $lista[$i + 1]->cod_serie;
            if (LegacyGradeSequence::query()
                ->where('ref_serie_origem', $origem)
                ->where('ref_serie_destino', $destino)
                ->where('ativo', 1)
                ->exists()) {
                $ligacoes++;
            }
        }

        return $ligacoes;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, LegacyGrade>  $series
     */
    private function garantirSequenciaLinear($series): int
    {
        $criadas = 0;
        $lista = $series->values();

        for ($i = 0, $n = $lista->count(); $i < $n - 1; $i++) {
            $origem = $lista[$i];
            $destino = $lista[$i + 1];

            LegacyGradeSequence::query()->updateOrCreate(
                ['ref_serie_origem' => $origem->cod_serie],
                [
                    'ref_usuario_cad' => self::USUARIO_CAD,
                    'ref_serie_destino' => $destino->cod_serie,
                    'ativo' => 1,
                    'data_cadastro' => now(),
                    'data_exclusao' => null,
                    'ref_usuario_exc' => null,
                ]
            );
            $criadas++;
        }

        return $criadas;
    }
}
