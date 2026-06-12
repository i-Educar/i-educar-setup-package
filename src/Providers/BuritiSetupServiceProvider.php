<?php

namespace iEducar\Packages\BuritiSetup\Providers;

use iEducar\Packages\BuritiSetup\Console\Commands\IeducarAtividadesComplementaresFundamental;
use iEducar\Packages\BuritiSetup\Console\Commands\IeducarAcessos;
use iEducar\Packages\BuritiSetup\Console\Commands\IeducarCadastroMetadados;
use iEducar\Packages\BuritiSetup\Console\Commands\IeducarContinuidadeLetiva;
use iEducar\Packages\BuritiSetup\Console\Commands\IeducarEja;
use iEducar\Packages\BuritiSetup\Console\Commands\IeducarEnsinoMedio;
use iEducar\Packages\BuritiSetup\Console\Commands\IeducarIdadesReferencia;
use iEducar\Packages\BuritiSetup\Console\Commands\IeducarInfantilPadrao;
use iEducar\Packages\BuritiSetup\Console\Commands\IeducarLimparSeriesSufixoAno;
use iEducar\Packages\BuritiSetup\Console\Commands\IeducarRevisarCursosFluxo;
use iEducar\Packages\BuritiSetup\Console\Commands\IeducarMatriculas;
use iEducar\Packages\BuritiSetup\Console\Commands\IeducarOrganizarRedeAmelia;
use iEducar\Packages\BuritiSetup\Console\Commands\IeducarPreparacaoPedagogicaAmelia;
use iEducar\Packages\BuritiSetup\Console\Commands\IeducarSecretariaEscolarAmelia;
use iEducar\Packages\BuritiSetup\Console\Commands\IeducarSequenciaEnturmacao;
use iEducar\Packages\BuritiSetup\Console\Commands\IeducarSequenciaEnturmacaoRevisar;
use iEducar\Packages\BuritiSetup\Console\Commands\IeducarSetup;
use Illuminate\Support\ServiceProvider;

class BuritiSetupServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $tipoBoletimCompat = dirname(__DIR__) . '/Legacy/compat/register_portabilis_tipo_boletim.php';
        if (is_readable($tipoBoletimCompat)) {
            require_once $tipoBoletimCompat;
        }
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                IeducarSetup::class,
                IeducarInfantilPadrao::class,
                IeducarAcessos::class,
                IeducarMatriculas::class,
                IeducarSequenciaEnturmacao::class,
                IeducarCadastroMetadados::class,
                IeducarSequenciaEnturmacaoRevisar::class,
                IeducarEnsinoMedio::class,
                IeducarEja::class,
                IeducarContinuidadeLetiva::class,
                IeducarIdadesReferencia::class,
                IeducarAtividadesComplementaresFundamental::class,
                IeducarSecretariaEscolarAmelia::class,
                IeducarPreparacaoPedagogicaAmelia::class,
                IeducarOrganizarRedeAmelia::class,
                IeducarLimparSeriesSufixoAno::class,
                IeducarRevisarCursosFluxo::class,
            ]);
        }
    }
}
