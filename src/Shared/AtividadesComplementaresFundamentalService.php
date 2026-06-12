<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use App\Models\LegacySchoolClass;
use iEducar\Modules\Educacenso\Model\TipoAtendimentoTurma;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Atividades complementares: curso dedicado (multisseriado), matrícula separada do EF.
 */
final class AtividadesComplementaresFundamentalService
{
    public function __construct(
        private readonly ?Command $command = null,
    ) {}

    /**
     * @param  array<int>  $instituicaoIds
     * @param  list<int>  $anosLetivos
     * @param  list<array{nm_serie: string, etapa_curso: int}>  $faixasEtarias
     */
    public function aplicarPreparacaoCursoInep(
        array $instituicaoIds,
        array $anosLetivos,
        array $faixasEtarias = AtividadesComplementaresPreparacaoService::FAIXAS_ETARIAS_PADRAO,
        string $nomeCursoAc = AtividadesComplementaresPreparacaoService::CURSO_NOME,
        bool $dryRun = false,
    ): AtividadesComplementaresPreparacaoResultado {
        return (new AtividadesComplementaresPreparacaoService($this->command))->aplicar(
            instituicaoIds: $instituicaoIds,
            anosLetivos: $anosLetivos,
            nomeCurso: $nomeCursoAc,
            faixasEtarias: $faixasEtarias,
            dryRun: $dryRun,
        );
    }

    /**
     * Remove AC indevida de turmas do Ensino Fundamental (modelo antigo 0+4 no EF).
     *
     * @param  array<int>  $instituicaoIds
     * @param  list<int>  $anosLetivos
     * @param  list<string>  $nomesCursoFundamental
     */
    public function limparAcDeTurmasEnsinoFundamental(
        array $instituicaoIds,
        array $anosLetivos,
        array $nomesCursoFundamental = [],
    ): int {
        if ($instituicaoIds === []) {
            return 0;
        }

        $nomesEf = $nomesCursoFundamental !== []
            ? $nomesCursoFundamental
            : [CursosBnccMetadados::CURSO_FUNDAMENTAL, 'Ensino Fundamental', 'Ensino fundamental'];

        $anos = array_values(array_unique(array_map('intval', $anosLetivos)));

        $turmas = LegacySchoolClass::query()
            ->where('ativo', 1)
            ->whereIn('ano', $anos)
            ->whereHas('school', fn ($q) => $q->whereIn('ref_cod_instituicao', $instituicaoIds)->where('ativo', 1))
            ->whereHas('course', function ($q) use ($nomesEf) {
                $q->where('ativo', 1)->where(function ($sub) use ($nomesEf) {
                    foreach ($nomesEf as $nome) {
                        $sub->orWhereRaw('upper(nm_curso) = upper(?)', [$nome]);
                    }
                });
            })
            ->get(['cod_turma', 'tipo_atendimento', 'atividades_complementares', 'nm_turma']);

        $limpas = 0;

        foreach ($turmas as $turma) {
            $tipos = array_map('intval', transformStringFromDBInArray($turma->tipo_atendimento) ?? []);
            $tinhaAc = in_array(TipoAtendimentoTurma::ATIVIDADE_COMPLEMENTAR, $tipos, true);
            $tinhaInep = transformStringFromDBInArray($turma->atividades_complementares) !== null
                && transformStringFromDBInArray($turma->atividades_complementares) !== [];

            if (!$tinhaAc && !$tinhaInep) {
                continue;
            }

            $tipos = array_values(array_filter(
                $tipos,
                fn (int $t) => $t !== TipoAtendimentoTurma::ATIVIDADE_COMPLEMENTAR
            ));

            if (!in_array(TipoAtendimentoTurma::CURRICULAR_ETAPA_ENSINO, $tipos, true)) {
                $tipos[] = TipoAtendimentoTurma::CURRICULAR_ETAPA_ENSINO;
            }

            sort($tipos);

            DB::table('pmieducar.turma')
                ->where('cod_turma', $turma->cod_turma)
                ->update([
                    'tipo_atendimento' => transformDBArrayInString($tipos),
                    'atividades_complementares' => transformDBArrayInString([]),
                ]);

            $limpas++;
        }

        if ($limpas > 0) {
            $this->command?->info(sprintf(
                '[AC] %d turma(s) EF tiveram AC removida (use o curso «%s» com turma multisseriada).',
                $limpas,
                AtividadesComplementaresPreparacaoService::CURSO_NOME
            ));
        }

        return $limpas;
    }

    /**
     * Ajusta códigos INEP e tipo de atendimento em turmas do curso AC (não cria turmas).
     *
     * @param  array<int>  $instituicaoIds
     * @param  list<int>  $atividadesObrigatorias
     * @param  array<int, array{artes?: int, esportes?: int}>  $flexiveisPorEscola
     * @param  list<string>  $nomesCursoAc
     */
    public function aplicarNasTurmas(
        array $instituicaoIds,
        array $atividadesObrigatorias,
        array $flexiveisPorEscola = [],
        array $nomesCursoAc = [],
        ?int $anoLetivo = null,
        bool $conjuntoFechadoRede = true,
        ?array $anosLetivos = null,
    ): int {
        if ($instituicaoIds === []) {
            return 0;
        }

        $obrigatorias = AtividadesComplementaresInepCodigos::sanitizar($atividadesObrigatorias);
        if ($obrigatorias === []) {
            $this->command?->error('[AC] Nenhuma atividade obrigatória válida no catálogo INEP.');

            return 0;
        }

        $nomesCurso = $nomesCursoAc !== []
            ? $nomesCursoAc
            : [AtividadesComplementaresPreparacaoService::CURSO_NOME, 'Atividades Complementares'];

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
                        $sub->orWhereRaw('upper(nm_curso) = upper(?)', [$nome])
                            ->orWhereRaw('upper(nm_curso) like upper(?)', ['%ATIVIDADE%COMPLEMENTAR%']);
                    }
                });
            })
            ->get(['cod_turma', 'ref_ref_cod_escola', 'tipo_atendimento', 'atividades_complementares', 'nm_turma']);

        $atualizadas = 0;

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
                    '[AC] Turma %s (escola %d): %s',
                    $turma->nm_turma ?? $turma->cod_turma,
                    $codEscola,
                    $e->getMessage()
                ));

                continue;
            }

            $tipos = [TipoAtendimentoTurma::ATIVIDADE_COMPLEMENTAR];
            $tiposAtuais = array_map('intval', transformStringFromDBInArray($turma->tipo_atendimento) ?? []);
            sort($tiposAtuais);
            $tiposOrdenados = $tipos;
            sort($tiposOrdenados);
            $tiposAlterados = $tiposAtuais !== $tiposOrdenados;

            if ($atividades === null && !$tiposAlterados) {
                continue;
            }

            $alvo = $atividades ?? AtividadesComplementaresInepCodigos::montarConjuntoRede(
                $obrigatorias,
                $flex['artes'] ?? null,
                $flex['esportes'] ?? null,
            );

            if ($atividades === null && $tiposAlterados) {
                $gravadoBruto = array_map('intval', transformStringFromDBInArray($turma->atividades_complementares) ?? []);
                if (!AtividadesComplementaresInepCodigos::registroPrecisaRegravacao($gravadoBruto, $alvo)) {
                    $alvo = AtividadesComplementaresInepCodigos::sanitizar($gravadoBruto);
                }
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
            '[AC] %d turma(s) do curso AC (ano(s) %s) com tipo 4 e INEP (%s).',
            $atualizadas,
            implode(', ', array_map('strval', $anos)),
            implode(', ', array_map('strval', $obrigatorias))
        ));

        if ($flexiveisPorEscola === []) {
            $this->command?->line(
                '  Artes e Esportes: escola escolhe no cadastro da turma multisseriada (catálogo INEP municipal).'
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
     * @return list<int>|null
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
            }

            sort($novas);
        }

        $gravadoBruto = array_map('intval', transformStringFromDBInArray($atividadesAtuais) ?? []);

        if (!AtividadesComplementaresInepCodigos::registroPrecisaRegravacao($gravadoBruto, $novas)) {
            return null;
        }

        return $novas;
    }
}
