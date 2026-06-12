<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

final class AtividadesComplementaresPreparacaoResultado
{
    public int $cursosAcGarantidos = 0;

    /** @deprecated Use {@see $cursosAcGarantidos} */
    public int $cursosFundamentalEncontrados = 0;

    public int $seriesAcGarantidas = 0;

    public int $escolaAnoLetivoGarantidos = 0;

    public int $escolaCursoGarantidos = 0;

    public int $escolaSerieGarantidos = 0;

    public int $regrasSerieAnoGarantidas = 0;

    /** @var list<string> */
    public array $avisos = [];
}
