<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

final class ContinuidadeLetivaResultado
{
    public int $anosLetivosGarantidos = 0;

    public int $matriculasEncerradasAprovadas = 0;

    public int $matriculasSerieRealinhadas = 0;

    public int $sequenciasLegadasCriadas = 0;

    public int $turmasGeradas = 0;

    public ?AnoLetivoVazioResultado $anoVazio = null;

    /** @var list<string> */
    public array $avisos = [];
}
