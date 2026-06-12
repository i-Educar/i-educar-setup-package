<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

final class EjaPreparacaoResultado
{
    public int $cursosEjaGarantidos = 0;

    public int $seriesEjaGarantidas = 0;

    public int $escolaAnoLetivoGarantidos = 0;

    public int $escolaCursoGarantidos = 0;

    public int $escolaSerieGarantidos = 0;

    public int $regrasSerieAnoGarantidas = 0;

    /** @var list<string> */
    public array $avisos = [];
}
