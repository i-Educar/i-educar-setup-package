<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

final class SequenciaEnturmacaoRevisaoResultado
{
    public int $ligacoesCriadas = 0;

    /** @var list<string> */
    public array $cursosAdotados = [];

    /** @var list<string> */
    public array $avisos = [];
}
