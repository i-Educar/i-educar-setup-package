<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

final class SeriesSufixoAnoLimpezaResultado
{
    public int $seriesEncontradas = 0;

    public int $seriesRemovidas = 0;

    public int $seriesIgnoradasComAlunos = 0;

    public int $turmasEncontradas = 0;

    public int $turmasDesativadas = 0;

    public int $turmasIgnoradasComAlunos = 0;

    /** @var list<string> */
    public array $avisos = [];

    /** @var list<string> */
    public array $removidas = [];
}
