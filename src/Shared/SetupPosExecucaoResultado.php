<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

final class SetupPosExecucaoResultado
{
    public ?CursosFluxoAuditoriaResultado $auditoria = null;

    public ?TipoBoletimTurmasResultado $tipoBoletim = null;

    public bool $auditoriaExecutada = false;

    public bool $tipoBoletimExecutado = false;
}
