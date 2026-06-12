<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

final class CursosMunicipaisRevisaoResultado
{
    public int $nomesNormalizados = 0;

    public int $cursosDesativados = 0;

    public int $vinculosMigrados = 0;

    /** @var list<string> */
    public array $avisos = [];

    /** @var list<string> */
    public array $duplicatasPendentes = [];
}
