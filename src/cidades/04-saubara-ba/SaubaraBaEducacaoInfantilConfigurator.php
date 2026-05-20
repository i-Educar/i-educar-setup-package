<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\SaubaraBa;

use App\Models\LegacyCourse;
use App\Models\LegacyDiscipline;
use App\Models\LegacyDisciplineAcademicYear;
use App\Models\LegacyEvaluationRule;
use App\Models\LegacyEvaluationRuleGradeYear;
use App\Models\LegacyGrade;
use App\Models\LegacyKnowledgeArea;
use App\Models\LegacySchool;
use App\Models\LegacySchoolClass;
use App\Models\LegacySchoolCourse;
use App\Models\LegacySchoolGrade;
use App\Models\LegacySchoolGradeDiscipline;
use App\Models\LegacySequenceGrade;
use Database\Seeders\AreaConhecimentoBnccSeeder;
use Database\Seeders\GerarTurmasSeeder;
use Illuminate\Console\Command;

/**
 * Reconfigura a Educação Infantil da rede Saubara/BA: 5 grupos (creche + pré-escola),
 * sequência de enturmação, vínculos escola/série/disciplinas e turmas por escola municipal.
 */
final class SaubaraBaEducacaoInfantilConfigurator
{
    private const USUARIO_CAD = 1;

    public function __construct(
        private readonly ?Command $artisan = null,
    ) {}

    /**
     * @param  array<int>  $instituicaoIds
     */
    public function aplicar(array $instituicaoIds): void
    {
        if ($instituicaoIds === []) {
            $this->artisan?->warn('Saubara/BA — Educação Infantil: nenhuma instituição alvo.');

            return;
        }

        $anos = $this->anosLetivosAlvo();
        $disciplinasInfantil = AreaConhecimentoBnccSeeder::getDisciplinasPorCurso()[SaubaraBaMunicipalData::CURSO_EDUCACAO_INFANTIL] ?? [];

        foreach ($instituicaoIds as $instituicaoId) {
            $curso = $this->garantirCursoEducacaoInfantil($instituicaoId);
            if ($curso === null) {
                continue;
            }

            $series = $this->garantirSeriesInfantil($curso);
            $this->desativarSeriesLegadoBncc($curso, $series);
            $this->garantirSequenciaEnturmacao($series);

            $regra = LegacyEvaluationRule::query()
                ->where('instituicao_id', $instituicaoId)
                ->orderBy('id')
                ->first();

            $escolas = LegacySchool::query()
                ->where('ref_cod_instituicao', $instituicaoId)
                ->where('ativo', 1)
                ->get();

            foreach ($escolas as $escola) {
                $this->vincularCursoEscola($escola, $curso, $anos);

                foreach ($series as $grade) {
                    foreach ($anos as $ano) {
                        if ($regra !== null) {
                            $this->vincularRegraSerie($grade, $regra, $ano);
                        }
                    }
                    $this->vincularSerieEscola($escola, $grade, $anos);
                    $this->vincularDisciplinasSerie($escola, $grade, $disciplinasInfantil, $instituicaoId, $anos);
                }
            }

            $this->artisan?->info(sprintf(
                'Saubara/BA — Educação Infantil: curso %d, %d grupos, %d escola(s), sequência e vínculos aplicados.',
                $curso->cod_curso,
                count($series),
                $escolas->count()
            ));
        }

        $this->gerarTurmasInfantilFundamental($anos);
    }

    /**
     * @return array<int>
     */
    private function anosLetivosAlvo(): array
    {
        $anoCalendario = SaubaraBaMunicipalData::anoLetivoTrimestres();
        $anoCorrente = (int) date('Y');

        return array_values(array_unique([$anoCalendario - 1, $anoCalendario, $anoCorrente]));
    }

    private function garantirCursoEducacaoInfantil(int $instituicaoId): ?LegacyCourse
    {
        $curso = LegacyCourse::query()
            ->where('ref_cod_instituicao', $instituicaoId)
            ->where('nm_curso', SaubaraBaMunicipalData::CURSO_EDUCACAO_INFANTIL)
            ->first();

        if ($curso === null) {
            $this->artisan?->warn(
                "Instituição {$instituicaoId}: curso «".SaubaraBaMunicipalData::CURSO_EDUCACAO_INFANTIL.'» não encontrado. '.
                'Execute ConfiguracaoEscolarSeeder (ieducar:setup) antes de reconfigurar a infantil.'
            );

            return null;
        }

        $curso->update([
            'qtd_etapas' => count(SaubaraBaMunicipalData::seriesEducacaoInfantil()),
            'carga_horaria' => SaubaraBaMunicipalData::CARGA_HORARIA_SERIE_INFANTIL,
            'padrao_ano_escolar' => true,
            'ativo' => 1,
        ]);

        return $curso;
    }

    /**
     * @return list<LegacyGrade>
     */
    private function garantirSeriesInfantil(LegacyCourse $curso): array
    {
        $grades = [];

        foreach (SaubaraBaMunicipalData::seriesEducacaoInfantil() as $def) {
            $grade = LegacyGrade::query()->firstOrCreate(
                [
                    'ref_cod_curso' => $curso->cod_curso,
                    'nm_serie' => $def['nm_serie'],
                ],
                [
                    'etapa_curso' => $def['etapa_curso'],
                    'carga_horaria' => SaubaraBaMunicipalData::CARGA_HORARIA_SERIE_INFANTIL,
                    'dias_letivos' => SaubaraBaMunicipalData::DIAS_LETIVOS_SERIE_INFANTIL,
                    'etapa_educacenso' => $def['etapa_educacenso'],
                    'descricao' => $def['subetapa'],
                    'concluinte' => $def['concluinte'],
                    'ref_usuario_cad' => self::USUARIO_CAD,
                    'data_cadastro' => now(),
                    'ativo' => 1,
                ]
            );

            $grade->update([
                'etapa_curso' => $def['etapa_curso'],
                'carga_horaria' => SaubaraBaMunicipalData::CARGA_HORARIA_SERIE_INFANTIL,
                'dias_letivos' => SaubaraBaMunicipalData::DIAS_LETIVOS_SERIE_INFANTIL,
                'etapa_educacenso' => $def['etapa_educacenso'],
                'descricao' => $def['subetapa'],
                'concluinte' => $def['concluinte'],
                'ativo' => 1,
            ]);

            $grades[] = $grade;
        }

        return $grades;
    }

    /**
     * @param  list<LegacyGrade>  $seriesAtivas
     */
    private function desativarSeriesLegadoBncc(LegacyCourse $curso, array $seriesAtivas): void
    {
        $nomesAtivos = array_map(fn (LegacyGrade $g) => $g->nm_serie, $seriesAtivas);
        $legado = SaubaraBaMunicipalData::SERIES_INFANTIL_LEGADO_DESATIVAR;

        $candidatas = LegacyGrade::query()
            ->where('ref_cod_curso', $curso->cod_curso)
            ->where('ativo', 1)
            ->whereNotIn('nm_serie', $nomesAtivos)
            ->get();

        foreach ($candidatas as $grade) {
            $nome = $grade->nm_serie;
            $ehLegado = in_array($nome, $legado, true)
                || !in_array($nome, array_column(SaubaraBaMunicipalData::seriesEducacaoInfantil(), 'nm_serie'), true);

            if (!$ehLegado) {
                continue;
            }

            $turmasAtivas = LegacySchoolClass::query()
                ->where('ref_ref_cod_serie', $grade->cod_serie)
                ->where('ativo', 1)
                ->count();

            if ($turmasAtivas > 0) {
                $this->artisan?->warn(
                    "Série «{$nome}» (cod_serie={$grade->cod_serie}) mantida ativa: {$turmasAtivas} turma(s) ativa(s). Migre enturmações antes de desativar."
                );

                continue;
            }

            $grade->update(['ativo' => 0]);
            $this->artisan?->line("Série legada «{$nome}» desativada (sem turmas ativas).");
        }
    }

    /**
     * @param  list<LegacyGrade>  $series
     */
    private function garantirSequenciaEnturmacao(array $series): void
    {
        for ($i = 0, $n = count($series); $i < $n - 1; $i++) {
            LegacySequenceGrade::query()->updateOrCreate(
                [
                    'ref_serie_origem' => $series[$i]->cod_serie,
                    'ref_serie_destino' => $series[$i + 1]->cod_serie,
                ],
                [
                    'ref_usuario_cad' => self::USUARIO_CAD,
                    'ativo' => 1,
                    'data_cadastro' => now(),
                ]
            );
        }
    }

    /** @param array<int> $anos */
    private function vincularCursoEscola(LegacySchool $school, LegacyCourse $curso, array $anos): void
    {
        LegacySchoolCourse::updateOrCreate(
            [
                'ref_cod_escola' => $school->cod_escola,
                'ref_cod_curso' => $curso->cod_curso,
            ],
            [
                'ref_usuario_cad' => self::USUARIO_CAD,
                'data_cadastro' => now(),
                'ativo' => 1,
                'anos_letivos' => $this->anosLetivosParaPg($anos),
            ]
        );
    }

    private function vincularRegraSerie(LegacyGrade $grade, LegacyEvaluationRule $regra, int $ano): void
    {
        LegacyEvaluationRuleGradeYear::firstOrCreate(
            [
                'serie_id' => $grade->cod_serie,
                'ano_letivo' => $ano,
            ],
            [
                'regra_avaliacao_id' => $regra->id,
            ]
        );
    }

    /** @param array<int> $anos */
    private function vincularSerieEscola(LegacySchool $school, LegacyGrade $grade, array $anos): void
    {
        LegacySchoolGrade::updateOrCreate(
            [
                'ref_cod_escola' => $school->cod_escola,
                'ref_cod_serie' => $grade->cod_serie,
            ],
            [
                'ref_usuario_cad' => self::USUARIO_CAD,
                'data_cadastro' => now(),
                'anos_letivos' => $this->anosLetivosParaPg($anos),
            ]
        );
    }

    /**
     * @param  array<int, array{nome: string, area: string}>  $disciplinasConfig
     * @param  array<int>  $anos
     */
    private function vincularDisciplinasSerie(
        LegacySchool $school,
        LegacyGrade $grade,
        array $disciplinasConfig,
        int $instituicaoId,
        array $anos
    ): void {
        $anosPg = $this->anosLetivosParaPg($anos);

        foreach ($disciplinasConfig as $config) {
            $area = LegacyKnowledgeArea::firstOrCreate(
                [
                    'instituicao_id' => $instituicaoId,
                    'nome' => $config['area'],
                ],
                [
                    'instituicao_id' => $instituicaoId,
                    'nome' => $config['area'],
                ]
            );

            $disciplina = LegacyDiscipline::query()
                ->where('instituicao_id', $instituicaoId)
                ->where('nome', $config['nome'])
                ->first();

            if ($disciplina === null) {
                $disciplina = LegacyDiscipline::create([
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

            LegacyDisciplineAcademicYear::updateOrCreate(
                [
                    'componente_curricular_id' => $disciplina->id,
                    'ano_escolar_id' => $grade->cod_serie,
                ],
                [
                    'carga_horaria' => 40,
                    'tipo_nota' => 1,
                    'anos_letivos' => $anosPg,
                ]
            );

            LegacySchoolGradeDiscipline::updateOrCreate(
                [
                    'ref_ref_cod_escola' => $school->cod_escola,
                    'ref_ref_cod_serie' => $grade->cod_serie,
                    'ref_cod_disciplina' => $disciplina->id,
                ],
                [
                    'ref_usuario_cad' => self::USUARIO_CAD,
                    'data_cadastro' => now(),
                    'ativo' => 1,
                    'carga_horaria' => 40,
                    'etapas_especificas' => 0,
                    'etapas_utilizadas' => '',
                    'anos_letivos' => $anosPg,
                ]
            );
        }
    }

    /**
     * Gera turmas para todos os cursos/séries vinculados às escolas (inclui Fundamental já configurado).
     *
     * @param  array<int>  $anos
     */
    private function gerarTurmasInfantilFundamental(array $anos): void
    {
        if (!class_exists(GerarTurmasSeeder::class)) {
            $this->artisan?->warn('GerarTurmasSeeder não encontrado; turmas não geradas automaticamente.');

            return;
        }

        $seeder = new GerarTurmasSeeder;
        $seeder->setCommand($this->artisan);
        $seeder->run(['anos' => $anos]);
        $this->artisan?->info('Turmas municipais geradas/atualizadas (GerarTurmasSeeder) para os anos: '.implode(', ', $anos));
    }

    /** @param array<int> $anos */
    private function anosLetivosParaPg(array $anos): string
    {
        return '{'.implode(',', $anos).'}';
    }
}
