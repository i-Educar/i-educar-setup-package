<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

final class AeePreparacaoResultado
{
    public int $cursosAeeGarantidos = 0;

    public int $seriesAeeGarantidas = 0;

    public int $escolaAnoLetivoGarantidos = 0;

    public int $escolaCursoGarantidos = 0;

    public int $escolaSerieGarantidos = 0;

    /** @var list<string> */
    public array $avisos = [];
}
