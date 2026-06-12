<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use App\Models\LegacyCourse;
use App\Models\LegacyGrade;
use App\Models\LegacySchoolClass;
use App\Models\LegacySchoolCourse;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Revisa cursos municipais: normaliza nomes canônicos e remove duplicatas órfãs (sem turmas nem vínculos).
 */
final class CursosMunicipaisRevisorService
{
    private const USUARIO_CAD = 1;

    /** @var array<string, string> chave normalizada => nome canônico */
    private const NOMES_CANONICOS = [
        'EDUCACAO INFANTIL' => 'Educação Infantil',
        'ENSINO FUNDAMENTAL' => 'Ensino Fundamental',
        'ENSINO MEDIO' => 'Ensino Médio',
        'ATENDIMENTO EDUCACIONAL ESPECIALIZADO AEE' => AeePreparacaoService::CURSO_NOME,
        'ATENDIMENTO EDUCACIONAL ESPECIALIZADO - AEE' => AeePreparacaoService::CURSO_NOME,
        'ATIVIDADES COMPLEMENTARES' => AtividadesComplementaresPreparacaoService::CURSO_NOME,
        'EDUCACAO DE JOVENS E ADULTOS EJA' => EjaDefinicoes::CURSO_NOME,
        'EDUCACAO DE JOVENS E ADULTOS - EJA' => EjaDefinicoes::CURSO_NOME,
        'EJA' => EjaDefinicoes::CURSO_NOME,
    ];

    public function __construct(
        private readonly ?Command $command = null,
    ) {}

    /**
     * @param  array<int>  $instituicaoIds
     */
    public function revisar(array $instituicaoIds, bool $dryRun = false): CursosMunicipaisRevisaoResultado
    {
        $resultado = new CursosMunicipaisRevisaoResultado;

        foreach ($instituicaoIds as $instituicaoId) {
            $cursos = LegacyCourse::query()
                ->where('ref_cod_instituicao', $instituicaoId)
                ->where('ativo', 1)
                ->orderBy('cod_curso')
                ->get();

            $this->normalizarNomes($cursos, $resultado, $dryRun);
            $this->desativarDuplicatasOrfas($instituicaoId, $resultado, $dryRun);
        }

        $this->command?->info(sprintf(
            '[Cursos municipais] Nomes ajustados: %d | cursos desativados: %d | vínculos migrados: %d.',
            $resultado->nomesNormalizados,
            $resultado->cursosDesativados,
            $resultado->vinculosMigrados
        ));

        foreach ($resultado->duplicatasPendentes as $msg) {
            $this->command?->warn($msg);
        }

        return $resultado;
    }

    /**
     * @param  \Illuminate\Support\Collection<int, LegacyCourse>  $cursos
     */
    private function normalizarNomes($cursos, CursosMunicipaisRevisaoResultado $resultado, bool $dryRun): void
    {
        foreach ($cursos as $curso) {
            $chave = $this->normalizarChave((string) $curso->nm_curso);
            $canonico = self::NOMES_CANONICOS[$chave] ?? null;

            if ($canonico === null || (string) $curso->nm_curso === $canonico) {
                continue;
            }

            if (!$dryRun) {
                $curso->update(['nm_curso' => $canonico]);
            }
            $resultado->nomesNormalizados++;
        }
    }

    private function desativarDuplicatasOrfas(int $instituicaoId, CursosMunicipaisRevisaoResultado $resultado, bool $dryRun): void
    {
        $cursos = LegacyCourse::query()
            ->where('ref_cod_instituicao', $instituicaoId)
            ->where('ativo', 1)
            ->orderBy('cod_curso')
            ->get();

        /** @var array<string, list<LegacyCourse>> $grupos */
        $grupos = [];
        foreach ($cursos as $curso) {
            $grupos[$this->normalizarChave((string) $curso->nm_curso)][] = $curso;
        }

        foreach ($grupos as $chave => $lista) {
            if (count($lista) < 2) {
                continue;
            }

            usort($lista, fn (LegacyCourse $a, LegacyCourse $b) => $this->pontuacaoKeeper($b) <=> $this->pontuacaoKeeper($a));
            $keeper = $lista[0];

            foreach (array_slice($lista, 1) as $duplicata) {
                $turmas = LegacySchoolClass::query()
                    ->where('ref_cod_curso', $duplicata->cod_curso)
                    ->where('ativo', 1)
                    ->count();
                $vinculos = LegacySchoolCourse::query()
                    ->where('ref_cod_curso', $duplicata->cod_curso)
                    ->where('ativo', 1)
                    ->count();

                if ($turmas === 0 && $vinculos === 0) {
                    if (!$dryRun) {
                        LegacyGrade::query()
                            ->where('ref_cod_curso', $duplicata->cod_curso)
                            ->update(['ativo' => 0]);
                        $duplicata->update(['ativo' => 0]);
                    }
                    $resultado->cursosDesativados++;

                    continue;
                }

                if (!$dryRun) {
                    $migrados = $this->migrarReferenciasCurso((int) $duplicata->cod_curso, (int) $keeper->cod_curso);
                    $resultado->vinculosMigrados += $migrados;
                    $duplicata->update(['ativo' => 0]);
                    $resultado->cursosDesativados++;
                } else {
                    $resultado->duplicatasPendentes[] = sprintf(
                        'Instituição %d: curso duplicado «%s» (cod %d) seria fundido em cod %d (%d turma(s), %d vínculo(s)).',
                        $instituicaoId,
                        $duplicata->nm_curso,
                        $duplicata->cod_curso,
                        $keeper->cod_curso,
                        $turmas,
                        $vinculos
                    );
                }
            }
        }
    }

    private function migrarReferenciasCurso(int $codDuplicata, int $codKeeper): int
    {
        $migrados = 0;

        $migrados += $this->migrarEscolaCurso($codDuplicata, $codKeeper);

        $seriesDuplicata = LegacyGrade::query()
            ->where('ref_cod_curso', $codDuplicata)
            ->pluck('cod_serie', 'nm_serie');

        $seriesKeeper = LegacyGrade::query()
            ->where('ref_cod_curso', $codKeeper)
            ->pluck('cod_serie', 'nm_serie');

        foreach ($seriesDuplicata as $nomeSerie => $codSerieDup) {
            $codSerieKeeper = $this->resolverSerieKeeper((string) $nomeSerie, $seriesKeeper);

            if ($codSerieKeeper === null) {
                LegacyGrade::query()
                    ->where('cod_serie', $codSerieDup)
                    ->update(['ref_cod_curso' => $codKeeper]);
                $codSerieKeeper = (int) $codSerieDup;
            }

            $migrados += $this->migrarEscolaSerie((int) $codSerieDup, $codSerieKeeper);

            if ($codSerieKeeper !== (int) $codSerieDup) {
                LegacyGrade::query()
                    ->where('cod_serie', $codSerieDup)
                    ->update(['ativo' => 0]);
            }
        }

        $migrados += DB::table('pmieducar.turma')
            ->where('ref_cod_curso', $codDuplicata)
            ->update(['ref_cod_curso' => $codKeeper]);

        $migrados += DB::table('pmieducar.matricula')
            ->where('ref_cod_curso', $codDuplicata)
            ->update(['ref_cod_curso' => $codKeeper]);

        return $migrados;
    }

    private function migrarEscolaCurso(int $codDuplicata, int $codKeeper): int
    {
        $migrados = 0;

        $vinculos = DB::table('pmieducar.escola_curso')
            ->where('ref_cod_curso', $codDuplicata)
            ->get();

        foreach ($vinculos as $vinculo) {
            $codEscola = (int) $vinculo->ref_cod_escola;

            $keeper = DB::table('pmieducar.escola_curso')
                ->where('ref_cod_escola', $codEscola)
                ->where('ref_cod_curso', $codKeeper)
                ->first();

            if ($keeper !== null) {
                DB::table('pmieducar.escola_curso')
                    ->where('ref_cod_escola', $codEscola)
                    ->where('ref_cod_curso', $codKeeper)
                    ->update([
                        'ativo' => max((int) $keeper->ativo, (int) $vinculo->ativo) ?: 1,
                        'anos_letivos' => $this->mesclarAnosLetivos($keeper->anos_letivos, $vinculo->anos_letivos),
                    ]);

                DB::table('pmieducar.escola_curso')
                    ->where('ref_cod_escola', $codEscola)
                    ->where('ref_cod_curso', $codDuplicata)
                    ->delete();
            } else {
                DB::table('pmieducar.escola_curso')
                    ->where('ref_cod_escola', $codEscola)
                    ->where('ref_cod_curso', $codDuplicata)
                    ->update(['ref_cod_curso' => $codKeeper]);
            }

            $migrados++;
        }

        return $migrados;
    }

    private function migrarEscolaSerie(int $codSerieDup, int $codSerieKeeper): int
    {
        if ($codSerieDup === $codSerieKeeper) {
            return 0;
        }

        $migrados = 0;

        $vinculos = DB::table('pmieducar.escola_serie')
            ->where('ref_cod_serie', $codSerieDup)
            ->get();

        foreach ($vinculos as $vinculo) {
            $migrados += $this->fundirEscolaSerieNaEscola(
                (int) $vinculo->ref_cod_escola,
                $codSerieDup,
                $codSerieKeeper,
                $vinculo
            );
        }

        return $migrados;
    }

    private function fundirEscolaSerieNaEscola(
        int $codEscola,
        int $codSerieDup,
        int $codSerieKeeper,
        object $vinculoDup,
    ): int {
        $keeper = DB::table('pmieducar.escola_serie')
            ->where('ref_cod_escola', $codEscola)
            ->where('ref_cod_serie', $codSerieKeeper)
            ->first();

        if ($keeper === null) {
            DB::table('pmieducar.escola_serie')->insert([
                'ref_cod_escola' => $codEscola,
                'ref_cod_serie' => $codSerieKeeper,
                'ref_usuario_cad' => (int) ($vinculoDup->ref_usuario_cad ?? self::USUARIO_CAD),
                'data_cadastro' => $vinculoDup->data_cadastro ?? now(),
                'ativo' => (int) ($vinculoDup->ativo ?? 1),
                'anos_letivos' => $vinculoDup->anos_letivos ?? '{}',
            ]);

            $keeper = DB::table('pmieducar.escola_serie')
                ->where('ref_cod_escola', $codEscola)
                ->where('ref_cod_serie', $codSerieKeeper)
                ->first();
        }

        $this->reapontarReferenciasEscolaSerie($codEscola, $codSerieDup, $codSerieKeeper);

        DB::table('pmieducar.escola_serie')
            ->where('ref_cod_escola', $codEscola)
            ->where('ref_cod_serie', $codSerieKeeper)
            ->update([
                'ativo' => max((int) ($keeper->ativo ?? 1), (int) $vinculoDup->ativo) ?: 1,
                'anos_letivos' => $this->mesclarAnosLetivos($keeper->anos_letivos ?? null, $vinculoDup->anos_letivos ?? null),
            ]);

        DB::table('pmieducar.escola_serie')
            ->where('ref_cod_escola', $codEscola)
            ->where('ref_cod_serie', $codSerieDup)
            ->delete();

        return 1;
    }

    private function reapontarReferenciasEscolaSerie(int $codEscola, int $codSerieDup, int $codSerieKeeper): void
    {
        if ($codSerieDup === $codSerieKeeper) {
            return;
        }

        DB::table('pmieducar.turma')
            ->where('ref_ref_cod_escola', $codEscola)
            ->where('ref_ref_cod_serie', $codSerieDup)
            ->update(['ref_ref_cod_serie' => $codSerieKeeper]);

        DB::table('pmieducar.turma')
            ->where('ref_ref_cod_escola', $codEscola)
            ->where('ref_ref_cod_serie_mult', $codSerieDup)
            ->update(['ref_ref_cod_serie_mult' => $codSerieKeeper]);

        DB::table('pmieducar.matricula')
            ->where('ref_ref_cod_escola', $codEscola)
            ->where('ref_ref_cod_serie', $codSerieDup)
            ->update(['ref_ref_cod_serie' => $codSerieKeeper]);

        if (DB::getSchemaBuilder()->hasTable('pmieducar.turma_serie')) {
            DB::table('pmieducar.turma_serie')
                ->where('escola_id', $codEscola)
                ->where('serie_id', $codSerieDup)
                ->update(['serie_id' => $codSerieKeeper]);
        }
    }

    /**
     * @param  \Illuminate\Support\Collection<string, int>  $seriesKeeper
     */
    private function resolverSerieKeeper(string $nomeSerie, $seriesKeeper): ?int
    {
        if ($seriesKeeper->has($nomeSerie)) {
            return (int) $seriesKeeper[$nomeSerie];
        }

        $chaveDup = $this->normalizarChave($nomeSerie);
        foreach ($seriesKeeper as $nomeKeeper => $codSerieKeeper) {
            if ($this->normalizarChave((string) $nomeKeeper) === $chaveDup) {
                return (int) $codSerieKeeper;
            }
        }

        // Curso com série única no keeper (ex.: AEE com nomes diferentes entre duplicatas).
        if ($seriesKeeper->count() === 1) {
            return (int) $seriesKeeper->first();
        }

        return null;
    }

    private function mesclarAnosLetivos(mixed $atual, mixed $novo): string
    {
        $merged = array_values(array_unique(array_merge(
            $this->parsePgIntArray($atual),
            $this->parsePgIntArray($novo)
        )));
        sort($merged);

        return '{'.implode(',', $merged).'}';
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

    private function pontuacaoKeeper(LegacyCourse $curso): int
    {
        $turmas = LegacySchoolClass::query()
            ->where('ref_cod_curso', $curso->cod_curso)
            ->where('ativo', 1)
            ->count();
        $vinculos = LegacySchoolCourse::query()
            ->where('ref_cod_curso', $curso->cod_curso)
            ->where('ativo', 1)
            ->count();

        return ($turmas * 10) + $vinculos;
    }

    private function normalizarChave(string $nome): string
    {
        $nome = mb_strtoupper(trim($nome));
        $nome = str_replace(['Á', 'À', 'Ã', 'Â', 'Ä', 'É', 'È', 'Ê', 'Ë', 'Í', 'Ì', 'Î', 'Ï', 'Ó', 'Ò', 'Õ', 'Ô', 'Ö', 'Ú', 'Ù', 'Û', 'Ü', 'Ç'], ['A', 'A', 'A', 'A', 'A', 'E', 'E', 'E', 'E', 'I', 'I', 'I', 'I', 'O', 'O', 'O', 'O', 'O', 'U', 'U', 'U', 'U', 'C'], $nome);
        $nome = preg_replace('/[()]/', '', $nome) ?? $nome;
        $nome = preg_replace('/\s+/', ' ', $nome) ?? $nome;

        return str_replace([' - ', '-'], ' ', $nome);
    }
}
