<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

final class EducacaoInfantilMigracaoTurmasResultado
{
    public int $migradas = 0;

    public int $desativadas = 0;

    public int $conflitos = 0;

    /** Turmas vazias na série destino desativadas para liberar migração. */
    public int $conflitosResolvidos = 0;

    public int $ignoradas = 0;
}
