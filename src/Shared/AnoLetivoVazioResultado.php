<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

final class AnoLetivoVazioResultado
{
    public int $turmasDesativadas = 0;

    public int $matriculasDesativadas = 0;

    public int $enturmacoesDesativadas = 0;

    public int $anosEscolaresDesativados = 0;

    public int $modulosRemovidos = 0;

    public int $vinculosCursoAjustados = 0;

    /** @var list<string> */
    public array $avisos = [];
}
