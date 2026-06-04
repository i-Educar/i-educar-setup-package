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
     * @param  array<int>  $instituicaoIds
     * @param  list<int>  $anosLetivos
     * @param  list<string>  $nomesCursoFundamental
     */
    public function aplicarPreparacaoCursoInep(
        array $instituicaoIds,
        array $anosLetivos,
        array $nomesCursoFundamental = [],
        bool $dryRun = false,
    ): AtividadesComplementaresPreparacaoResultado {
        return (new AtividadesComplementaresFundamentalPreparacaoService($this->command))->aplicar(
            instituicaoIds: $instituicaoIds,
            anosLetivos: $anosLetivos,
            nomesCursoFundamental: $nomesCursoFundamental,
            dryRun: $dryRun,
        );
    }

    /**
     * Grava códigos INEP e tipo de atendimento nas turmas EF existentes (não cria turmas).
     *
     * @param  array<int>  $instituicaoIds
     * @param  list<int>  $atividadesObrigatorias  códigos INEP (ex.: 31016, 31001)
     * @param  array<int, array{artes?: int, esportes?: int}>  $flexiveisPorEscola
     * @param  list<string>  $nomesCursoFundamental  aliases do curso EF na instituição
     * @param  bool  $conjuntoFechadoRede  se true, grava só obrigatórias + flexíveis válidas INEP (remove legado/incorretas)
     * @param  int|null  $anoLetivo  um ano (ignorado se $anosLetivos informado)
     * @param  list<int>|null  $anosLetivos  vários anos (ex.: 2025 e 2026) para corrigir legado já gravado
     */
    public function aplicarNasTurmas(
        array $instituicaoIds,
        array $atividadesObrigatorias,
        array $flexiveisPorEscola = [],
        array $nomesCursoFundamental = [],
        ?int $anoLetivo = null,
        bool $conjuntoFechadoRede = true,
        ?array $anosLetivos = null,
    ): int {
        if ($instituicaoIds === []) {
            return 0;
        }

        $obrigatorias = AtividadesComplementaresInepCodigos::sanitizar($atividadesObrigatorias);
        if ($obrigatorias === []) {
            $this->command?->error('[AtividadesComplementaresFundamental] Nenhuma atividade obrigatória válida no catálogo INEP.');

            return 0;
        }

        $nomesCurso = $nomesCursoFundamental !== []
            ? $nomesCursoFundamental
            : [CursosBnccMetadados::CURSO_FUNDAMENTAL, 'Ensino Fundamental', 'Ensino fundamental'];

        $anos = $anosLetivos !== null && $anosLetivos !== []
            ? array_values(array_unique(array_map('intval', $anosLetivos)))
            : [$anoLetivo ?? (int) date('Y')];

        $turmas = LegacySchoolClass::query()
            ->where('ativo', 1)
            ->whereIn('ano', $anos)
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
        $removidasLegado = 0;

        foreach ($turmas as $turma) {
            $codEscola = (int) $turma->ref_ref_cod_escola;
            $flex = $flexiveisPorEscola[$codEscola] ?? [];

            try {
                $atividades = $this->montarAtividadesTurma(
                    $turma->atividades_complementares,
                    $obrigatorias,
                    $flex['artes'] ?? null,
                    $flex['esportes'] ?? null,
                    $conjuntoFechadoRede,
                );
            } catch (\InvalidArgumentException $e) {
                $this->command?->warn(sprintf(
                    '[AtividadesComplementaresFundamental] Turma %s (escola %d): %s',
                    $turma->nm_turma ?? $turma->cod_turma,
                    $codEscola,
                    $e->getMessage()
                ));

                continue;
            }

            $tipos = $this->montarTiposAtendimento($turma->tipo_atendimento);
            $tiposAtuais = array_map('intval', transformStringFromDBInArray($turma->tipo_atendimento) ?? []);
            sort($tiposAtuais);
            $tiposOrdenados = $tipos;
            sort($tiposOrdenados);
            $tiposAlterados = $tiposAtuais !== $tiposOrdenados;

            if ($atividades === null && !$tiposAlterados) {
                continue;
            }

            $gravadoBruto = array_map('intval', transformStringFromDBInArray($turma->atividades_complementares) ?? []);
            $alvo = $atividades ?? AtividadesComplementaresInepCodigos::montarConjuntoRede(
                $obrigatorias,
                $flex['artes'] ?? null,
                $flex['esportes'] ?? null,
            );

            if (
                $atividades !== null
                && AtividadesComplementaresInepCodigos::registroPrecisaRegravacao($gravadoBruto, $alvo)
            ) {
                $removidasLegado++;
            }

            if (
                $atividades === null
                && $tiposAlterados
                && !AtividadesComplementaresInepCodigos::registroPrecisaRegravacao($gravadoBruto, $alvo)
            ) {
                $alvo = AtividadesComplementaresInepCodigos::sanitizar($gravadoBruto);
            }

            DB::table('pmieducar.turma')
                ->where('cod_turma', $turma->cod_turma)
                ->update([
                    'tipo_atendimento' => transformDBArrayInString($tipos),
                    'atividades_complementares' => transformDBArrayInString($alvo),
                ]);

            $atualizadas++;
        }

        $this->command?->info(sprintf(
            '[AtividadesComplementaresFundamental] %d turma(s) EF (ano(s) %s) com AC INEP da rede (%s).',
            $atualizadas,
            implode(', ', array_map('strval', $anos)),
            implode(', ', array_map('strval', $obrigatorias))
        ));

        if ($removidasLegado > 0) {
            $this->command?->line(sprintf(
                '  %d turma(s) tiveram códigos inválidos ou legados removidos (ex.: 31002 → 31016).',
                $removidasLegado
            ));
        }

        if ($flexiveisPorEscola === []) {
            $this->command?->warn(
                '  Artes e Esportes flexíveis não configurados por escola — turmas ficam só com Acompanhamento Pedagógico (Linguagens + Matemática). '
                .'Preencha atividadesFlexiveisPorEscola() para completar as 4 AC.'
            );
        }

        return $atualizadas;
    }

    /** @deprecated Use {@see aplicarNasTurmas()} */
    public function aplicar(
        array $instituicaoIds,
        array $atividadesObrigatorias,
        array $flexiveisPorEscola = [],
        array $nomesCursoFundamental = [],
        ?int $anoLetivo = null,
        bool $conjuntoFechadoRede = true,
        ?array $anosLetivos = null,
    ): int {
        return $this->aplicarNasTurmas(
            $instituicaoIds,
            $atividadesObrigatorias,
            $flexiveisPorEscola,
            $nomesCursoFundamental,
            $anoLetivo,
            $conjuntoFechadoRede,
            $anosLetivos,
        );
    }

    /**
     * @return list<int>|null null se nada a gravar
     */
    private function montarAtividadesTurma(
        mixed $atividadesAtuais,
        array $obrigatorias,
        ?int $artes,
        ?int $esportes,
        bool $conjuntoFechadoRede,
    ): ?array {
        if ($conjuntoFechadoRede) {
            $novas = AtividadesComplementaresInepCodigos::montarConjuntoRede(
                $obrigatorias,
                $artes,
                $esportes,
            );
        } else {
            $existentes = AtividadesComplementaresInepCodigos::sanitizar(
                transformStringFromDBInArray($atividadesAtuais) ?? []
            );

            $novas = array_values(array_unique(array_merge(
                $obrigatorias,
                $artes !== null ? [AtividadesComplementaresInepCodigos::normalizar($artes)] : [],
                $esportes !== null ? [AtividadesComplementaresInepCodigos::normalizar($esportes)] : [],
                $existentes,
            )));

            if (count($novas) > 6) {
                $prioridade = AtividadesComplementaresInepCodigos::montarConjuntoRede(
                    $obrigatorias,
                    $artes,
                    $esportes,
                );
                $restante = array_values(array_diff($existentes, $prioridade));
                $novas = array_slice(array_merge($prioridade, $restante), 0, 6);
                $this->command?->warn(
                    '[AtividadesComplementaresFundamental] Turma com mais de 6 AC; mantidas obrigatórias + flexíveis e truncado.'
                );
            }

            sort($novas);
        }

        $gravadoBruto = array_map('intval', transformStringFromDBInArray($atividadesAtuais) ?? []);

        if (!AtividadesComplementaresInepCodigos::registroPrecisaRegravacao($gravadoBruto, $novas)) {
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
