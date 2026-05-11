<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Database\Seeders\Setup;

use App\Models\LegacyEvaluationRule;
use App\Models\LegacyGeneralConfiguration;
use App\Models\LegacyInstitution;
use App\Models\LegacyRoundingTable;
use App\Models\LegacyStageType;
use App\Models\LegacyValueRoundingTable;
use iEducar\Packages\BuritiSetup\JaguaripeBa\JaguaripeBaMunicipalData;
use iEducar\Packages\BuritiSetup\Shared\MunicipalSetupSupport;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Setup municipal Jaguaripe/BA: identidade institucional, regra mista (numérica 5,0 + conceitual),
 * tabela de conceitos IC/EC/C, módulo trimestral, pipeline padrão (config escolar, perfis, AEE, calendário)
 * e usuários SME-Apoio.
 *
 * Execução: `php artisan ieducar:setup jaguaripe-ba`.
 */
class JaguaripeBaSetupSeeder extends Seeder
{
    use MunicipalSetupSupport;

    private const USUARIO_CAD = 1;

    /** @see \RegraAvaliacao_Model_Nota_TipoValor::NUMERICACONCEITUAL */
    private const TIPO_NOTA_MISTA = 3;

    /** @see \RegraAvaliacao_Model_TipoProgressao::NAO_CONTINUADA_MEDIA_PRESENCA */
    private const TIPO_PROGRESSAO_MEDIA_E_PRESENCA = 2;

    /** @see \RegraAvaliacao_Model_TipoPresenca::GERAL */
    private const TIPO_PRESENCA_GERAL = 1;

    public function run(): void
    {
        $envId = env('IEDUCAR_SETUP_INSTITUICAO_ID');
        if ($envId !== null && $envId !== '') {
            $instituicoes = collect([(int) $envId]);
        } else {
            $instituicoes = LegacyInstitution::query()->pluck('cod_instituicao');
        }

        if ($instituicoes->isEmpty()) {
            $this->command?->warn('Nenhuma instituição encontrada. Cadastre a instituição antes do setup municipal.');

            return;
        }

        foreach ($instituicoes as $instituicaoId) {
            $id = (int) $instituicaoId;
            $this->aplicarIdentidadeInstituicao($id);
            $tabelaConceitosId = $this->garantirTabelaConceitosJaguaripe($id);
            $this->aplicarRegraAvaliacaoMista($id, $tabelaConceitosId);
            $this->garantirModuloTrimestre($id);
        }

        $this->runMunicipalStandardPostEscolasPipeline(withMunicipalAeeGeral: true);

        $this->call(JaguaripeBaSmeApoioUsersSeeder::class);

        $this->command?->info('Setup municipal Jaguaripe/BA concluído (identidade, regra mista, conceitos IC/EC/C, trimestre, perfis, AEE e calendário).');
    }

    private function aplicarIdentidadeInstituicao(int $codInstituicao): void
    {
        $footer = sprintf(
            '%s — %s/%s | Prefeito(a): %s | Secretário(a) de Educação: %s (%s)',
            JaguaripeBaMunicipalData::NOME_INSTITUICAO,
            JaguaripeBaMunicipalData::CIDADE,
            JaguaripeBaMunicipalData::UF,
            JaguaripeBaMunicipalData::NOME_PREFEITO,
            JaguaripeBaMunicipalData::NOME_SECRETARIA_EDUCACAO,
            JaguaripeBaMunicipalData::ATO_SECRETARIA
        );

        LegacyInstitution::query()->where('cod_instituicao', $codInstituicao)->update([
            'nm_instituicao' => JaguaripeBaMunicipalData::NOME_INSTITUICAO,
            'orgao_regional' => JaguaripeBaMunicipalData::ORGAO_REGIONAL,
            'cidade' => JaguaripeBaMunicipalData::CIDADE,
            'ref_sigla_uf' => JaguaripeBaMunicipalData::UF,
            'cep' => JaguaripeBaMunicipalData::CEP,
            'nm_responsavel' => JaguaripeBaMunicipalData::NOME_SECRETARIA_EDUCACAO,
        ]);

        $cfg = LegacyGeneralConfiguration::query()->where('ref_cod_instituicao', $codInstituicao)->first();
        if ($cfg) {
            $cfg->update([
                'ieducar_entity_name' => JaguaripeBaMunicipalData::NOME_INSTITUICAO,
                'ieducar_internal_footer' => $footer,
            ]);

            return;
        }

        LegacyGeneralConfiguration::query()->create([
            'ref_cod_instituicao' => $codInstituicao,
            'ieducar_entity_name' => JaguaripeBaMunicipalData::NOME_INSTITUICAO,
            'ieducar_internal_footer' => $footer,
        ]);
    }

    /**
     * Tabela de conceitos para Ed. Infantil, Ciclo de Alfabetização (1º–3º) e EJA (resultado parcial).
     *
     * Conceitos parciais (trimestres):
     *   IC – Iniciando a Construção, EC – Em construção, C – Construído
     * (EJA parcial: C – Aprendizagem construída, EC – Em construção, AC – A construir, SC – Sem construção)
     *
     * Escala interna 0–10 para compatibilidade com o modelo do i-Educar.
     */
    private function garantirTabelaConceitosJaguaripe(int $instituicaoId): int
    {
        $tabela = LegacyRoundingTable::query()->firstOrCreate(
            [
                'instituicao_id' => $instituicaoId,
                'nome' => JaguaripeBaMunicipalData::NOME_TABELA_CONCEITOS,
            ],
            [
                'tipo_nota' => 2,
            ]
        );
        $tabela->update(['tipo_nota' => 2]);

        $conceitos = [
            ['nome' => 'IC', 'descricao' => 'Iniciando a Construção (0% a 33%)', 'min' => 0.0, 'max' => 3.333],
            ['nome' => 'EC', 'descricao' => 'Em Construção (34% a 66%)', 'min' => 3.334, 'max' => 6.666],
            ['nome' => 'C', 'descricao' => 'Construído (67% a 100%)', 'min' => 6.667, 'max' => 10.0],
        ];

        foreach ($conceitos as $row) {
            LegacyValueRoundingTable::query()->firstOrCreate(
                [
                    'tabela_arredondamento_id' => $tabela->id,
                    'nome' => $row['nome'],
                ],
                [
                    'descricao' => $row['descricao'],
                    'valor_minimo' => $row['min'],
                    'valor_maximo' => $row['max'],
                ]
            );
        }

        return (int) $tabela->id;
    }

    /**
     * Regra mista: numérica (média 5,0) + conceitual (tabela IC/EC/C).
     * Recuperação paralela por etapa e recuperação final (exame).
     */
    private function aplicarRegraAvaliacaoMista(int $instituicaoId, int $tabelaConceitosId): void
    {
        $regra = LegacyEvaluationRule::query()
            ->where('instituicao_id', $instituicaoId)
            ->orderBy('id')
            ->first();

        if ($regra === null) {
            $this->command?->warn("Instituição {$instituicaoId}: nenhuma regra de avaliação encontrada.");

            return;
        }

        $tabelaNumerica = LegacyRoundingTable::query()
            ->where('instituicao_id', $instituicaoId)
            ->where('tipo_nota', 1)
            ->orderBy('id')
            ->first();

        $tabelaNumericaId = $tabelaNumerica?->id ?? $regra->tabela_arredondamento_id;

        $formulaRecuperacaoId = $regra->formula_recuperacao_id
            ?? DB::table('modules.formula_media')
                ->where('instituicao_id', $instituicaoId)
                ->where('id', 2)
                ->value('id');

        $payload = [
            'nome' => JaguaripeBaMunicipalData::NOME_REGRA_AVALIACAO,
            'tipo_nota' => self::TIPO_NOTA_MISTA,
            'tipo_progressao' => self::TIPO_PROGRESSAO_MEDIA_E_PRESENCA,
            'tipo_presenca' => self::TIPO_PRESENCA_GERAL,
            'tabela_arredondamento_id' => $tabelaNumericaId,
            'tabela_arredondamento_id_conceitual' => $tabelaConceitosId,
            'media' => JaguaripeBaMunicipalData::MEDIA_APROVACAO,
            'porcentagem_presenca' => JaguaripeBaMunicipalData::FREQUENCIA_MINIMA_PERCENTUAL,
            'parecer_descritivo' => 0,
            'media_recuperacao' => JaguaripeBaMunicipalData::MEDIA_APROVACAO,
            'tipo_recuperacao_paralela' => LegacyEvaluationRule::PARALLEL_REMEDIAL_PER_STAGE,
            'tipo_calculo_recuperacao_paralela' => LegacyEvaluationRule::PARALLEL_REMEDIAL_AVERAGE_SCORE,
            'media_recuperacao_paralela' => JaguaripeBaMunicipalData::MEDIA_APROVACAO,
            'nota_maxima_geral' => 10,
            'nota_maxima_exame_final' => 10,
            'nota_minima_geral' => 0,
            'qtd_casas_decimais' => 1,
        ];

        if ($formulaRecuperacaoId !== null) {
            $payload['formula_recuperacao_id'] = $formulaRecuperacaoId;
        }

        DB::table('modules.regra_avaliacao')
            ->where('id', $regra->id)
            ->where('instituicao_id', $instituicaoId)
            ->update($payload);
    }

    private function garantirModuloTrimestre(int $instituicaoId): void
    {
        LegacyStageType::query()->firstOrCreate(
            [
                'ref_cod_instituicao' => $instituicaoId,
                'nm_tipo' => 'Trimestre',
                'num_etapas' => 3,
            ],
            [
                'ref_usuario_cad' => self::USUARIO_CAD,
                'data_cadastro' => now(),
                'descricao' => 'Períodos avaliativos trimestrais (rede municipal Jaguaripe/BA).',
                'ativo' => 1,
            ]
        );

        LegacyStageType::query()
            ->where('ref_cod_instituicao', $instituicaoId)
            ->where('nm_tipo', 'Trimestre')
            ->where('num_etapas', 3)
            ->update(['ativo' => 1]);
    }
}
