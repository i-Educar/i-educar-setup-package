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
     */
    public function aplicar(
        array $instituicaoIds,
        string $padraoInfantil,
        int $anoLetivo,
        bool $dryRun = false,
        bool $aplicarInfantil = true,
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

            $this->enriquecerCursosInstituicao($instituicaoId, $resultado, $dryRun);
            $this->enriquecerSeriesInstituicao($instituicaoId, $padraoInfantil, $resultado, $dryRun);
            $this->enriquecerVinculosEscola($instituicaoId, $anoLetivo, $resultado, $dryRun);
            $this->enriquecerTurmasAno($instituicaoId, $anoLetivo, $padraoInfantil, $resultado, $dryRun);
        }

        return $resultado;
    }

    private function enriquecerCursosInstituicao(int $instituicaoId, CadastroEscolarMetadadosResultado $r, bool $dryRun): void
    {
        $cursos = LegacyCourse::query()
            ->where('ref_cod_instituicao', $instituicaoId)
            ->where('ativo', 1)
            ->where('nm_curso', '!=', 'Atendimento Educacional Especializado - AEE')
            ->get();

        foreach ($cursos as $curso) {
            $grupo = CursoGrupoMec::grupoPorNomeCurso($curso->nm_curso);
            if ($grupo === null) {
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

    private function enriquecerSeriesInstituicao(
        int $instituicaoId,
        string $padraoInfantil,
        CadastroEscolarMetadadosResultado $r,
        bool $dryRun,
    ): void {
        $series = LegacyGrade::query()
            ->whereHas('course', fn ($q) => $q->where('ref_cod_instituicao', $instituicaoId)->where('ativo', 1))
            ->where('ativo', 1)
            ->get();

        foreach ($series as $grade) {
            $meta = SerieMetadadosCatalogo::resolver($grade->nm_serie, $padraoInfantil);
            if ($meta === null) {
                continue;
            }

            $payload = [
                'etapa_curso' => $meta['etapa_curso'],
                'etapa_educacenso' => $meta['etapa_educacenso'],
                'descricao' => $meta['subetapa'] ?? $grade->descricao,
                'concluinte' => $meta['concluinte'],
                'carga_horaria' => $meta['carga_horaria'] ?? EducacaoInfantilDefinicoes::CARGA_HORARIA,
                'dias_letivos' => $meta['dias_letivos'] ?? EducacaoInfantilDefinicoes::DIAS_LETIVOS,
                'idade_inicial' => $meta['idade_inicial'],
                'idade_final' => $meta['idade_final'],
                'idade_ideal' => $meta['idade_ideal'],
            ];

            if (!$dryRun) {
                $grade->update($payload);
            }
            $r->seriesAtualizadas++;
        }
    }

    private function enriquecerVinculosEscola(int $instituicaoId, int $anoLetivo, CadastroEscolarMetadadosResultado $r, bool $dryRun): void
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

    private function enriquecerTurmasAno(
        int $instituicaoId,
        int $anoLetivo,
        string $padraoInfantil,
        CadastroEscolarMetadadosResultado $r,
        bool $dryRun,
    ): void {
        $turmas = LegacySchoolClass::query()
            ->where('ano', $anoLetivo)
            ->where('ativo', 1)
            ->whereHas('school', fn ($q) => $q->where('ref_cod_instituicao', $instituicaoId))
            ->with('grade')
            ->get();

        foreach ($turmas as $turma) {
            $grade = $turma->grade;
            if ($grade === null) {
                continue;
            }

            $etapa = $grade->etapa_educacenso;
            if ($etapa === null || $etapa === 0) {
                $meta = SerieMetadadosCatalogo::resolver($grade->nm_serie, $padraoInfantil);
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
