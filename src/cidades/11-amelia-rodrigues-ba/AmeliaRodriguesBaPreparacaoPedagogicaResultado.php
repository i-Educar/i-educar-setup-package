<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\AmeliaRodriguesBa;

use iEducar\Packages\BuritiSetup\Shared\AeePreparacaoResultado;
use iEducar\Packages\BuritiSetup\Shared\AtividadesComplementaresPreparacaoResultado;
use iEducar\Packages\BuritiSetup\Shared\CursosMunicipaisRevisaoResultado;

final class AmeliaRodriguesBaPreparacaoPedagogicaResultado
{
    public ?CursosMunicipaisRevisaoResultado $cursos = null;

    public ?AeePreparacaoResultado $aee = null;

    public ?AtividadesComplementaresPreparacaoResultado $acFundamental = null;

    public int $escolasCsvSincronizadas = 0;
}
