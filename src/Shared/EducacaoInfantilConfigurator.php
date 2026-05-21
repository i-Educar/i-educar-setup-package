<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use App\Models\LegacyCourse;
use App\Models\LegacyDiscipline;
use App\Models\LegacyDisciplineAcademicYear;
use App\Models\LegacyEvaluationRule;
use App\Models\LegacyEvaluationRuleGradeYear;
use App\Models\LegacyGrade;
use App\Models\LegacyKnowledgeArea;
use App\Models\LegacySchool;
use App\Models\LegacyPeriod;
use App\Models\LegacySchoolClass;
use App\Models\LegacySchoolClassType;
use App\Models\LegacySchoolCourse;
use App\Models\LegacySchoolGrade;
use App\Models\LegacySequenceGrade;
use Database\Seeders\AreaConhecimentoBnccSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Aplica o padrão de Educação Infantil escolhido em {@see IeducarSetupContext}:
 * sequência de enturmação, vínculos escola/série/disciplinas e turmas.
 */
final class EducacaoInfantilConfigurator
{
    private const USUARIO_CAD = 1;

    private readonly string $padrao;

    public function __construct(
        ?string $padrao = null,
        private readonly ?Command $artisan = null,
        private readonly ?int $anoCalendario = null,
        private readonly bool $gerarTurmasAoFinal = true,
        private readonly bool $desativarSeriesAoAplicar = true,
        private readonly bool $anoLetivoUnico = false,
    ) {
        $this->padrao = EducacaoInfantilSetupPadrao::resolve($padrao ?? IeducarSetupContext::educacaoInfantilPadrao());
    }

    public function padrao(): string
    {
        return $this->padrao;
    }

    /**
     * @param  array<int>  $instituicaoIds
     */
    public function aplicar(array $instituicaoIds): void
    {
        if ($instituicaoIds === []) {
            $this->artisan?->warn('Educação Infantil: nenhuma instituição alvo.');

            return;
        }

        $this->artisan?->info(sprintf(
            'Educação Infantil — padrão «%s»: %s',
            $this->padrao,
            EducacaoInfantilSetupPadrao::label($this->padrao)
        ));

        $anos = $this->anosLetivosAlvo();
        $seriesDef = EducacaoInfantilDefinicoes::series($this->padrao);
        $disciplinasInfantil = AreaConhecimentoBnccSeeder::getDisciplinasPorCurso()[EducacaoInfantilDefinicoes::CURSO_NOME] ?? [];

        foreach ($instituicaoIds as $instituicaoId) {
            $curso = $this->garantirCursoEducacaoInfantil($instituicaoId, $seriesDef);
            if ($curso === null) {
                continue;
            }

            $series = $this->garantirSeriesInfantil($curso, $seriesDef);
            if ($this->desativarSeriesAoAplicar) {
                $this->desativarSeriesDoOutroPadrao($curso, $series, $this->anoFiltroDesativacaoSeries());
            }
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
                'Educação Infantil (inst. %d): curso %d, %d série(s), %d escola(s).',
                $instituicaoId,
                $curso->cod_curso,
                count($series),
                $escolas->count()
            ));
        }

        if ($this->gerarTurmasAoFinal) {
            $this->gerarTurmas($anos);
        }
    }

    /**
     * Desativa séries do padrão anterior sem turmas ativas no ano informado (anos fechados não impedem).
     *
     * @param  array<int>  $instituicaoIds
     */
    public function desativarSeriesLegadas(array $instituicaoIds, int $anoTurmas): void
    {
        $seriesDef = EducacaoInfantilDefinicoes::series($this->padrao);

        foreach ($instituicaoIds as $instituicaoId) {
            $curso = LegacyCourse::query()
                ->where('ref_cod_instituicao', $instituicaoId)
                ->where('nm_curso', EducacaoInfantilDefinicoes::CURSO_NOME)
                ->where('ativo', 1)
                ->first();

            if ($curso === null) {
                continue;
            }

            $series = LegacyGrade::query()
                ->where('ref_cod_curso', $curso->cod_curso)
                ->whereIn('nm_serie', array_column($seriesDef, 'nm_serie'))
                ->where('ativo', 1)
                ->get()
                ->all();

            $this->desativarSeriesDoOutroPadrao($curso, $series, $anoTurmas);
        }
    }

    /**
     * Gera turmas apenas de Educação Infantil (séries do padrão ativo), com vínculo escola/série garantido.
     *
     * @param  array<int>  $instituicaoIds
     * @param  array<int>  $anos
     */
    public function gerarTurmasInfantilNosAnos(array $instituicaoIds, array $anos): void
    {
        if ($anos === []) {
            return;
        }

        $nomesSeriesAtivas = array_column(EducacaoInfantilDefinicoes::series($this->padrao), 'nm_serie');
        $disciplinasInfantil = AreaConhecimentoBnccSeeder::getDisciplinasPorCurso()[EducacaoInfantilDefinicoes::CURSO_NOME] ?? [];

        foreach ($instituicaoIds as $instituicaoId) {
            $curso = LegacyCourse::query()
                ->where('ref_cod_instituicao', $instituicaoId)
                ->where('nm_curso', EducacaoInfantilDefinicoes::CURSO_NOME)
                ->where('ativo', 1)
                ->first();

            if ($curso === null) {
                continue;
            }

            $series = LegacyGrade::query()
                ->where('ref_cod_curso', $curso->cod_curso)
                ->where('ativo', 1)
                ->whereIn('nm_serie', $nomesSeriesAtivas)
                ->orderBy('etapa_curso')
                ->get();

            $escolas = LegacySchool::query()
                ->where('ref_cod_instituicao', $instituicaoId)
                ->where('ativo', 1)
                ->get();

            foreach ($escolas as $escola) {
                $turmaTipo = LegacySchoolClassType::query()
                    ->where('ativo', 1)
                    ->where(function ($q) use ($instituicaoId) {
                        $q->where('ref_cod_instituicao', $instituicaoId)->orWhereNull('ref_cod_instituicao');
                    })
                    ->orderByRaw('CASE WHEN ref_cod_instituicao = ? THEN 0 WHEN ref_cod_instituicao IS NULL THEN 1 ELSE 2 END', [$instituicaoId])
                    ->first();

                $turmaTurno = LegacyPeriod::query()->where('ativo', 1)->orderBy('id')->first();

                if ($turmaTipo === null || $turmaTurno === null) {
                    continue;
                }

                $this->vincularCursoEscola($escola, $curso, $anos);

                foreach ($series as $grade) {
                    $this->vincularSerieEscola($escola, $grade, $anos);
                    $this->vincularDisciplinasSerie($escola, $grade, $disciplinasInfantil, $instituicaoId, $anos);

                    foreach ($anos as $ano) {
                        $this->criarTurmaInfantilSeNecessario(
                            $escola,
                            $curso,
                            $grade,
                            $ano,
                            $turmaTipo,
                            $turmaTurno
                        );
                    }
                }
            }
        }

        $this->artisan?->info('Turmas de Educação Infantil geradas/atualizadas nos anos: '.implode(', ', $anos));
    }

    /**
     * @return array<int>
     */
    private function anosLetivosAlvo(): array
    {
        $anoCalendario = $this->anoCalendario ?? (int) date('Y');

        if ($this->anoLetivoUnico) {
            return [$anoCalendario];
        }

        $anoCorrente = (int) date('Y');

        return array_values(array_unique([$anoCalendario - 1, $anoCalendario, $anoCorrente]));
    }

    private function anoFiltroDesativacaoSeries(): ?int
    {
        return $this->anoLetivoUnico ? ($this->anoCalendario ?? (int) date('Y')) : null;
    }

    /**
     * @param  list<array{nm_serie: string, etapa_curso: int, etapa_educacenso: int, subetapa: string, concluinte: int}>  $seriesDef
     */
    private function garantirCursoEducacaoInfantil(int $instituicaoId, array $seriesDef): ?LegacyCourse
    {
        $curso = LegacyCourse::query()
            ->where('ref_cod_instituicao', $instituicaoId)
            ->where('nm_curso', EducacaoInfantilDefinicoes::CURSO_NOME)
            ->first();

        if ($curso === null) {
            $this->artisan?->warn(
                "Instituição {$instituicaoId}: curso «".EducacaoInfantilDefinicoes::CURSO_NOME.'» não encontrado. '.
                'Execute ConfiguracaoEscolarSeeder (ieducar:setup) antes.'
            );

            return null;
        }

        $curso->update([
            'qtd_etapas' => count($seriesDef),
            'carga_horaria' => EducacaoInfantilDefinicoes::CARGA_HORARIA,
            'padrao_ano_escolar' => true,
            'ativo' => 1,
        ]);

        return $curso;
    }

    /**
     * @param  list<array{nm_serie: string, etapa_curso: int, etapa_educacenso: int, subetapa: string, concluinte: int}>  $seriesDef
     * @return list<LegacyGrade>
     */
    private function garantirSeriesInfantil(LegacyCourse $curso, array $seriesDef): array
    {
        $grades = [];

        foreach ($seriesDef as $def) {
            $grade = LegacyGrade::query()->firstOrCreate(
                [
                    'ref_cod_curso' => $curso->cod_curso,
                    'nm_serie' => $def['nm_serie'],
                ],
                [
                    'etapa_curso' => $def['etapa_curso'],
                    'carga_horaria' => EducacaoInfantilDefinicoes::CARGA_HORARIA,
                    'dias_letivos' => EducacaoInfantilDefinicoes::DIAS_LETIVOS,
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
                'carga_horaria' => EducacaoInfantilDefinicoes::CARGA_HORARIA,
                'dias_letivos' => EducacaoInfantilDefinicoes::DIAS_LETIVOS,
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
    private function desativarSeriesDoOutroPadrao(LegacyCourse $curso, array $seriesAtivas, ?int $anoTurmas = null): void
    {
        $nomesAtivos = array_map(fn (LegacyGrade $g) => $g->nm_serie, $seriesAtivas);
        $nomesOutroPadrao = EducacaoInfantilDefinicoes::seriesOutroPadraoParaDesativar($this->padrao);
        $nomesSeriesPadraoAtivo = array_column(EducacaoInfantilDefinicoes::series($this->padrao), 'nm_serie');

        $candidatas = LegacyGrade::query()
            ->where('ref_cod_curso', $curso->cod_curso)
            ->where('ativo', 1)
            ->whereNotIn('nm_serie', $nomesAtivos)
            ->get();

        foreach ($candidatas as $grade) {
            $nome = $grade->nm_serie;
            $ehDoOutroPadrao = in_array($nome, $nomesOutroPadrao, true)
                || !in_array($nome, $nomesSeriesPadraoAtivo, true);

            if (!$ehDoOutroPadrao) {
                continue;
            }

            $queryTurmas = LegacySchoolClass::query()
                ->where('ref_ref_cod_serie', $grade->cod_serie)
                ->where('ref_cod_curso', $curso->cod_curso)
                ->where('ativo', 1);

            if ($anoTurmas !== null) {
                $queryTurmas->where('ano', $anoTurmas);
            }

            $turmasAtivas = $queryTurmas->count();

            if ($turmasAtivas > 0) {
                $anoMsg = $anoTurmas !== null ? " no ano {$anoTurmas}" : '';
                $this->artisan?->warn(
                    "Série «{$nome}» (cod_serie={$grade->cod_serie}) mantida ativa: {$turmasAtivas} turma(s) ativa(s){$anoMsg}. Migre enturmações antes de desativar."
                );

                continue;
            }

            $grade->update(['ativo' => 0]);
            $this->artisan?->line("Série «{$nome}» desativada (padrão alternativo, sem turmas ativas".($anoTurmas !== null ? " em {$anoTurmas}" : '').').');
        }
    }

    private function criarTurmaInfantilSeNecessario(
        LegacySchool $school,
        LegacyCourse $curso,
        LegacyGrade $grade,
        int $ano,
        LegacySchoolClassType $turmaTipo,
        LegacyPeriod $turmaTurno
    ): void {
        $vinculoEscolaSerie = DB::table('pmieducar.escola_serie')
            ->where('ref_cod_escola', $school->cod_escola)
            ->where('ref_cod_serie', $grade->cod_serie)
            ->where('ativo', 1)
            ->exists();

        if (!$vinculoEscolaSerie) {
            $this->artisan?->warn(
                "Escola {$school->cod_escola}: sem vínculo escola/série para «{$grade->nm_serie}»; turma {$ano} não criada."
            );

            return;
        }

        $nmTurma = $grade->nm_serie.' - '.$ano;
        $sglTurma = EducacaoInfantilDefinicoes::siglaTurma($grade->nm_serie, $ano);

        LegacySchoolClass::firstOrCreate(
            [
                'ref_ref_cod_escola' => $school->cod_escola,
                'ref_ref_cod_serie' => $grade->cod_serie,
                'ref_cod_curso' => $curso->cod_curso,
                'ano' => $ano,
            ],
            [
                'ref_usuario_cad' => self::USUARIO_CAD,
                'nm_turma' => $nmTurma,
                'sgl_turma' => $sglTurma,
                'max_aluno' => 40,
                'ref_cod_turma_tipo' => $turmaTipo->cod_turma_tipo,
                'turma_turno_id' => $turmaTurno->id,
                'ref_cod_instituicao' => (int) $school->ref_cod_instituicao,
                'multiseriada' => false,
                'visivel' => true,
                'ativo' => 1,
                'dias_semana' => [2, 3, 4, 5, 6],
            ]
        );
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

            EscolaSerieDisciplinaVinculo::sincronizar(
                (int) $school->cod_escola,
                (int) $grade->cod_serie,
                (int) $disciplina->id,
                $anosPg
            );
        }
    }

    /** @param array<int> $anos */
    private function gerarTurmas(array $anos): void
    {
        $instituicaoIds = EducacaoInfantilInstituicaoResolver::ids();
        $this->gerarTurmasInfantilNosAnos($instituicaoIds, $anos);
    }

    /** @param array<int> $anos */
    private function anosLetivosParaPg(array $anos): string
    {
        return '{'.implode(',', $anos).'}';
    }
}
