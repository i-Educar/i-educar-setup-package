<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use App\Models\LegacySchoolClass;
use iEducar\Modules\Educacenso\Model\TipoAtendimentoTurma;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Aplica atividades complementares Educacenso em turmas do Ensino Fundamental.
 */
final class AtividadesComplementaresFundamentalService
{
    public function __construct(
        private readonly ?Command $command = null,
    ) {}

    /**
     * @param  list<int>  $instituicaoIds
     * @param  list<int>  $atividadesObrigatorias  códigos INEP (ex.: 31016, 31001)
     * @param  array<int, array{artes?: int, esportes?: int}>  $flexiveisPorEscola
     * @param  list<string>  $nomesCursoFundamental  aliases do curso EF na instituição
     */
    public function aplicar(
        array $instituicaoIds,
        array $atividadesObrigatorias,
        array $flexiveisPorEscola = [],
        array $nomesCursoFundamental = [],
        ?int $anoLetivo = null,
    ): int {
        if ($instituicaoIds === []) {
            return 0;
        }

        $nomesCurso = $nomesCursoFundamental !== []
            ? $nomesCursoFundamental
            : [CursosBnccMetadados::CURSO_FUNDAMENTAL, 'Ensino Fundamental', 'Ensino fundamental'];

        $ano = $anoLetivo ?? (int) date('Y');

        $turmas = LegacySchoolClass::query()
            ->where('ativo', 1)
            ->where('ano', $ano)
            ->whereHas('school', fn ($q) => $q->whereIn('ref_cod_instituicao', $instituicaoIds)->where('ativo', 1))
            ->whereHas('course', function ($q) use ($nomesCurso) {
                $q->where('ativo', 1)->where(function ($sub) use ($nomesCurso) {
                    foreach ($nomesCurso as $nome) {
                        $sub->orWhereRaw('upper(nm_curso) = upper(?)', [$nome]);
                    }
                });
            })
            ->get(['cod_turma', 'ref_ref_cod_escola', 'tipo_atendimento', 'atividades_complementares', 'nm_turma']);

        $atualizadas = 0;

        foreach ($turmas as $turma) {
            $codEscola = (int) $turma->ref_ref_cod_escola;
            $flex = $flexiveisPorEscola[$codEscola] ?? [];

            $atividades = $this->montarAtividadesTurma(
                $turma->atividades_complementares,
                $atividadesObrigatorias,
                $flex['artes'] ?? null,
                $flex['esportes'] ?? null,
            );

            if ($atividades === null) {
                continue;
            }

            $tipos = $this->montarTiposAtendimento($turma->tipo_atendimento);

            DB::table('pmieducar.turma')
                ->where('cod_turma', $turma->cod_turma)
                ->update([
                    'tipo_atendimento' => transformDBArrayInString($tipos),
                    'atividades_complementares' => transformDBArrayInString($atividades),
                ]);

            $atualizadas++;
        }

        $this->command?->info(sprintf(
            '[AtividadesComplementaresFundamental] %d turma(s) EF (ano %d) com AC obrigatórias da rede.',
            $atualizadas,
            $ano
        ));

        return $atualizadas;
    }

    /**
     * @return list<int>|null null se nada a gravar
     */
    private function montarAtividadesTurma(
        mixed $atividadesAtuais,
        array $obrigatorias,
        ?int $artes,
        ?int $esportes,
    ): ?array {
        $existentes = transformStringFromDBInArray($atividadesAtuais) ?? [];
        $existentes = array_map('intval', $existentes);

        $novas = array_values(array_unique(array_merge(
            $obrigatorias,
            $artes !== null ? [$artes] : [],
            $esportes !== null ? [$esportes] : [],
            $existentes,
        )));

        if (count($novas) > 6) {
            $prioridade = array_values(array_unique(array_merge(
                $obrigatorias,
                $artes !== null ? [$artes] : [],
                $esportes !== null ? [$esportes] : [],
            )));
            $restante = array_values(array_diff($existentes, $prioridade));
            $novas = array_slice(array_merge($prioridade, $restante), 0, 6);
            $this->command?->warn(
                '[AtividadesComplementaresFundamental] Turma com mais de 6 AC; mantidas obrigatórias + flexíveis e truncado.'
            );
        }

        sort($novas);

        if ($novas === []) {
            return null;
        }

        if ($novas === $existentes) {
            return null;
        }

        return $novas;
    }

    /**
     * Garante Curricular + Atividade complementar para habilitar o campo no cadastro/Censo.
     *
     * @return list<int>
     */
    private function montarTiposAtendimento(mixed $tiposAtuais): array
    {
        $tipos = transformStringFromDBInArray($tiposAtuais) ?? [];
        $tipos = array_map('intval', $tipos);

        if (!in_array(TipoAtendimentoTurma::CURRICULAR_ETAPA_ENSINO, $tipos, true)) {
            $tipos[] = TipoAtendimentoTurma::CURRICULAR_ETAPA_ENSINO;
        }

        if (!in_array(TipoAtendimentoTurma::ATIVIDADE_COMPLEMENTAR, $tipos, true)) {
            $tipos[] = TipoAtendimentoTurma::ATIVIDADE_COMPLEMENTAR;
        }

        sort($tipos);

        return $tipos;
    }
}
