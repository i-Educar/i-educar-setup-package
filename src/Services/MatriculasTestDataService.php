<?php

namespace iEducar\Packages\BuritiSetup\Services;

use App\Models\LegacyDiscipline;
use App\Models\LegacyDisciplineScore;
use App\Models\LegacyEnrollment;
use App\Models\LegacyEvaluationRule;
use App\Models\LegacyGeneralAbsence;
use App\Models\LegacyIndividual;
use App\Models\LegacyPerson;
use App\Models\LegacyRegistration;
use App\Models\LegacyRegistrationScore;
use App\Models\LegacySchool;
use App\Models\LegacySchoolAcademicYear;
use App\Models\LegacySchoolClass;
use App\Models\LegacyDisciplineAbsence;
use App\Models\LegacySchoolGradeDiscipline;
use App\Models\LegacyStudent;
use App\Models\LegacyStudentAbsence;
use Illuminate\Support\Collection;
use RegraAvaliacao_Model_TipoPresenca;

class MatriculasTestDataService
{
    private const USUARIO_CAD = 1;

    /** @var \Faker\Generator|null */
    private $faker = null;

    /**
     * Faker opcional — em production (--no-dev) o helper fake() pode não existir.
     *
     * @return \Faker\Generator|object{randomFloat:callable,numberBetween:callable,randomElement:callable,firstName:callable,lastName:callable,dateTimeBetween:callable}
     */
    private function faker()
    {
        if ($this->faker !== null) {
            return $this->faker;
        }
        if (class_exists(\Faker\Factory::class)) {
            return $this->faker = \Faker\Factory::create('pt_BR');
        }

        // Fallback mínimo sem fakerphp (produção sem require-dev).
        return $this->faker = new class
        {
            public function randomFloat(int $decimals, float $min, float $max): float
            {
                $scale = 10 ** $decimals;

                return round(mt_rand((int) ($min * $scale), (int) ($max * $scale)) / $scale, $decimals);
            }

            public function numberBetween(int $min, int $max): int
            {
                return mt_rand($min, $max);
            }

            /** @param  list<mixed>  $arr */
            public function randomElement(array $arr): mixed
            {
                return $arr[array_rand($arr)];
            }

            public function firstName(): string
            {
                $n = ['Ana', 'Bruno', 'Carla', 'Diego', 'Elena', 'Fábio', 'Gabriela', 'Henrique', 'Iris', 'João', 'Karen', 'Lucas', 'Marina', 'Nicolas', 'Olívia', 'Paulo', 'Rafaela', 'Samuel', 'Tatiana', 'Vinícius'];

                return $n[array_rand($n)];
            }

            public function lastName(): string
            {
                $n = ['Silva', 'Santos', 'Oliveira', 'Souza', 'Rodrigues', 'Ferreira', 'Alves', 'Pereira', 'Lima', 'Gomes', 'Costa', 'Ribeiro', 'Martins', 'Carvalho', 'Rocha'];

                return $n[array_rand($n)];
            }

            public function dateTimeBetween(string $start, string $end): \DateTimeInterface
            {
                $a = strtotime($start) ?: time();
                $b = strtotime($end) ?: time();
                if ($b < $a) {
                    [$a, $b] = [$b, $a];
                }

                return (new \DateTimeImmutable)->setTimestamp(mt_rand($a, $b));
            }
        };
    }

    /** Gera matrículas de teste apenas em anos sem matrículas (por escola). Use --force para ignorar. */
    public function getEscolasAnosVazios(bool $force = false): Collection
    {
        $anosAbertos = LegacySchoolAcademicYear::query()
            ->where('andamento', LegacySchoolAcademicYear::IN_PROGRESS)
            ->where('ativo', 1)
            ->with('school')
            ->get();

        $resultado = collect();
        foreach ($anosAbertos as $eal) {
            if (!$eal->school) {
                continue;
            }
            if (!$force) {
                $existeMatricula = LegacyRegistration::query()
                    ->where('ref_ref_cod_escola', $eal->ref_cod_escola)
                    ->where('ano', $eal->ano)
                    ->where('ativo', 1)
                    ->exists();
                if ($existeMatricula) {
                    continue;
                }
            }
            $resultado->push([
                'school' => $eal->school,
                'ano' => $eal->ano,
            ]);
        }

        return $resultado;
    }

    /** @return Collection<int, LegacySchoolClass> */
    public function getTurmasParaAno(int $schoolId, int $ano): Collection
    {
        return LegacySchoolClass::query()
            ->where('ref_ref_cod_escola', $schoolId)
            ->where('ano', $ano)
            ->where('ativo', 1)
            ->with(['grade', 'course', 'school'])
            ->get();
    }

    /**
     * Cria matrículas, enturmações, notas e faltas para uma turma.
     *
     * @return array{matriculas: int, alunos: int}
     */
    public function popularTurma(LegacySchoolClass $turma, int $quantidade): array
    {
        $vagas = max(0, ($turma->max_aluno ?? 40) - $turma->getTotalEnrolled());
        $criar = min($quantidade, $vagas);
        if ($criar <= 0) {
            return ['matriculas' => 0, 'alunos' => 0];
        }

        $curso = $turma->course;
        $qtdEtapas = $curso ? (int) $curso->qtd_etapas : 4;
        $etapas = range(1, min($qtdEtapas, 4));

        $disciplinas = $this->getDisciplinasTurma($turma);
        $regra = $this->getRegraAvaliacao($turma);
        $tipoFalta = $regra && $regra->tipo_presenca == RegraAvaliacao_Model_TipoPresenca::POR_COMPONENTE
            ? RegraAvaliacao_Model_TipoPresenca::POR_COMPONENTE
            : RegraAvaliacao_Model_TipoPresenca::GERAL;

        $religiaoId = $this->getPrimeiraReligiao();
        $alunosCriados = 0;

        for ($i = 0; $i < $criar; $i++) {
            $student = $this->criarAluno($religiaoId);
            if (!$student) {
                continue;
            }
            $alunosCriados++;

            $matricula = LegacyRegistration::create([
                'ref_cod_aluno' => $student->cod_aluno,
                'ref_ref_cod_serie' => $turma->ref_ref_cod_serie,
                'ref_ref_cod_escola' => $turma->ref_ref_cod_escola,
                'ref_cod_curso' => $turma->ref_cod_curso,
                'ano' => $turma->ano,
                'ref_usuario_cad' => self::USUARIO_CAD,
                'data_matricula' => now(),
                'ultima_matricula' => 1,
                'dependencia' => false,
                'ativo' => 1,
                'aprovado' => \App_Model_MatriculaSituacao::EM_ANDAMENTO,
            ]);

            LegacyEnrollment::create([
                'ref_cod_matricula' => $matricula->cod_matricula,
                'ref_cod_turma' => $turma->cod_turma,
                'sequencial' => 1,
                'sequencial_fechamento' => 1,
                'ref_usuario_cad' => self::USUARIO_CAD,
                'data_enturmacao' => now(),
                'ativo' => 1,
            ]);

            $notaAluno = LegacyRegistrationScore::create([
                'matricula_id' => $matricula->cod_matricula,
            ]);

            foreach ($disciplinas as $disciplina) {
                foreach ($etapas as $etapa) {
                    $nota = (string) $this->faker()->randomFloat(1, 5, 10);
                    LegacyDisciplineScore::create([
                        'nota_aluno_id' => $notaAluno->id,
                        'componente_curricular_id' => $disciplina->id,
                        'nota' => $nota,
                        'nota_arredondada' => $nota,
                        'etapa' => (string) $etapa,
                    ]);
                }
            }

            $faltaAluno = LegacyStudentAbsence::create([
                'matricula_id' => $matricula->cod_matricula,
                'tipo_falta' => $tipoFalta,
            ]);

            foreach ($etapas as $etapa) {
                if ($tipoFalta == RegraAvaliacao_Model_TipoPresenca::GERAL) {
                    LegacyGeneralAbsence::create([
                        'falta_aluno_id' => $faltaAluno->id,
                        'quantidade' => $this->faker()->numberBetween(0, 5),
                        'etapa' => (string) $etapa,
                    ]);
                } else {
                    foreach ($disciplinas as $disciplina) {
                        LegacyDisciplineAbsence::create([
                            'falta_aluno_id' => $faltaAluno->id,
                            'componente_curricular_id' => $disciplina->id,
                            'quantidade' => $this->faker()->numberBetween(0, 5),
                            'etapa' => (string) $etapa,
                        ]);
                    }
                }
            }
        }

        return ['matriculas' => $alunosCriados, 'alunos' => $alunosCriados];
    }

    /** @return Collection<int, LegacyDiscipline> */
    private function getDisciplinasTurma(LegacySchoolClass $turma): Collection
    {
        $disciplinas = $turma->getDisciplines();
        if ($disciplinas->isNotEmpty()) {
            return $disciplinas;
        }

        return LegacySchoolGradeDiscipline::query()
            ->where('ref_ref_cod_escola', $turma->ref_ref_cod_escola)
            ->where('ref_ref_cod_serie', $turma->ref_ref_cod_serie)
            ->whereRaw('? = ANY(anos_letivos)', [$turma->ano])
            ->with('discipline')
            ->get()
            ->pluck('discipline')
            ->filter();
    }

    private function getRegraAvaliacao(LegacySchoolClass $turma): ?LegacyEvaluationRule
    {
        try {
            return $turma->getEvaluationRule($turma->ref_ref_cod_serie);
        } catch (\Throwable) {
            return null;
        }
    }

    private function getPrimeiraReligiao(): ?int
    {
        $id = \App\Models\Religion::query()->value('id');
        if ($id !== null) {
            return (int) $id;
        }
        try {
            return (int) \Illuminate\Support\Facades\DB::table('pmieducar.religions')->value('id');
        } catch (\Throwable) {
            return null;
        }
    }

    private function criarAluno(?int $religiaoId): ?LegacyStudent
    {
        $nome = $this->faker()->firstName() . ' ' . $this->faker()->lastName();
        $sexo = $this->faker()->randomElement(['M', 'F']);

        $person = LegacyPerson::create([
            'nome' => $nome,
            'data_cad' => now(),
            'tipo' => 'F',
            'situacao' => 'A',
            'origem_gravacao' => 'M',
            'operacao' => 'I',
        ]);

        $anoNasc = now()->year - $this->faker()->numberBetween(6, 17);
        $dataNasc = $this->faker()->dateTimeBetween("{$anoNasc}-01-01", "{$anoNasc}-12-31");

        LegacyIndividual::create([
            'idpes' => $person->idpes,
            'data_nasc' => $dataNasc,
            'sexo' => $sexo,
            'operacao' => 'I',
            'origem_gravacao' => 'M',
            'data_cad' => now(),
            'zona_localizacao_censo' => 1,
        ]);

        return LegacyStudent::create([
            'ref_idpes' => $person->idpes,
            'ref_cod_religiao' => $religiaoId,
            'ref_usuario_cad' => self::USUARIO_CAD,
            'tipo_responsavel' => 'a',
            'ativo' => 1,
        ]);
    }
}
