<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use App\Models\LegacyRegistration;
use App\Models\LegacySchool;
use App\Models\LegacySchoolAcademicYear;
use App\Models\LegacySchoolClass;
use App\Models\LegacySchoolCourse;
use App\Models\LegacySchoolGrade;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Remove o ano letivo da operação da rede (vácuo): desativa turmas/matrículas e ano escolar.
 *
 * Não apaga histórico de notas já lançadas — escolas/turmas com lançamentos são ignoradas
 * (use {@see $forcar} apenas após revisão manual).
 */
final class AnoLetivoVazioMunicipalService
{
    private const USUARIO_CAD = 1;

    public function __construct(
        private readonly ?Command $command = null,
    ) {}

    /**
     * @param  array<int>  $instituicaoIds
     * @param  list<int>  $codEscolas
     * @param  list<int>  $anos
     */
    public function esvaziar(
        array $instituicaoIds,
        array $codEscolas,
        array $anos,
        bool $forcar = false,
        bool $dryRun = false,
    ): AnoLetivoVazioResultado {
        $resultado = new AnoLetivoVazioResultado;
        $anos = array_values(array_unique(array_map('intval', $anos)));

        if ($instituicaoIds === [] || $codEscolas === [] || $anos === []) {
            return $resultado;
        }

        foreach ($anos as $ano) {
            $this->command?->warn(sprintf('[AnoLetivoVazio] Esvaziando ano %d (vácuo letivo)…', $ano));

            foreach ($codEscolas as $codEscola) {
                $this->esvaziarEscolaAno($codEscola, $ano, $forcar, $dryRun, $resultado);
            }

            if (!$dryRun) {
                $resultado->modulosRemovidos += DB::table('pmieducar.ano_letivo_modulo')
                    ->where('ref_ano', $ano)
                    ->whereIn('ref_ref_cod_escola', $codEscolas)
                    ->delete();
            }
        }

        if (!$dryRun) {
            $this->removerAnosDosVinculosCursoSerie($codEscolas, $anos, $resultado);
        }

        $this->command?->info(sprintf(
            '[AnoLetivoVazio] Turmas: %d | matrículas: %d | enturmações: %d | anos escolares: %d | módulos: %d.',
            $resultado->turmasDesativadas,
            $resultado->matriculasDesativadas,
            $resultado->enturmacoesDesativadas,
            $resultado->anosEscolaresDesativados,
            $resultado->modulosRemovidos
        ));

        return $resultado;
    }

    private function esvaziarEscolaAno(
        int $codEscola,
        int $ano,
        bool $forcar,
        bool $dryRun,
        AnoLetivoVazioResultado $resultado,
    ): void {
        $turmas = LegacySchoolClass::query()
            ->where('ref_ref_cod_escola', $codEscola)
            ->where('ano', $ano)
            ->where('ativo', 1)
            ->pluck('cod_turma')
            ->map(fn ($v) => (int) $v)
            ->all();

        foreach ($turmas as $codTurma) {
            if ($this->turmaTemLancamentos($codTurma) && !$forcar) {
                $resultado->avisos[] = sprintf(
                    'Escola %d, turma %d (%d): possui notas/faltas — não esvaziada.',
                    $codEscola,
                    $codTurma,
                    $ano
                );

                continue;
            }

            $enturmacoesAtivas = DB::table('pmieducar.matricula_turma as mt')
                ->join('pmieducar.matricula as m', 'm.cod_matricula', '=', 'mt.ref_cod_matricula')
                ->where('mt.ref_cod_turma', $codTurma)
                ->where('mt.ativo', 1)
                ->where('m.ativo', 1)
                ->count();

            if ($enturmacoesAtivas > 0 && !$forcar) {
                $resultado->avisos[] = sprintf(
                    'Escola %d, turma %d (%d): %d enturmação(ões) ativa(s) — use --force-esvaziar-anos.',
                    $codEscola,
                    $codTurma,
                    $ano,
                    $enturmacoesAtivas
                );

                continue;
            }

            if ($dryRun) {
                $resultado->turmasDesativadas++;

                continue;
            }

            $this->desativarDependenciasTurma($codTurma);
            LegacySchoolClass::query()->where('cod_turma', $codTurma)->update(['ativo' => 0]);
            $resultado->turmasDesativadas++;
        }

        $matriculas = LegacyRegistration::query()
            ->where('ref_ref_cod_escola', $codEscola)
            ->where('ano', $ano)
            ->where('ativo', 1)
            ->pluck('cod_matricula')
            ->map(fn ($v) => (int) $v)
            ->all();

        if ($matriculas !== [] && !$forcar && !$dryRun) {
            $comEnturmacao = DB::table('pmieducar.matricula_turma')
                ->whereIn('ref_cod_matricula', $matriculas)
                ->where('ativo', 1)
                ->exists();

            if ($comEnturmacao) {
                $resultado->avisos[] = sprintf(
                    'Escola %d (%d): matrículas ativas com enturmação — ano não totalmente esvaziado.',
                    $codEscola,
                    $ano
                );

                return;
            }
        }

        if (!$dryRun && $matriculas !== []) {
            $resultado->enturmacoesDesativadas += DB::table('pmieducar.matricula_turma')
                ->whereIn('ref_cod_matricula', $matriculas)
                ->where('ativo', 1)
                ->update(['ativo' => 0]);

            $resultado->matriculasDesativadas += LegacyRegistration::query()
                ->whereIn('cod_matricula', $matriculas)
                ->where('ativo', 1)
                ->update(['ativo' => 0]);
        } elseif ($dryRun && $matriculas !== []) {
            $resultado->matriculasDesativadas += count($matriculas);
        }

        if ($dryRun) {
            $resultado->anosEscolaresDesativados++;

            return;
        }

        $atualizados = LegacySchoolAcademicYear::query()
            ->where('ref_cod_escola', $codEscola)
            ->where('ano', $ano)
            ->where('ativo', 1)
            ->update([
                'ativo' => 0,
                'andamento' => LegacySchoolAcademicYear::FINALIZED,
                'ref_usuario_exc' => self::USUARIO_CAD,
            ]);

        $resultado->anosEscolaresDesativados += $atualizados;
    }

    private function desativarDependenciasTurma(int $codTurma): void
    {
        DB::table('pmieducar.matricula_turma')
            ->where('ref_cod_turma', $codTurma)
            ->where('ativo', 1)
            ->update(['ativo' => 0]);

        DB::table('modules.componente_curricular_turma')
            ->where('turma_id', $codTurma)
            ->delete();

        DB::table('pmieducar.turma_modulo')
            ->where('ref_cod_turma', $codTurma)
            ->delete();

        DB::table('pmieducar.turma_serie')
            ->where('turma_id', $codTurma)
            ->delete();

        if (DB::getSchemaBuilder()->hasTable('modules.calendario_turma')) {
            DB::table('modules.calendario_turma')
                ->where('turma_id', $codTurma)
                ->delete();
        }

        $professorTurmaIds = DB::table('modules.professor_turma')
            ->where('turma_id', $codTurma)
            ->pluck('id');

        if ($professorTurmaIds->isNotEmpty()) {
            DB::table('modules.professor_turma_disciplina')
                ->whereIn('professor_turma_id', $professorTurmaIds)
                ->delete();

            DB::table('modules.professor_turma')
                ->whereIn('id', $professorTurmaIds)
                ->delete();
        }
    }

    private function turmaTemLancamentos(int $codTurma): bool
    {
        $matriculaIds = DB::table('pmieducar.matricula_turma')
            ->where('ref_cod_turma', $codTurma)
            ->pluck('ref_cod_matricula')
            ->map(fn ($v) => (int) $v)
            ->all();

        if ($matriculaIds === []) {
            return false;
        }

        if (DB::table('modules.nota_aluno')->whereIn('matricula_id', $matriculaIds)->exists()) {
            return true;
        }

        $faltaAlunoIds = DB::table('modules.falta_aluno')
            ->whereIn('matricula_id', $matriculaIds)
            ->pluck('id')
            ->map(fn ($v) => (int) $v)
            ->all();

        if ($faltaAlunoIds === []) {
            return false;
        }

        if (DB::table('modules.falta_geral')->whereIn('falta_aluno_id', $faltaAlunoIds)->exists()) {
            return true;
        }

        return DB::table('modules.falta_componente_curricular')
            ->whereIn('falta_aluno_id', $faltaAlunoIds)
            ->exists();
    }

    /**
     * @param  list<int>  $codEscolas
     * @param  list<int>  $anos
     */
    private function removerAnosDosVinculosCursoSerie(array $codEscolas, array $anos, AnoLetivoVazioResultado $resultado): void
    {
        LegacySchoolCourse::query()
            ->whereIn('ref_cod_escola', $codEscolas)
            ->where('ativo', 1)
            ->each(function (LegacySchoolCourse $vinculo) use ($anos, &$resultado): void {
                $atuais = $this->parsePgIntArray($vinculo->anos_letivos);
                $novos = array_values(array_diff($atuais, $anos));

                if ($novos === $atuais) {
                    return;
                }

                $vinculo->update(['anos_letivos' => '{'.implode(',', $novos).'}']);
                $resultado->vinculosCursoAjustados++;
            });

        LegacySchoolGrade::query()
            ->whereIn('ref_cod_escola', $codEscolas)
            ->each(function (LegacySchoolGrade $vinculo) use ($anos, &$resultado): void {
                $atuais = $this->parsePgIntArray($vinculo->anos_letivos);
                $novos = array_values(array_diff($atuais, $anos));

                if ($novos === $atuais) {
                    return;
                }

                $vinculo->update(['anos_letivos' => '{'.implode(',', $novos).'}']);
                $resultado->vinculosCursoAjustados++;
            });
    }

    /**
     * @return list<int>
     */
    private function parsePgIntArray(mixed $value): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        $str = is_string($value) ? trim($value, '{}') : (string) $value;

        if ($str === '') {
            return [];
        }

        return array_map('intval', explode(',', $str));
    }
}
