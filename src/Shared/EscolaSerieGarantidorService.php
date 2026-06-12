<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use App\Models\LegacyGrade;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Garante pmieducar.escola_serie para cada série ativa dos cursos vinculados à escola (escola_curso).
 *
 * Necessário antes de criar turmas — a FK pmieducar_turma_ref_ref_cod_escola_ref_ref_cod_serie_foreign
 * exige o par (escola, série) em escola_serie.
 */
final class EscolaSerieGarantidorService
{
    private const USUARIO_CAD = 1;

    public function __construct(
        private readonly ?Command $command = null,
    ) {}

    /**
     * @param  list<int>  $codEscolas
     * @param  list<int>  $anosLetivos
     */
    public function garantir(array $codEscolas, array $anosLetivos, bool $dryRun = false): int
    {
        $anosLetivos = array_values(array_unique(array_map('intval', $anosLetivos)));
        sort($anosLetivos);
        $garantidos = 0;

        foreach ($codEscolas as $codEscola) {
            $cursoIds = DB::table('pmieducar.escola_curso')
                ->where('ref_cod_escola', $codEscola)
                ->where('ativo', 1)
                ->pluck('ref_cod_curso')
                ->map(fn ($v) => (int) $v)
                ->all();

            foreach ($cursoIds as $codCurso) {
                $series = LegacyGrade::query()
                    ->where('ref_cod_curso', $codCurso)
                    ->where('ativo', 1)
                    ->pluck('cod_serie')
                    ->map(fn ($v) => (int) $v)
                    ->all();

                foreach ($series as $codSerie) {
                    if ($dryRun) {
                        $garantidos++;

                        continue;
                    }

                    $existente = DB::table('pmieducar.escola_serie')
                        ->where('ref_cod_escola', $codEscola)
                        ->where('ref_cod_serie', $codSerie)
                        ->first();

                    $anosPg = $this->mesclarAnosLetivos(
                        $existente?->anos_letivos ?? null,
                        $anosLetivos
                    );

                    if ($existente === null) {
                        DB::table('pmieducar.escola_serie')->insert([
                            'ref_cod_escola' => $codEscola,
                            'ref_cod_serie' => $codSerie,
                            'ref_usuario_cad' => self::USUARIO_CAD,
                            'data_cadastro' => now(),
                            'ativo' => 1,
                            'anos_letivos' => $anosPg,
                        ]);
                    } else {
                        DB::table('pmieducar.escola_serie')
                            ->where('ref_cod_escola', $codEscola)
                            ->where('ref_cod_serie', $codSerie)
                            ->update([
                                'ativo' => 1,
                                'anos_letivos' => $anosPg,
                            ]);
                    }

                    $garantidos++;
                }
            }
        }

        if ($garantidos > 0) {
            $this->command?->line(sprintf(
                '[Escola/série] %d vínculo(s) garantido(s) (anos %s).',
                $garantidos,
                implode(', ', array_map('strval', $anosLetivos))
            ));
        }

        return $garantidos;
    }

    /**
     * @param  list<int>  $novos
     */
    private function mesclarAnosLetivos(mixed $atual, array $novos): string
    {
        $merged = array_values(array_unique(array_merge($this->parsePgIntArray($atual), $novos)));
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
}
