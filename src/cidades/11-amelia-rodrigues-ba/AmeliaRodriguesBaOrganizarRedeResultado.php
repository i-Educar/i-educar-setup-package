<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\AmeliaRodriguesBa;

use iEducar\Packages\BuritiSetup\Shared\ContinuidadeLetivaResultado;

final class AmeliaRodriguesBaOrganizarRedeResultado
{
    public int $turmasAcCorrigidas = 0;

    public int $turmasEfAcRemovidas = 0;

    public int $turmasMetadadosCorrigidas = 0;

    public ?ContinuidadeLetivaResultado $continuidade = null;

    /** @var list<string> */
    public array $avisos = [];
}
