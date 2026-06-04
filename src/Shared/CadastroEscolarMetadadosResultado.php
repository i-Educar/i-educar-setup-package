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

    public int $seriesSemCatalogo = 0;

    /** @var list<string> */
    public array $nomesSeriesSemCatalogo = [];

    /** @var list<string> */
    public array $avisos = [];

    public function consolidarAvisos(): void
    {
        if ($this->seriesSemCatalogo > 0) {
            $this->avisos[] = sprintf(
                '%d série(s) sem metadados no catálogo (idade/Educacenso).',
                $this->seriesSemCatalogo
            );
            foreach ($this->nomesSeriesSemCatalogo as $linha) {
                $this->avisos[] = '  · '.$linha;
            }
        }
    }
}
