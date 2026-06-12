<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

/**
 * Parâmetros EJA configuráveis por município (curso, séries e anos letivos).
 */
final class EjaMunicipalConfig
{
    /**
     * @param  list<array{
     *   nm_serie: string,
     *   etapa_curso: int,
     *   etapa_educacenso?: int,
     *   subetapa?: string,
     *   concluinte?: int,
     *   idade_inicial?: int,
     *   idade_final?: int,
     *   idade_ideal?: int,
     *   carga_horaria?: int,
     *   dias_letivos?: int
     * }>  $series
     * @param  list<int>  $anosLetivos
     */
    public function __construct(
        public readonly string $cursoNome,
        public readonly array $series,
        public readonly array $anosLetivos,
    ) {}
}
