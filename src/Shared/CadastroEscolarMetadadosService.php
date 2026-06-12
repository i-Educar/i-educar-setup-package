<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use App\Models\LegacyCourse;
use App\Models\LegacyGrade;
use App\Models\LegacySchool;
use App\Models\LegacySchoolAcademicYear;
use App\Models\LegacySchoolClass;
use App\Models\LegacySchoolCourse;
use App\Models\LegacySchoolGrade;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Preenche metadados de séries, cursos, turmas e vínculos escola para redes já em funcionamento.
 */
final class CadastroEscolarMetadadosService
{
    private const USUARIO_CAD = 1;

    private const MAX_AVISOS_SERIES_SEM_CATALOGO = 25;

    public function __construct(
        private readonly ?Command $artisan = null,
    ) {}

    /**
     * Idades de referência e etapa Educacenso nas turmas do ano vigente (sem reconfigurar infantil).
     *
     * @param  array<int>  $instituicaoIds
     */
    public function aplicarIdadesReferenciaAnoVigente(
        array $instituicaoIds,
        string $padraoInfantil,
        int $anoLetivo,
        bool $dryRun = false,
        ?array $gruposMec = null,
    ): CadastroEscolarMetadadosResultado {
        return $this->aplicar(
            instituicaoIds: $instituicaoIds,
            padraoInfantil: $padraoInfantil,
            anoLetivo: $anoLetivo,
            dryRun: $dryRun,
            aplicarInfantil: false,
            gruposMec: $gruposMec,
        );
    }

    /**
     * @param  array<int>  $instituicaoIds
     * @param  list<string>|null  $gruposMec  Chaves {@see CursoGrupoMec}; null = todos os grupos nas séries.
     */
    public function aplicar(
        array $instituicaoIds,
        string $padraoInfantil,
        int $anoLetivo,
        bool $dryRun = false,
        bool $aplicarInfantil = true,
        ?array $gruposMec = null,
    ): CadastroEscolarMetadadosResultado {
        $resultado = new CadastroEscolarMetadadosResultado;
        $padraoInfantil = EducacaoInfantilSetupPadrao::resolve($padraoInfantil);
        IeducarSetupContext::setEducacaoInfantilPadrao($padraoInfantil);

        foreach ($instituicaoIds as $instituicaoId) {
            if ($aplicarInfantil) {
                (new EducacaoInfantilConfigurator(
                    padrao: $padraoInfantil,
                    artisan: $this->artisan,
                    anoCalendario: $anoLetivo,
                    desativarSeriesAoAplicar: false,
                    anoLetivoUnico: true,
                ))->aplicar([$instituicaoId]);
            }

            $this->enriquecerCursosInstituicao($instituicaoId, $resultado, $dryRun, $gruposMec);
            $this->enriquecerSeriesInstituicao($instituicaoId, $padraoInfantil, $resultado, $dryRun, $gruposMec);
            $this->enriquecerVinculosEscola($instituicaoId, $anoLetivo, $resultado, $dryRun, $gruposMec);
            $this->enriquecerTurmasAno($instituicaoId, $anoLetivo, $padraoInfantil, $resultado, $dryRun, $gruposMec);
        }

        $resultado->consolidarAvisos();

        return $resultado;
    }

    /**
     * @param  list<string>|null  $gruposMec
     */
    private function enriquecerCursosInstituicao(int $instituicaoId, CadastroEscolarMetadadosResultado $r, bool $dryRun, ?array $gruposMec = null): void
    {
        $cursos = LegacyCourse::query()
            ->where('ref_cod_instituicao', $instituicaoId)
            ->where('ativo', 1)
            ->where('nm_curso', '!=', 'Atendimento Educacional Especializado - AEE')
            ->get();

        foreach ($cursos as $curso) {
            $grupo = CursoGrupoMec::grupoPorNomeCurso($curso->nm_curso);
            if ($grupo === null || ($gruposMec !== null && !in_array($grupo, $gruposMec, true))) {
                continue;
            }

            $qtd = LegacyGrade::query()
                ->where('ref_cod_curso', $curso->cod_curso)
                ->where('ativo', 1)
                ->count();

            $modalidade = CursosFluxoIeducarDefinicoes::modalidadeCursoEsperada($grupo);
            $padraoAno = CursosFluxoIeducarDefinicoes::padraoAnoEscolarEsperado($grupo);

            $payload = [
                'qtd_etapas' => max($qtd, (int) $curso->qtd_etapas),
                'carga_horaria' => (int) ($curso->carga_horaria ?: EducacaoInfantilDefinicoes::CARGA_HORARIA),
                'padrao_ano_escolar' => $padraoAno ?? true,
                'ativo' => 1,
            ];

            if ($modalidade !== null) {
                $payload['modalidade_curso'] = $modalidade;
            }

            if (!$dryRun) {
                $curso->update($payload);
            }
            $r->cursosAtualizados++;
        }
    }

    /**
     * @param  list<string>|null  $gruposMec
     */
    private function enriquecerSeriesInstituicao(
        int $instituicaoId,
        string $padraoInfantil,
        CadastroEscolarMetadadosResultado $r,
        bool $dryRun,
        ?array $gruposMec = null,
    ): void {
        $series = LegacyGrade::query()
            ->whereHas('course', fn ($q) => $q->where('ref_cod_instituicao', $instituicaoId)->where('ativo', 1))
            ->where('ativo', 1)
            ->with('course')
            ->get();

        foreach ($series as $grade) {
            $curso = $grade->course;
            if ($curso === null) {
                continue;
            }
            $grupo = CursoGrupoMec::grupoPorNomeCurso($curso->nm_curso);
            if ($grupo === null || ($gruposMec !== null && !in_array($grupo, $gruposMec, true))) {
                continue;
            }

            $meta = SerieMetadadosCatalogo::resolver($grade->nm_serie, $padraoInfantil, $grupo);
            if ($meta === null) {
                $r->seriesSemCatalogo++;
                if (count($r->nomesSeriesSemCatalogo) < self::MAX_AVISOS_SERIES_SEM_CATALOGO) {
                    $r->nomesSeriesSemCatalogo[] = sprintf(
                        '«%s» (curso «%s», cod_serie=%d)',
                        $grade->nm_serie,
                        $curso->nm_curso,
                        $grade->cod_serie
                    );
                }

                continue;
            }

            $payload = array_merge(
                [
                    'carga_horaria' => EducacaoInfantilDefinicoes::CARGA_HORARIA,
                    'dias_letivos' => EducacaoInfantilDefinicoes::DIAS_LETIVOS,
                    'descricao' => $grade->descricao,
                ],
                $meta
            );

            if (!$this->seriePrecisaAtualizacao($grade, $payload)) {
                continue;
            }

            if (!$dryRun) {
                $grade->update($payload);
            }
            $r->seriesAtualizadas++;
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function seriePrecisaAtualizacao(LegacyGrade $grade, array $payload): bool
    {
        foreach ($payload as $coluna => $valorAlvo) {
            $atual = $grade->getAttribute($coluna);
            if (is_numeric($valorAlvo) && is_numeric($atual)) {
                if ((int) $atual !== (int) $valorAlvo) {
                    return true;
                }

                continue;
            }

            if ((string) ($atual ?? '') !== (string) $valorAlvo) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>|null  $gruposMec
     */
    private function enriquecerVinculosEscola(int $instituicaoId, int $anoLetivo, CadastroEscolarMetadadosResultado $r, bool $dryRun, ?array $gruposMec = null): void
    {
        $anosPg = '{'.implode(',', [$anoLetivo]).'}';
        $escolas = LegacySchool::query()->where('ref_cod_instituicao', $instituicaoId)->where('ativo', 1)->get();

        foreach ($escolas as $escola) {
            if (!$dryRun) {
                LegacySchoolAcademicYear::query()->firstOrCreate(
                    [
                        'ref_cod_escola' => $escola->cod_escola,
                        'ano' => $anoLetivo,
                    ],
                    [
                        'ref_usuario_cad' => self::USUARIO_CAD,
                        'andamento' => 1,
                        'ativo' => 1,
                    ]
                );
            }
            $r->anosLetivosEscolaGarantidos++;

            $cursosEscola = DB::table('pmieducar.escola_curso')
                ->where('ref_cod_escola', $escola->cod_escola)
                ->where('ativo', 1)
                ->pluck('ref_cod_curso');

            foreach ($cursosEscola as $codCurso) {
                if ($gruposMec !== null) {
                    $curso = LegacyCourse::query()->find($codCurso);
                    if ($curso === null) {
                        continue;
                    }
                    $grupo = CursoGrupoMec::grupoPorNomeCurso($curso->nm_curso);
                    if ($grupo === null || !in_array($grupo, $gruposMec, true)) {
                        continue;
                    }
                }

                if (!$dryRun) {
                    LegacySchoolCourse::query()->updateOrCreate(
                        [
                            'ref_cod_escola' => $escola->cod_escola,
                            'ref_cod_curso' => $codCurso,
                        ],
                        [
                            'ref_usuario_cad' => self::USUARIO_CAD,
                            'data_cadastro' => now(),
                            'ativo' => 1,
                            'anos_letivos' => $anosPg,
                        ]
                    );
                }
                $r->escolaCursoAtualizados++;
            }

            $seriesEscola = DB::table('pmieducar.escola_serie')
                ->where('ref_cod_escola', $escola->cod_escola)
                ->where('ativo', 1)
                ->pluck('ref_cod_serie');

            foreach ($seriesEscola as $codSerie) {
                if ($gruposMec !== null) {
                    $grade = LegacyGrade::query()->with('course')->find($codSerie);
                    if ($grade?->course === null) {
                        continue;
                    }
                    $grupo = CursoGrupoMec::grupoPorNomeCurso($grade->course->nm_curso);
                    if ($grupo === null || !in_array($grupo, $gruposMec, true)) {
                        continue;
                    }
                }

                if (!$dryRun) {
                    LegacySchoolGrade::query()->updateOrCreate(
                        [
                            'ref_cod_escola' => $escola->cod_escola,
                            'ref_cod_serie' => $codSerie,
                        ],
                        [
                            'ref_usuario_cad' => self::USUARIO_CAD,
                            'data_cadastro' => now(),
                            'anos_letivos' => $anosPg,
                        ]
                    );
                }
                $r->escolaSerieAtualizados++;
            }
        }
    }

    /**
     * @param  list<string>|null  $gruposMec
     */
    private function enriquecerTurmasAno(
        int $instituicaoId,
        int $anoLetivo,
        string $padraoInfantil,
        CadastroEscolarMetadadosResultado $r,
        bool $dryRun,
        ?array $gruposMec = null,
    ): void {
        $turmas = LegacySchoolClass::query()
            ->where('ano', $anoLetivo)
            ->where('ativo', 1)
            ->whereHas('school', fn ($q) => $q->where('ref_cod_instituicao', $instituicaoId))
            ->with('grade.course')
            ->get();

        foreach ($turmas as $turma) {
            $grade = $turma->grade;
            if ($grade === null) {
                continue;
            }

            $curso = $grade->course;
            if ($curso !== null && $gruposMec !== null) {
                $grupo = CursoGrupoMec::grupoPorNomeCurso($curso->nm_curso);
                if ($grupo === null || !in_array($grupo, $gruposMec, true)) {
                    continue;
                }
            }

            $grupoTurma = $curso !== null ? CursoGrupoMec::grupoPorNomeCurso($curso->nm_curso) : null;
            $meta = SerieMetadadosCatalogo::resolver($grade->nm_serie, $padraoInfantil, $grupoTurma);
            $etapaAlvo = $this->etapaEducacensoAlvo($grade, $meta);
            if ($etapaAlvo === null) {
                continue;
            }

            if ((int) $turma->etapa_educacenso === $etapaAlvo) {
                continue;
            }

            if (!$dryRun) {
                LegacySchoolClass::query()->where('cod_turma', $turma->cod_turma)->update([
                    'etapa_educacenso' => $etapaAlvo,
                ]);
            }
            $r->turmasAtualizadas++;
        }
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    private function etapaEducacensoAlvo(LegacyGrade $grade, ?array $meta): ?int
    {
        if ($meta !== null && isset($meta['etapa_educacenso'])) {
            return (int) $meta['etapa_educacenso'];
        }

        $etapaSerie = (int) ($grade->etapa_educacenso ?? 0);

        return $etapaSerie > 0 ? $etapaSerie : null;
    }
}
