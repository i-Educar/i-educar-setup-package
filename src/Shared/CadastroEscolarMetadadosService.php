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

    public function __construct(
        private readonly ?Command $artisan = null,
    ) {}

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

            $payload = [
                'qtd_etapas' => max($qtd, (int) $curso->qtd_etapas),
                'carga_horaria' => (int) ($curso->carga_horaria ?: EducacaoInfantilDefinicoes::CARGA_HORARIA),
                'padrao_ano_escolar' => true,
                'ativo' => 1,
            ];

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

            if (!$dryRun) {
                $grade->update($payload);
            }
            $r->seriesAtualizadas++;
        }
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

            $etapa = $grade->etapa_educacenso;
            if ($etapa === null || $etapa === 0) {
                $grupoTurma = $curso !== null ? CursoGrupoMec::grupoPorNomeCurso($curso->nm_curso) : null;
                $meta = SerieMetadadosCatalogo::resolver($grade->nm_serie, $padraoInfantil, $grupoTurma);
                $etapa = $meta !== null ? ($meta['etapa_educacenso'] ?? null) : null;
            }

            if ($etapa === null) {
                continue;
            }

            if (!$dryRun) {
                LegacySchoolClass::query()->where('cod_turma', $turma->cod_turma)->update([
                    'etapa_educacenso' => $etapa,
                ]);
            }
            $r->turmasAtualizadas++;
        }
    }
}
