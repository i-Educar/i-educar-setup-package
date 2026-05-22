<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

final class EnsinoMedioSetupResultado
{
    public bool $configuracaoEscolarExecutada = false;

    public CadastroEscolarMetadadosResultado $metadados;

    public ?SequenciaEnturmacaoRevisaoResultado $sequencia = null;

    public function __construct()
    {
        $this->metadados = new CadastroEscolarMetadadosResultado;
    }
}
