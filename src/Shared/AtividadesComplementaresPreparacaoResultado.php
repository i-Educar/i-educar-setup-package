<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

final class AtividadesComplementaresPreparacaoResultado
{
    public int $cursosFundamentalEncontrados = 0;

    public int $escolaCursoGarantidos = 0;

    public int $escolaSerieGarantidos = 0;

    public int $regrasSerieAnoGarantidas = 0;

    public int $disciplinasBnccGarantidas = 0;

    /** @var list<string> */
    public array $avisos = [];
}
