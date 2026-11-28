<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Database\Seeders\Setup;

use App\Models\LegacyGeneralConfiguration;
use App\Models\LegacyInstitution;
use App\Models\LegacyOrganization;
use App\Models\LegacyPerson;
use App\Models\LegacySchool;
use App\Models\SchoolInep;
use App\Setting;
use iEducar\Modules\Educacenso\Model\DependenciaAdministrativaEscola;
use iEducar\Modules\Educacenso\Model\Regulamentacao;
use iEducar\Modules\Educacenso\Model\SituacaoFuncionamento;
use iEducar\Packages\BuritiSetup\Shared\LogomarcaModelo;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Cidade modelo do `ieducar:setup` sem slug municipal.
 * Uma nova execução substitui a identidade, a logomarca e a escola modelo.
 */
class CidadeModeloSeeder extends Seeder
{
    private const USUARIO_CAD = 1;

    private const INEP = 99000001;

    private const CIDADE = 'Modelópolis';

    private const UF = 'DF';

    private const ESCOLA = 'Escola Municipal Modelo';

    public function run(): void
    {
        $instituicao = LegacyInstitution::query()->orderBy('cod_instituicao')->first();

        if ($instituicao === null) {
            $this->command?->error('Nenhuma instituição encontrada. Rode as migrations antes do setup.');

            return;
        }

        $binario = LogomarcaModelo::png();
        $arquivos = LogomarcaModelo::gravar($binario);
        $url = '/intranet/imagens/' . LogomarcaModelo::ARQUIVO;

        DB::transaction(function () use ($instituicao, $url): void {
            $instituicao->update([
                'nm_instituicao' => 'Prefeitura Municipal de ' . self::CIDADE,
                'ref_sigla_uf' => self::UF,
                'cidade' => self::CIDADE,
                'cep' => 70040902,
                'bairro' => 'Centro',
                'logradouro' => 'Praça do Município Modelo',
                'nm_responsavel' => 'Gestão Modelo',
            ]);

            LegacyGeneralConfiguration::query()->updateOrCreate(
                ['ref_cod_instituicao' => $instituicao->getKey()],
                [
                    'ieducar_entity_name' => 'Secretaria Municipal de Educação de ' . self::CIDADE,
                    'ieducar_image' => $url,
                    'ieducar_internal_footer' => '<p>Prefeitura Municipal de ' . self::CIDADE . ' — cadastro modelo para teste.</p>',
                ]
            );

            Setting::query()
                ->where('key', 'legacy.report.logo_file_name')
                ->update(['value' => LogomarcaModelo::ARQUIVO]);

            $this->escola((int) $instituicao->getKey());
        });

        $this->command?->info('Cidade modelo: ' . self::CIDADE . '/' . self::UF . '. Logomarca: ' . $url);
        foreach ($arquivos as $arquivo) {
            $this->command?->line('  ' . $arquivo);
        }
    }

    private function escola(int $instituicaoId): void
    {
        $inep = SchoolInep::query()->where('cod_escola_inep', self::INEP)->first();
        $escola = $inep !== null
            ? LegacySchool::query()->whereKey($inep->cod_escola)->first()
            : null;

        // Rede já povoada (ex.: Laguna) pode ter reutilizado o CNPJ modelo sem o INEP.
        if ($escola === null) {
            $org = LegacyOrganization::query()->where('cnpj', '99000000000191')->first();
            if ($org !== null) {
                $escola = LegacySchool::query()->where('ref_idpes', $org->getKey())->first();
            }
        }

        if ($escola !== null) {
            LegacyPerson::query()->whereKey($escola->ref_idpes)->update([
                'nome' => self::ESCOLA,
                'email' => 'escola.modelo@exemplo.test',
            ]);
            LegacyOrganization::query()->whereKey($escola->ref_idpes)->update([
                'fantasia' => self::ESCOLA,
                'cnpj' => '99000000000191',
            ]);
            $escola->update([
                'ativo' => 1,
                'ref_cod_instituicao' => $instituicaoId,
                'sigla' => 'EMM',
            ]);
            SchoolInep::query()->updateOrCreate(
                ['cod_escola' => $escola->getKey()],
                [
                    'cod_escola_inep' => self::INEP,
                    'nome_inep' => self::ESCOLA,
                    'fonte' => 'CIDADE_MODELO',
                ]
            );

            return;
        }

        $pessoa = LegacyPerson::query()->create([
            'nome' => self::ESCOLA,
            'tipo' => 'J',
            'situacao' => 'A',
            'origem_gravacao' => 'M',
            'operacao' => 'I',
            'email' => 'escola.modelo@exemplo.test',
            'data_cad' => now(),
        ]);

        LegacyOrganization::query()->create([
            'idpes' => $pessoa->getKey(),
            'cnpj' => '99000000000191',
            'insc_estadual' => 0,
            'origem_gravacao' => 'M',
            'idpes_cad' => self::USUARIO_CAD,
            'data_cad' => now(),
            'operacao' => 'I',
            'fantasia' => self::ESCOLA,
        ]);

        $escola = LegacySchool::query()->create([
            'ref_usuario_cad' => self::USUARIO_CAD,
            'ref_cod_instituicao' => $instituicaoId,
            'sigla' => 'EMM',
            'ref_idpes' => $pessoa->getKey(),
            'ativo' => 1,
            'situacao_funcionamento' => SituacaoFuncionamento::EM_ATIVIDADE,
            'dependencia_administrativa' => DependenciaAdministrativaEscola::MUNICIPAL,
            'regulamentacao' => Regulamentacao::SIM,
            'zona_localizacao' => 1,
            'nao_ha_funcionarios_para_funcoes' => true,
            'data_cadastro' => now(),
        ]);

        SchoolInep::query()->updateOrCreate(
            ['cod_escola' => $escola->getKey()],
            [
                'cod_escola_inep' => self::INEP,
                'nome_inep' => self::ESCOLA,
                'fonte' => 'CIDADE_MODELO',
            ]
        );
    }
}
