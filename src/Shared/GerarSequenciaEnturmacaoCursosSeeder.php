<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use App\Models\LegacyCourse;
use App\Models\LegacyGrade;
use App\Models\LegacyGradeSequence;
use App\Models\LegacySchoolClass;
use Illuminate\Database\Seeder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Garante a sequência de anos/séries (pmieducar.sequencia_serie) para enturmação
 * com base nos cursos presentes nas turmas do ano anterior, limitando aos cursos
 * disponíveis no ano vigente e apenas para Educação Infantil / Ensino Fundamental.
 *
 * Este seeder fica no pacote para evitar alterações no core; ele depende dos Models do app.
 */
final class GerarSequenciaEnturmacaoCursosSeeder extends Seeder
{
    private const USUARIO_CAD = 1;

    /**
     * @param array{ano?: int} $params
     */
    public function run(array $params = []): void
    {
        $anoVigente = (int) ($params['ano'] ?? now()->year);
        $anoAnterior = $anoVigente - 1;

        $cursoIdsAnoAnterior = LegacySchoolClass::query()
            ->where('ativo', 1)
            ->where('ano', $anoAnterior)
            ->select('ref_cod_curso')
            ->distinct()
            ->pluck('ref_cod_curso')
            ->map(fn ($v) => (int) $v);

        if ($cursoIdsAnoAnterior->isEmpty()) {
            return;
        }

        $cursoIdsAnoVigente = DB::table('pmieducar.escola_curso')
            ->where('ativo', 1)
            ->whereRaw('? = ANY(anos_letivos)', [$anoVigente])
            ->distinct()
            ->pluck('ref_cod_curso')
            ->map(fn ($v) => (int) $v);

        $cursoIds = $cursoIdsAnoAnterior
            ->intersect($cursoIdsAnoVigente)
            ->unique()
            ->values();

        if ($cursoIds->isEmpty()) {
            return;
        }

        $cursos = LegacyCourse::query()
            ->whereIn('cod_curso', $cursoIds->all())
            ->where('ativo', 1)
            ->where('nm_curso', '!=', 'Atendimento Educacional Especializado - AEE')
            ->whereHas('educationLevel', function ($q) {
                $q->whereRaw('lower(nm_nivel) like ?', ['%infantil%'])
                    ->orWhereRaw('lower(nm_nivel) like ?', ['%fundamental%']);
            })
            ->get();

        foreach ($cursos as $curso) {
            if (!$curso instanceof LegacyCourse) {
                continue;
            }
            $this->garantirSequenciaCurso($curso);
        }
    }

    private function garantirSequenciaCurso(LegacyCourse $curso): void
    {
        /** @var Collection<int, LegacyGrade> $grades */
        $grades = LegacyGrade::query()
            ->where('ativo', 1)
            ->where('ref_cod_curso', $curso->cod_curso)
            ->orderBy('etapa_curso')
            ->orderBy('cod_serie')
            ->get();

        if ($grades->count() < 2) {
            return;
        }

        for ($i = 0; $i < $grades->count() - 1; $i++) {
            $from = $grades[$i];
            $to = $grades[$i + 1];

            LegacyGradeSequence::query()->updateOrCreate(
                ['ref_serie_origem' => $from->cod_serie],
                [
                    'ref_usuario_cad' => self::USUARIO_CAD,
                    'ref_serie_destino' => $to->cod_serie,
                    'ativo' => 1,
                    'data_cadastro' => now(),
                    'data_exclusao' => null,
                    'ref_usuario_exc' => null,
                ]
            );
        }
    }
}

