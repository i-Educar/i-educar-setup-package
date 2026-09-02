<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

final class TipoBoletimTurmasResultado
{
    public int $turmasAnalisadas = 0;

    public int $turmasAtualizadas = 0;

    public int $turmasJaConfiguradas = 0;

    /** @var list<string> */
    public array $avisos = [];
}
