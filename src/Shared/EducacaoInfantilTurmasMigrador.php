<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use App\Models\LegacyCourse;
use App\Models\LegacyDisciplineAcademicYear;
use App\Models\LegacyDisciplineSchoolClass;
use App\Models\LegacyEnrollment;
use App\Models\LegacyGrade;
use App\Models\LegacySchoolClass;
use App\Models\LegacySchoolClassGrade;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Migra turmas ativas de Educação Infantil no ano informado para as séries do padrão destino.
 */
final class EducacaoInfantilTurmasMigrador
{
    public function __construct(
        private readonly string $padraoDestino,
        private readonly ?Command $artisan = null,
    ) {}

    /**
     * @param  array<int>  $instituicaoIds
     */
    public function migrarAnoVigente(array $instituicaoIds, int $ano, bool $dryRun = false): EducacaoInfantilMigracaoTurmasResultado
    {
        $resultado = new EducacaoInfantilMigracaoTurmasResultado;
        $mapeamentoNomes = EducacaoInfantilDefinicoes::mapeamentoNomesSeriesMigracao($this->padraoDestino);

        foreach ($instituicaoIds as $instituicaoId) {
            $curso = LegacyCourse::query()
                ->where('ref_cod_instituicao', $instituicaoId)
                ->where('nm_curso', EducacaoInfantilDefinicoes::CURSO_NOME)
                ->where('ativo', 1)
                ->first();

            if ($curso === null) {
                $this->artisan?->warn("Instituição {$instituicaoId}: curso Educação Infantil não encontrado; turmas não migradas.");

                continue;
            }

            $seriesPorNome = $this->seriesPorNomeNoCurso((int) $curso->cod_curso);
            $mapaCodSerie = $this->mapaCodSerieOrigemDestino($seriesPorNome, $mapeamentoNomes);

            if ($mapaCodSerie === []) {
                continue;
            }

            $turmas = LegacySchoolClass::query()
                ->where('ref_cod_curso', $curso->cod_curso)
                ->where('ano', $ano)
                ->where('ativo', 1)
                ->whereIn('ref_ref_cod_serie', array_keys($mapaCodSerie))
                ->with('grade')
                ->get()
                ->sortBy(fn (LegacySchoolClass $t) => (int) ($t->grade?->etapa_curso ?? 99))
                ->values();

            foreach ($turmas as $turma) {
                $codSerieOrigem = (int) $turma->ref_ref_cod_serie;
                $codSerieDestino = $mapaCodSerie[$codSerieOrigem] ?? null;

                if ($codSerieDestino === null) {
                    continue;
                }

                $nomeDestino = $this->nomeSeriePorCodigo($seriesPorNome, $codSerieDestino);
                $serieDestino = $nomeDestino !== null ? $seriesPorNome->get($nomeDestino) : null;

                if (!$serieDestino instanceof LegacyGrade) {
                    continue;
                }

                $this->processarTurma($turma, $codSerieDestino, $serieDestino, $ano, $dryRun, $resultado);
            }
        }

        return $resultado;
    }

    /**
     * @return Collection<string, LegacyGrade> nm_serie => grade
     */
    private function seriesPorNomeNoCurso(int $codCurso): Collection
    {
        return LegacyGrade::query()
            ->where('ref_cod_curso', $codCurso)
            ->get()
            ->keyBy('nm_serie');
    }

    /**
     * @param  Collection<string, LegacyGrade>  $seriesPorNome
     * @param  array<string, string>  $mapeamentoNomes
     * @return array<int, int> cod_serie_origem => cod_serie_destino
     */
    private function mapaCodSerieOrigemDestino(
        Collection $seriesPorNome,
        array $mapeamentoNomes,
    ): array {
        $mapa = [];
        $nomesDestinoAtivos = array_column(EducacaoInfantilDefinicoes::series($this->padraoDestino), 'nm_serie');

        foreach ($seriesPorNome as $nomeOrigem => $origem) {
            if (!$origem instanceof LegacyGrade) {
                continue;
            }

            if (in_array($nomeOrigem, $nomesDestinoAtivos, true)) {
                continue;
            }

            $nomeDestino = EducacaoInfantilDefinicoes::nomeSerieDestinoMigracao(
                (string) $nomeOrigem,
                $origem,
                $this->padraoDestino
            ) ?? $mapeamentoNomes[$nomeOrigem] ?? null;

            if ($nomeDestino === null) {
                continue;
            }

            $destino = $seriesPorNome->get($nomeDestino);

            if ($destino === null) {
                continue;
            }

            if ((int) $origem->cod_serie === (int) $destino->cod_serie) {
                continue;
            }

            $mapa[(int) $origem->cod_serie] = (int) $destino->cod_serie;
        }

        return $mapa;
    }

    /**
     * @param  Collection<string, LegacyGrade>  $seriesPorNome
     */
    private function nomeSeriePorCodigo(Collection $seriesPorNome, int $codSerie): ?string
    {
        foreach ($seriesPorNome as $nome => $grade) {
            if ((int) $grade->cod_serie === $codSerie) {
                return $nome;
            }
        }

        return null;
    }

    private function processarTurma(
        LegacySchoolClass $turma,
        int $codSerieDestino,
        LegacyGrade $serieDestino,
        int $ano,
        bool $dryRun,
        EducacaoInfantilMigracaoTurmasResultado $resultado
    ): void {
        $codTurma = (int) $turma->cod_turma;
        $codEscola = (int) $turma->ref_ref_cod_escola;
        $codCurso = (int) $turma->ref_cod_curso;
        $nomeOrigem = $turma->grade?->nm_serie ?? (string) $turma->ref_ref_cod_serie;

        if ((int) $turma->ref_ref_cod_serie === $codSerieDestino) {
            $resultado->ignoradas++;

            return;
        }

        $turmaConflito = LegacySchoolClass::query()
            ->where('ref_ref_cod_escola', $codEscola)
            ->where('ref_cod_curso', $codCurso)
            ->where('ano', $ano)
            ->where('ref_ref_cod_serie', $codSerieDestino)
            ->where('ativo', 1)
            ->where('cod_turma', '!=', $codTurma)
            ->first();

        $matriculasAtivas = $this->contarMatriculasAtivas($codTurma);

        if ($turmaConflito instanceof LegacySchoolClass) {
            $matriculasConflito = $this->contarMatriculasAtivas((int) $turmaConflito->cod_turma);

            if ($matriculasAtivas > 0 && $matriculasConflito === 0) {
                $this->registrar(
                    $dryRun,
                    'desativar-conflito',
                    $turmaConflito,
                    $serieDestino->nm_serie,
                    $serieDestino->nm_serie,
                    $resultado,
                    fn () => LegacySchoolClass::query()
                        ->where('cod_turma', $turmaConflito->cod_turma)
                        ->update(['ativo' => 0])
                );
                $resultado->conflitosResolvidos++;
            } elseif ($matriculasAtivas === 0) {
                $this->registrar(
                    $dryRun,
                    'desativar',
                    $turma,
                    $nomeOrigem,
                    $serieDestino->nm_serie,
                    $resultado,
                    fn () => LegacySchoolClass::query()->where('cod_turma', $codTurma)->update(['ativo' => 0])
                );
                $resultado->desativadas++;

                return;
            } else {
                $this->artisan?->warn(sprintf(
                    'Turma cod_turma=%d («%s», escola %d, ano %d): conflito com turma %d («%s»); origem %d matrícula(s), destino %d; não alterada.',
                    $codTurma,
                    $turma->nm_turma,
                    $codEscola,
                    $ano,
                    $turmaConflito->cod_turma,
                    $turmaConflito->nm_turma,
                    $matriculasAtivas,
                    $matriculasConflito
                ));
                $resultado->conflitos++;

                return;
            }
        }

        $nmTurma = $serieDestino->nm_serie.' - '.$ano;
        $sglTurma = EducacaoInfantilDefinicoes::siglaTurma($serieDestino->nm_serie, $ano);

        $this->registrar(
            $dryRun,
            'migrar',
            $turma,
            $nomeOrigem,
            $serieDestino->nm_serie,
            $resultado,
            function () use ($turma, $codSerieDestino, $nmTurma, $sglTurma, $codTurma, $codEscola): void {
                $codSerieOrigem = (int) $turma->ref_ref_cod_serie;

                LegacySchoolClass::query()->where('cod_turma', $codTurma)->update([
                    'ref_ref_cod_serie' => $codSerieDestino,
                    'nm_turma' => $nmTurma,
                    'sgl_turma' => $sglTurma,
                ]);

                LegacySchoolClassGrade::query()
                    ->where('turma_id', $codTurma)
                    ->where('serie_id', $codSerieOrigem)
                    ->update(['serie_id' => $codSerieDestino]);

                LegacyDisciplineSchoolClass::query()
                    ->where('turma_id', $codTurma)
                    ->update(['ano_escolar_id' => $codSerieDestino]);

                $this->sincronizarComponentesTurma($codEscola, $codSerieDestino, $codTurma);
            }
        );
        $resultado->migradas++;
    }

    private function sincronizarComponentesTurma(int $codEscola, int $codSerie, int $codTurma): void
    {
        $componentesSerie = LegacyDisciplineAcademicYear::query()
            ->where('ano_escolar_id', $codSerie)
            ->get();

        foreach ($componentesSerie as $ccAno) {
            LegacyDisciplineSchoolClass::updateOrCreate(
                [
                    'componente_curricular_id' => $ccAno->componente_curricular_id,
                    'turma_id' => $codTurma,
                ],
                [
                    'ano_escolar_id' => $codSerie,
                    'escola_id' => $codEscola,
                    'carga_horaria' => $ccAno->carga_horaria ?? 40,
                    'docente_vinculado' => 0,
                    'etapas_especificas' => 0,
                    'etapas_utilizadas' => '',
                ]
            );
        }
    }

    private function contarMatriculasAtivas(int $codTurma): int
    {
        return (int) LegacyEnrollment::query()
            ->where('ref_cod_turma', $codTurma)
            ->where('ativo', 1)
            ->count();
    }

    private function registrar(
        bool $dryRun,
        string $acao,
        LegacySchoolClass $turma,
        string $nomeOrigem,
        string $nomeDestino,
        EducacaoInfantilMigracaoTurmasResultado $resultado,
        callable $gravar
    ): void {
        $linha = sprintf(
            '[%s] Turma %d (%s) escola %d ano %d: «%s» → «%s»',
            $acao,
            $turma->cod_turma,
            $turma->nm_turma,
            $turma->ref_ref_cod_escola,
            $turma->ano,
            $nomeOrigem,
            $nomeDestino
        );

        if ($dryRun) {
            $this->artisan?->line($linha);

            return;
        }

        DB::transaction($gravar);
        $this->artisan?->line($linha);
    }
}
