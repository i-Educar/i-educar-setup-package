<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

final class CadastroEscolarMetadadosResultado
{
    public int $seriesAtualizadas = 0;

    public int $turmasAtualizadas = 0;

    public int $cursosAtualizados = 0;

    public int $escolaSerieAtualizados = 0;

    public int $escolaCursoAtualizados = 0;

    public int $anosLetivosEscolaGarantidos = 0;

    /** @var list<string> */
    public array $avisos = [];
}
