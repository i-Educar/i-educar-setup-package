<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

final class CursosFluxoAuditoriaResultado
{
    public int $cursosAuditados = 0;

    public int $cursosComProblemas = 0;

    public int $correcoesAplicadas = 0;

    /** @var list<string> */
    public array $problemas = [];

    /** @var list<string> */
    public array $correcoes = [];

    /** @var list<string> */
    public array $ok = [];
}
