<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use App\Models\LegacyCourse;
use App\Models\LegacyDiscipline;
use App\Models\LegacyGrade;
use App\Models\LegacyKnowledgeArea;
use App\Models\LegacyPeriod;
use App\Models\LegacySchool;
use App\Models\LegacySchoolAcademicYear;
use App\Models\LegacySchoolClassType;
use Database\Seeders\AreaConhecimentoBnccSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Garante pré-requisitos do Ensino Fundamental para cadastro de turmas (incl. AC INEP):
 * ano letivo, componentes BNCC, escola_serie_disciplina, turnos e tipo de turma.
 */
final class EscolaFundamentalBnccGarantidorService
{
    private const USUARIO_CAD = 1;

    private const CURSO_FUNDAMENTAL = 'Ensino Fundamental';

    public function __construct(
        private readonly ?Command $command = null,
    ) {}

    /**
     * @param  array<int>  $instituicaoIds
     * @param  list<int>  $anosLetivos
     */
    public function garantir(array $instituicaoIds, array $anosLetivos, bool $dryRun = false): int
    {
        $anosLetivos = array_values(array_unique(array_map('intval', $anosLetivos)));
        sort($anosLetivos);
        $anosPg = '{'.implode(',', $anosLetivos).'}';

        $disciplinasEf = AreaConhecimentoBnccSeeder::getDisciplinasPorCurso()[self::CURSO_FUNDAMENTAL] ?? [];
        $vinculos = 0;

        foreach ($instituicaoIds as $instituicaoId) {
            if (!$dryRun) {
                $this->garantirTurnosETipoTurma($instituicaoId);
            }

            $componentesPorNome = $this->garantirComponentesBncc($instituicaoId, $disciplinasEf, $dryRun);

            $curso = LegacyCourse::query()
                ->where('ref_cod_instituicao', $instituicaoId)
                ->where('ativo', 1)
                ->where(function ($q): void {
                    $q->whereRaw('upper(nm_curso) = upper(?)', [self::CURSO_FUNDAMENTAL])
                        ->orWhereRaw('upper(nm_curso) = upper(?)', [CursosBnccMetadados::CURSO_FUNDAMENTAL]);
                })
                ->orderByRaw('CASE WHEN upper(nm_curso) = upper(?) THEN 0 ELSE 1 END', [self::CURSO_FUNDAMENTAL])
                ->first();

            if ($curso === null) {
                $this->command?->warn(sprintf(
                    '[EF BNCC] Instituição %d: curso Ensino Fundamental ausente.',
                    $instituicaoId
                ));

                continue;
            }

            $series = LegacyGrade::query()
                ->where('ref_cod_curso', $curso->cod_curso)
                ->where('ativo', 1)
                ->get();

            $codEscolas = LegacySchool::query()
                ->where('ref_cod_instituicao', $instituicaoId)
                ->where('ativo', 1)
                ->pluck('cod_escola')
                ->map(fn ($v) => (int) $v)
                ->all();

            foreach ($codEscolas as $codEscola) {
                foreach ($anosLetivos as $ano) {
                    if ($dryRun) {
                        continue;
                    }

                    LegacySchoolAcademicYear::query()->firstOrCreate(
                        [
                            'ref_cod_escola' => $codEscola,
                            'ano' => $ano,
                        ],
                        [
                            'ref_usuario_cad' => self::USUARIO_CAD,
                            'andamento' => $ano === max($anosLetivos)
                                ? LegacySchoolAcademicYear::IN_PROGRESS
                                : LegacySchoolAcademicYear::FINALIZED,
                            'ativo' => 1,
                        ]
                    );
                }

                foreach ($series as $grade) {
                    $codSerie = (int) $grade->cod_serie;

                    foreach ($disciplinasEf as $config) {
                        $disciplina = $componentesPorNome[mb_strtolower($config['nome'])] ?? null;
                        if ($disciplina === null) {
                            continue;
                        }

                        $codDisciplina = (int) $disciplina->id;

                        if ($dryRun) {
                            $vinculos++;

                            continue;
                        }

                        DB::table('modules.componente_curricular_ano_escolar')->upsert(
                            [
                                [
                                    'componente_curricular_id' => $codDisciplina,
                                    'ano_escolar_id' => $codSerie,
                                    'carga_horaria' => 40,
                                    'tipo_nota' => 1,
                                    'anos_letivos' => $anosPg,
                                ],
                            ],
                            ['componente_curricular_id', 'ano_escolar_id'],
                            ['carga_horaria', 'tipo_nota', 'anos_letivos']
                        );

                        DB::table('pmieducar.escola_serie_disciplina')->upsert(
                            [
                                [
                                    'ref_ref_cod_escola' => $codEscola,
                                    'ref_ref_cod_serie' => $codSerie,
                                    'ref_cod_disciplina' => $codDisciplina,
                                    'ativo' => 1,
                                    'carga_horaria' => 40,
                                    'etapas_especificas' => 0,
                                    'etapas_utilizadas' => '',
                                    'anos_letivos' => $anosPg,
                                ],
                            ],
                            ['ref_ref_cod_serie', 'ref_ref_cod_escola', 'ref_cod_disciplina'],
                            ['ativo', 'carga_horaria', 'etapas_especificas', 'etapas_utilizadas', 'anos_letivos']
                        );

                        $vinculos++;
                    }
                }
            }

            if (!$dryRun && $codEscolas !== []) {
                (new EscolaSerieGarantidorService($this->command))->garantir($codEscolas, $anosLetivos);
            }
        }

        if ($vinculos > 0) {
            $this->command?->info(sprintf(
                '[EF BNCC] %d vínculo(s) escola/série/disciplina garantido(s) (anos %s).',
                $vinculos,
                implode(', ', array_map('strval', $anosLetivos))
            ));
        }

        return $vinculos;
    }

    /**
     * @param  list<array{nome: string, area: string}>  $disciplinasEf
     * @return array<string, LegacyDiscipline>
     */
    private function garantirComponentesBncc(int $instituicaoId, array $disciplinasEf, bool $dryRun): array
    {
        $mapa = [];

        foreach ($disciplinasEf as $config) {
            if (!$dryRun) {
                $area = LegacyKnowledgeArea::query()->firstOrCreate(
                    ['instituicao_id' => $instituicaoId, 'nome' => $config['area']],
                    ['instituicao_id' => $instituicaoId, 'nome' => $config['area']]
                );

                $disciplina = LegacyDiscipline::query()
                    ->where('instituicao_id', $instituicaoId)
                    ->whereRaw('upper(nome) = upper(?)', [$config['nome']])
                    ->first();

                if ($disciplina === null) {
                    $disciplina = LegacyDiscipline::query()->create([
                        'instituicao_id' => $instituicaoId,
                        'area_conhecimento_id' => $area->id,
                        'nome' => $config['nome'],
                        'abreviatura' => mb_substr($config['nome'], 0, 10),
                        'tipo_base' => 1,
                        'ordenamento' => 1,
                    ]);
                } else {
                    $disciplina->update(['area_conhecimento_id' => $area->id]);
                }

                $mapa[mb_strtolower($config['nome'])] = $disciplina;
            }
        }

        return $mapa;
    }

    private function garantirTurnosETipoTurma(int $instituicaoId): void
    {
        if (!LegacyPeriod::query()->where('ativo', 1)->exists()) {
            foreach (['Matutino', 'Vespertino', 'Noturno', 'Integral'] as $i => $nome) {
                DB::table('pmieducar.turma_turno')->updateOrInsert(
                    ['id' => $i + 1],
                    ['nome' => $nome, 'ativo' => 1]
                );
            }
        }

        $temTipo = LegacySchoolClassType::query()
            ->where('ativo', 1)
            ->where(function ($q) use ($instituicaoId): void {
                $q->where('ref_cod_instituicao', $instituicaoId)
                    ->orWhereNull('ref_cod_instituicao');
            })
            ->exists();

        if (!$temTipo) {
            DB::table('pmieducar.turma_tipo')->insert([
                'ref_usuario_cad' => self::USUARIO_CAD,
                'nm_tipo' => 'Regular',
                'sgl_tipo' => 'REG',
                'data_cadastro' => now(),
                'ativo' => 1,
                'ref_cod_instituicao' => $instituicaoId,
            ]);
        }
    }
}
