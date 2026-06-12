<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use Illuminate\Console\Command;

/**
 * @deprecated Use {@see AtividadesComplementaresPreparacaoService} (curso AC dedicado, não EF).
 */
final class AtividadesComplementaresFundamentalPreparacaoService
{
    public function __construct(
        private readonly ?Command $command = null,
    ) {}

    /**
     * @param  array<int>  $instituicaoIds
     * @param  list<int>  $anosLetivos
     * @param  list<string>  $nomesCursoFundamental  ignorado — mantido por compatibilidade
     * @param  list<array{nm_serie: string, etapa_curso: int}>  $faixasEtarias
     */
    public function aplicar(
        array $instituicaoIds,
        array $anosLetivos,
        array $nomesCursoFundamental = [],
        array $faixasEtarias = AtividadesComplementaresPreparacaoService::FAIXAS_ETARIAS_PADRAO,
        bool $dryRun = false,
    ): AtividadesComplementaresPreparacaoResultado {
        return (new AtividadesComplementaresPreparacaoService($this->command))->aplicar(
            instituicaoIds: $instituicaoIds,
            anosLetivos: $anosLetivos,
            faixasEtarias: $faixasEtarias,
            dryRun: $dryRun,
        );
    }
}
