<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

final class EjaSetupResultado
{
    public EjaPreparacaoResultado $preparacao;

    public ?CadastroEscolarMetadadosResultado $metadados = null;

    public ?SequenciaEnturmacaoRevisaoResultado $sequencia = null;

    public function __construct()
    {
        $this->preparacao = new EjaPreparacaoResultado;
    }
}
