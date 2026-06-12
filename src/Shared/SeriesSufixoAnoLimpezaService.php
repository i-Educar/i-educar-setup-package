<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use App\Models\LegacyGrade;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Remove séries órfãs cujo nome contém um sufixo (ex.: «- 2026») e sem matrículas/enturmações ativas.
 */
final class SeriesSufixoAnoLimpezaService
{
    private const USUARIO_EXC = 1;

    public function __construct(
        private readonly ?Command $command = null,
    ) {}

    /**
     * @param  array<int>|null  $instituicaoIds  null = instituições alvo do setup.
     */
    public function aplicar(
        string $sufixoNome,
        bool $dryRun = false,
        ?array $instituicaoIds = null,
    ): SeriesSufixoAnoLimpezaResultado {
        $resultado = new SeriesSufixoAnoLimpezaResultado;
        $sufixoNome = trim($sufixoNome);

        if ($sufixoNome === '') {
            $resultado->avisos[] = 'Sufixo do nome da série não informado.';

            return $resultado;
        }

        $instituicaoIds = $instituicaoIds ?? EducacaoInfantilInstituicaoResolver::ids();
        if ($instituicaoIds === []) {
            $resultado->avisos[] = 'Nenhuma instituição alvo.';

            return $resultado;
        }

        $series = LegacyGrade::query()
            ->with('course:cod_curso,nm_curso,ref_cod_instituicao')
            ->whereRaw('nm_serie ILIKE ?', ['%'.$sufixoNome.'%'])
            ->whereHas('course', fn ($q) => $q->whereIn('ref_cod_instituicao', $instituicaoIds))
            ->orderBy('cod_serie')
            ->get();

        $resultado->seriesEncontradas = $series->count();

        foreach ($series as $serie) {
            $codSerie = (int) $serie->cod_serie;
            $rotulo = sprintf(
                '«%s» (cod %d, curso «%s»)',
                $serie->nm_serie,
                $codSerie,
                $serie->course?->nm_curso ?? '?'
            );

            if ($this->serieTemAlunos($codSerie)) {
                $resultado->seriesIgnoradasComAlunos++;
                $resultado->avisos[] = $rotulo.' — mantida (matrícula/enturmação ativa).';

                continue;
            }

            if ($dryRun) {
                $resultado->seriesRemovidas++;
                $resultado->removidas[] = $rotulo.' [dry-run]';

                continue;
            }

            $turmas = $this->desativarTurmasSemAlunosDaSerie($codSerie);
            $resultado->turmasDesativadas += $turmas;
            $this->removerDependenciasSerie($codSerie);
            $serie->update([
                'ativo' => 0,
                'ref_usuario_exc' => self::USUARIO_EXC,
                'data_exclusao' => now(),
            ]);

            $resultado->seriesRemovidas++;
            $resultado->removidas[] = $rotulo;
        }

        $this->command?->info(sprintf(
            '[Limpeza séries] Encontradas: %d | removidas: %d | com alunos (ignoradas): %d | turmas desativadas: %d.',
            $resultado->seriesEncontradas,
            $resultado->seriesRemovidas,
            $resultado->seriesIgnoradasComAlunos,
            $resultado->turmasDesativadas
        ));

        return $resultado;
    }

    private function serieTemAlunos(int $codSerie): bool
    {
        if (DB::table('pmieducar.matricula')
            ->where('ref_ref_cod_serie', $codSerie)
            ->where('ativo', 1)
            ->exists()) {
            return true;
        }

        $turmaIds = $this->turmasDaSerie($codSerie);
        if ($turmaIds->isEmpty()) {
            return false;
        }

        return DB::table('pmieducar.matricula_turma as mt')
            ->join('pmieducar.matricula as m', 'm.cod_matricula', '=', 'mt.ref_cod_matricula')
            ->whereIn('mt.ref_cod_turma', $turmaIds)
            ->where('mt.ativo', 1)
            ->where('m.ativo', 1)
            ->exists();
    }

    /**
     * @return Collection<int, int>
     */
    private function turmasDaSerie(int $codSerie): Collection
    {
        $ids = DB::table('pmieducar.turma')
            ->where('ativo', 1)
            ->where(function ($q) use ($codSerie): void {
                $q->where('ref_ref_cod_serie', $codSerie)
                    ->orWhere('ref_ref_cod_serie_mult', $codSerie);
            })
            ->pluck('cod_turma')
            ->map(fn ($v) => (int) $v);

        if (DB::getSchemaBuilder()->hasTable('pmieducar.turma_serie')) {
            $mult = DB::table('pmieducar.turma_serie')
                ->where('serie_id', $codSerie)
                ->pluck('turma_id')
                ->map(fn ($v) => (int) $v);
            $ids = $ids->merge($mult)->unique()->values();
        }

        return $ids;
    }

    private function desativarTurmasSemAlunosDaSerie(int $codSerie): int
    {
        $desativadas = 0;

        foreach ($this->turmasDaSerie($codSerie) as $codTurma) {
            $temEnturmacao = DB::table('pmieducar.matricula_turma as mt')
                ->join('pmieducar.matricula as m', 'm.cod_matricula', '=', 'mt.ref_cod_matricula')
                ->where('mt.ref_cod_turma', $codTurma)
                ->where('mt.ativo', 1)
                ->where('m.ativo', 1)
                ->exists();

            if ($temEnturmacao) {
                continue;
            }

            DB::table('pmieducar.turma')
                ->where('cod_turma', $codTurma)
                ->update([
                    'ativo' => 0,
                    'ref_usuario_exc' => self::USUARIO_EXC,
                    'data_exclusao' => now(),
                ]);
            $desativadas++;
        }

        return $desativadas;
    }

    private function removerDependenciasSerie(int $codSerie): void
    {
        DB::table('pmieducar.sequencia_serie')
            ->where('ref_serie_origem', $codSerie)
            ->delete();
        DB::table('pmieducar.sequencia_serie')
            ->where('ref_serie_destino', $codSerie)
            ->delete();

        DB::table('modules.regra_avaliacao_serie_ano')
            ->where('serie_id', $codSerie)
            ->delete();

        DB::table('pmieducar.escola_serie_disciplina')
            ->where('ref_ref_cod_serie', $codSerie)
            ->delete();

        DB::table('pmieducar.disciplina_serie')
            ->where('ref_cod_serie', $codSerie)
            ->delete();

        DB::table('pmieducar.escola_serie')
            ->where('ref_cod_serie', $codSerie)
            ->delete();

        if (DB::getSchemaBuilder()->hasTable('pmieducar.turma_serie')) {
            DB::table('pmieducar.turma_serie')
                ->where('serie_id', $codSerie)
                ->delete();
        }

        if (DB::getSchemaBuilder()->hasTable('modules.componente_curricular_ano_escolar')) {
            DB::table('modules.componente_curricular_ano_escolar')
                ->where('ano_escolar_id', $codSerie)
                ->delete();
        }
    }
}
