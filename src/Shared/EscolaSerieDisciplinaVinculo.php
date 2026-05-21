<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use App\Models\LegacyDisciplineAcademicYear;
use App\Models\LegacySchoolGradeDiscipline;

/**
 * Sincroniza {@see LegacySchoolGradeDiscipline} alinhado ao {@see \Database\Seeders\ConfiguracaoEscolarSeeder}.
 *
 * A tabela `pmieducar.escola_serie_disciplina` não possui `ref_usuario_cad` nem `data_cadastro`.
 */
final class EscolaSerieDisciplinaVinculo
{
    public static function sincronizar(int $codEscola, int $codSerie, int $codDisciplina, string $anosLetivosPg, ?int $cargaHoraria = null): void
    {
        $ccae = LegacyDisciplineAcademicYear::query()
            ->where('ano_escolar_id', $codSerie)
            ->where('componente_curricular_id', $codDisciplina)
            ->first();

        if ($ccae === null) {
            return;
        }

        $carga = $cargaHoraria ?? (int) ($ccae->carga_horaria ?: 40);

        $existing = LegacySchoolGradeDiscipline::query()
            ->where('ref_ref_cod_escola', $codEscola)
            ->where('ref_ref_cod_serie', $codSerie)
            ->where('ref_cod_disciplina', $codDisciplina)
            ->first();

        if ($existing !== null) {
            $existing->update([
                'ativo' => 1,
                'carga_horaria' => $carga,
                'etapas_especificas' => $existing->etapas_especificas ?? 0,
                'etapas_utilizadas' => $existing->etapas_utilizadas ?? '',
                'anos_letivos' => $anosLetivosPg,
            ]);

            return;
        }

        LegacySchoolGradeDiscipline::query()->create([
            'ref_ref_cod_escola' => $codEscola,
            'ref_ref_cod_serie' => $codSerie,
            'ref_cod_disciplina' => $codDisciplina,
            'ativo' => 1,
            'carga_horaria' => $carga,
            'etapas_especificas' => 0,
            'etapas_utilizadas' => '',
            'anos_letivos' => $anosLetivosPg,
        ]);
    }
}
