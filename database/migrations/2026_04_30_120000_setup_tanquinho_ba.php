<?php

declare(strict_types=1);

use iEducar\Packages\BuritiSetup\TanquinhoBa\TanquinhoBaMunicipalData;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Setup de dados legados para Tanquinho/BA (identidade, trimestres em ano/série e turma).
 *
 * Fonte de verdade dos textos e calendário: {@see TanquinhoBaMunicipalData} e o seeder
 * {@see \iEducar\Packages\BuritiSetup\Database\Seeders\Setup\TanquinhoBaSetupSeeder}.
 *
 * Esta migration complementa o fluxo `php artisan ieducar:setup tanquinho-ba` ao replicar
 * períodos também em `pmieducar.turma_modulo` quando a base já possui turmas ativas.
 */
return new class extends Migration
{
    public function up(): void
    {
        $cidade = TanquinhoBaMunicipalData::CIDADE;

        $hasTanquinhoSchools = DB::table('pmieducar.escola_complemento as ec')
            ->where('ec.municipio', 'ILIKE', '%' . $cidade . '%')
            ->exists();

        $institution = DB::table('pmieducar.instituicao')
            ->where('ativo', 1)
            ->orderBy('cod_instituicao')
            ->first();

        if (! $institution || ! $hasTanquinhoSchools) {
            return;
        }

        $institutionId = (int) $institution->cod_instituicao;
        $entityName = TanquinhoBaMunicipalData::NOME_INSTITUICAO;

        DB::table('pmieducar.instituicao')
            ->where('cod_instituicao', $institutionId)
            ->update([
                'nm_instituicao' => $entityName,
            ]);

        $internalFooterHtml = implode('<br>', array_filter([
            '<strong>' . e($entityName) . '</strong>',
            'Prefeito(a): ' . e(TanquinhoBaMunicipalData::NOME_PREFEITO),
            'Secretário(a) de Educação: ' . e(TanquinhoBaMunicipalData::NOME_SECRETARIA_EDUCACAO)
                . ' (' . e(TanquinhoBaMunicipalData::ATO_SECRETARIA) . ')',
        ]));

        $cfgExists = DB::table('pmieducar.configuracoes_gerais')
            ->where('ref_cod_instituicao', $institutionId)
            ->exists();

        if ($cfgExists) {
            DB::table('pmieducar.configuracoes_gerais')
                ->where('ref_cod_instituicao', $institutionId)
                ->update([
                    'ieducar_entity_name' => $entityName,
                    'ieducar_internal_footer' => $internalFooterHtml,
                ]);
        }

        $ano = TanquinhoBaMunicipalData::ANO_TRIMESTRES;
        $trimesters = TanquinhoBaMunicipalData::periodosTrimestres();

        $stageTypeId = DB::table('pmieducar.modulo')
            ->where('ref_cod_instituicao', $institutionId)
            ->where('ativo', 1)
            ->where('nm_tipo', 'Trimestre')
            ->where('num_etapas', 3)
            ->value('cod_modulo');

        if (! $stageTypeId) {
            $stageTypeId = DB::table('pmieducar.modulo')->insertGetId([
                'ref_usuario_exc' => null,
                'ref_usuario_cad' => 1,
                'nm_tipo' => 'Trimestre',
                'descricao' => sprintf(
                    'Períodos avaliativos trimestrais (3 etapas) — %s/%s (migração buriti/i-educar-setup-package)',
                    TanquinhoBaMunicipalData::CIDADE,
                    TanquinhoBaMunicipalData::UF
                ),
                'num_meses' => null,
                'num_semanas' => null,
                'data_cadastro' => now(),
                'data_exclusao' => null,
                'ativo' => 1,
                'ref_cod_instituicao' => $institutionId,
                'num_etapas' => 3,
            ], 'cod_modulo');
        }

        $stageTypeId = (int) $stageTypeId;

        $schoolIds = DB::table('pmieducar.escola as e')
            ->join('pmieducar.escola_complemento as ec', 'ec.ref_cod_escola', '=', 'e.cod_escola')
            ->where('e.ativo', 1)
            ->where('e.ref_cod_instituicao', $institutionId)
            ->where('ec.municipio', 'ILIKE', '%' . $cidade . '%')
            ->pluck('e.cod_escola')
            ->map(fn ($v) => (int) $v)
            ->all();

        if ($schoolIds === []) {
            return;
        }

        foreach ($schoolIds as $schoolId) {
            foreach ($trimesters as $t) {
                $exists = DB::table('pmieducar.ano_letivo_modulo')
                    ->where('ref_ano', $ano)
                    ->where('ref_ref_cod_escola', $schoolId)
                    ->where('ref_cod_modulo', $stageTypeId)
                    ->where('sequencial', (int) $t['seq'])
                    ->exists();

                $row = [
                    'ref_ano' => $ano,
                    'ref_ref_cod_escola' => $schoolId,
                    'sequencial' => (int) $t['seq'],
                    'ref_cod_modulo' => $stageTypeId,
                    'data_inicio' => $t['start'],
                    'data_fim' => $t['end'],
                    'dias_letivos' => (int) $t['days'],
                    'escola_ano_letivo_id' => null,
                ];

                if ($exists) {
                    DB::table('pmieducar.ano_letivo_modulo')
                        ->where('ref_ano', $ano)
                        ->where('ref_ref_cod_escola', $schoolId)
                        ->where('ref_cod_modulo', $stageTypeId)
                        ->where('sequencial', (int) $t['seq'])
                        ->update($row);
                } else {
                    DB::table('pmieducar.ano_letivo_modulo')->insert($row);
                }
            }

            $classIds = DB::table('pmieducar.turma')
                ->where('ativo', 1)
                ->where('ano', $ano)
                ->where('ref_ref_cod_escola', $schoolId)
                ->pluck('cod_turma')
                ->map(fn ($v) => (int) $v)
                ->all();

            foreach ($classIds as $classId) {
                foreach ($trimesters as $t) {
                    $exists = DB::table('pmieducar.turma_modulo')
                        ->where('ref_cod_turma', $classId)
                        ->where('ref_cod_modulo', $stageTypeId)
                        ->where('sequencial', (int) $t['seq'])
                        ->exists();

                    $row = [
                        'ref_cod_turma' => $classId,
                        'ref_cod_modulo' => $stageTypeId,
                        'sequencial' => (int) $t['seq'],
                        'data_inicio' => $t['start'],
                        'data_fim' => $t['end'],
                        'dias_letivos' => (int) $t['days'],
                    ];

                    if ($exists) {
                        DB::table('pmieducar.turma_modulo')
                            ->where('ref_cod_turma', $classId)
                            ->where('ref_cod_modulo', $stageTypeId)
                            ->where('sequencial', (int) $t['seq'])
                            ->update($row);
                    } else {
                        DB::table('pmieducar.turma_modulo')->insert($row);
                    }
                }
            }
        }
    }

    public function down(): void
    {
        // Migração de setup municipal: não removemos dados automaticamente para evitar perda acidental.
    }
};
