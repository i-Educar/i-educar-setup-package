<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Shared;

use App\Models\City;
use App\Models\LegacyOrganization;
use App\Models\LegacyPerson;
use App\Models\LegacySchool;
use App\Models\PersonHasPlace;
use App\Models\Place;
use App\Models\SchoolInep;
use App_Model_ZonaLocalizacao;
use iEducar\Modules\Educacenso\Model\DependenciaAdministrativaEscola;
use iEducar\Modules\Educacenso\Model\Regulamentacao;
use iEducar\Modules\Educacenso\Model\SituacaoFuncionamento;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Importação municipal de escolas a partir de CSV no layout INEP + endereço (Saubara/Central e afins).
 */
abstract class AbstractInepMunicipalSchoolCsvSynchronizer
{
    private const USUARIO_CAD = 1;

    public function __construct(
        private readonly ?Command $artisan = null,
    ) {}

    /** Nome do ficheiro em {@see PackagePaths::seedersSetupDataFile} e espelho em database/seeders/Setup/data/. */
    abstract protected function csvBasename(): string;

    /** Valor gravado em {@see SchoolInep} `fonte`. */
    abstract protected function inepFonteTag(): string;

    /** Código IBGE do município (tabela `cities`). */
    abstract protected function ibgeMunicipio(): string;

    /** CEP só dígitos quando o CSV não traz CEP na linha ou no endereço resolvido. */
    abstract protected function defaultCepDigits(): string;

    abstract protected function csvNotFoundMessage(): string;

    abstract protected function syncSuccessLogLine(int $count): string;

    public function resolveCsvPath(): string
    {
        $packageData = PackagePaths::seedersSetupDataFile($this->csvBasename());
        $candidates = [
            $packageData,
            database_path('seeders/Setup/data/'.$this->csvBasename()),
        ];

        foreach ($candidates as $path) {
            if (is_readable($path)) {
                return $path;
            }
        }

        throw new \RuntimeException($this->csvNotFoundMessage());
    }

    /**
     * @return int quantidade de linhas de escola processadas
     */
    public function sync(int $instituicaoId): int
    {
        $path = $this->resolveCsvPath();
        $handle = fopen($path, 'rb');
        if ($handle === false) {
            throw new \RuntimeException("Não foi possível abrir o CSV: {$path}");
        }

        $header = fgetcsv($handle);
        if ($header === false) {
            fclose($handle);

            return 0;
        }

        $cityId = City::query()->where('ibge_code', $this->ibgeMunicipio())->value('id');
        $defaultCep = $this->defaultCepDigits();

        $count = 0;
        while (($row = fgetcsv($handle)) !== false) {
            $inepRaw = isset($row[0]) ? trim((string) $row[0]) : '';
            if ($inepRaw === '' || !ctype_digit($inepRaw)) {
                continue;
            }

            $inep = (int) $inepRaw;
            $nomeEscola = $this->normalizarTexto($row[1] ?? '');
            if ($nomeEscola === '') {
                continue;
            }

            $cep = $this->somenteDigitos($row[2] ?? '') ?: $defaultCep;
            $logradouro = $this->normalizarTexto($row[3] ?? 'S/N');
            $numero = $this->normalizarTexto($row[4] ?? 'S/N');
            $bairro = $this->normalizarTexto($row[5] ?? 'CENTRO');
            $zona = strtoupper(trim((string) ($row[6] ?? '')));
            $zonaId = str_contains($zona, 'RURAL') ? App_Model_ZonaLocalizacao::RURAL : App_Model_ZonaLocalizacao::URBANA;
            $email = $this->normalizarEmail($row[8] ?? '');
            $acaoAmbiental = $this->parseSimNao($row[15] ?? '');
            $atoCriacao = $this->truncar($this->normalizarTexto($row[16] ?? ''), 255);

            DB::transaction(function () use (
                $instituicaoId,
                $inep,
                $nomeEscola,
                $cep,
                $logradouro,
                $numero,
                $bairro,
                $zonaId,
                $email,
                $acaoAmbiental,
                $atoCriacao,
                $cityId,
                $defaultCep
            ): void {
                $existente = SchoolInep::query()->where('cod_escola_inep', $inep)->first();
                if ($existente !== null) {
                    $this->atualizarEscolaExistente(
                        (int) $existente->cod_escola,
                        $nomeEscola,
                        $zonaId,
                        $email,
                        $acaoAmbiental,
                        $atoCriacao,
                        $inep,
                        $cep,
                        $logradouro,
                        $numero,
                        $bairro,
                        $cityId,
                        $defaultCep
                    );

                    return;
                }

                $this->criarEscolaNova(
                    $instituicaoId,
                    $inep,
                    $nomeEscola,
                    $cep,
                    $logradouro,
                    $numero,
                    $bairro,
                    $zonaId,
                    $email,
                    $acaoAmbiental,
                    $atoCriacao,
                    $cityId,
                    $defaultCep
                );
            });

            $count++;
        }

        fclose($handle);
        $this->artisan?->info($this->syncSuccessLogLine($count));

        return $count;
    }

    private function criarEscolaNova(
        int $instituicaoId,
        int $inep,
        string $nomeEscola,
        string $cep,
        string $logradouro,
        string $numero,
        string $bairro,
        int $zonaId,
        ?string $email,
        ?bool $acaoAmbiental,
        string $atoCriacao,
        ?int $cityId,
        string $defaultCepDigits
    ): void {
        $person = LegacyPerson::query()->create([
            'nome' => $nomeEscola,
            'tipo' => 'J',
            'email' => $email,
        ]);

        $cnpj = $this->cnpjDerivadoDoInep($inep);

        LegacyOrganization::query()->create([
            'idpes' => $person->idpes,
            'cnpj' => $cnpj,
            'origem_gravacao' => 'M',
            'operacao' => 'I',
            'data_cad' => now(),
            'idpes_cad' => self::USUARIO_CAD,
            'fantasia' => $nomeEscola,
        ]);

        $school = LegacySchool::query()->create([
            'ref_usuario_cad' => self::USUARIO_CAD,
            'ref_cod_instituicao' => $instituicaoId,
            'ref_idpes' => $person->idpes,
            'sigla' => $this->siglaEscola($nomeEscola, $inep),
            'data_cadastro' => now(),
            'ativo' => 1,
            'situacao_funcionamento' => SituacaoFuncionamento::EM_ATIVIDADE,
            'dependencia_administrativa' => DependenciaAdministrativaEscola::MUNICIPAL,
            'regulamentacao' => Regulamentacao::SIM,
            'zona_localizacao' => $zonaId,
            'nao_ha_funcionarios_para_funcoes' => true,
            'acao_area_ambiental' => $acaoAmbiental ?? false,
            'ato_criacao' => $atoCriacao !== '' ? $atoCriacao : null,
        ]);

        $fonte = $this->inepFonteTag();
        SchoolInep::query()->create([
            'cod_escola' => $school->cod_escola,
            'cod_escola_inep' => $inep,
            'nome_inep' => $nomeEscola,
            'fonte' => $fonte,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->sincronizarEndereco($person->idpes, $cityId, $cep, $logradouro, $numero, $bairro, $defaultCepDigits);
    }

    private function atualizarEscolaExistente(
        int $codEscola,
        string $nomeEscola,
        int $zonaId,
        ?string $email,
        ?bool $acaoAmbiental,
        string $atoCriacao,
        int $inep,
        string $cep,
        string $logradouro,
        string $numero,
        string $bairro,
        ?int $cityId,
        string $defaultCepDigits
    ): void {
        $school = LegacySchool::query()->where('cod_escola', $codEscola)->first();
        if ($school === null) {
            return;
        }

        $school->update([
            'zona_localizacao' => $zonaId,
            'acao_area_ambiental' => $acaoAmbiental ?? $school->acao_area_ambiental ?? false,
            'ato_criacao' => $atoCriacao !== '' ? $atoCriacao : $school->ato_criacao,
        ]);

        $idpes = (int) $school->ref_idpes;
        LegacyPerson::query()->where('idpes', $idpes)->update([
            'nome' => $nomeEscola,
            'email' => $email,
        ]);

        LegacyOrganization::query()->where('idpes', $idpes)->update([
            'fantasia' => $nomeEscola,
        ]);

        $fonte = $this->inepFonteTag();
        $inepRow = SchoolInep::query()->firstOrNew([
            'cod_escola' => $codEscola,
            'cod_escola_inep' => $inep,
        ]);
        $inepRow->nome_inep = $nomeEscola;
        $inepRow->fonte = $fonte;
        $inepRow->updated_at = now();
        if (!$inepRow->exists) {
            $inepRow->created_at = now();
        }
        $inepRow->save();

        $this->sincronizarEndereco($idpes, $cityId, $cep, $logradouro, $numero, $bairro, $defaultCepDigits);
    }

    private function sincronizarEndereco(
        int $personId,
        ?int $cityId,
        string $cep,
        string $logradouro,
        string $numero,
        string $bairro,
        string $defaultCepDigits
    ): void {
        if ($cityId === null) {
            return;
        }

        $cepDigits = $this->somenteDigitos($cep) ?: $defaultCepDigits;

        $link = PersonHasPlace::query()
            ->where('person_id', $personId)
            ->where('type', 1)
            ->first();

        if ($link !== null) {
            Place::query()->where('id', $link->place_id)->update([
                'city_id' => $cityId,
                'address' => $logradouro,
                'number' => $numero,
                'neighborhood' => $bairro,
                'postal_code' => $cepDigits,
            ]);

            return;
        }

        $place = Place::query()->create([
            'city_id' => $cityId,
            'address' => $logradouro,
            'number' => $numero,
            'neighborhood' => $bairro,
            'postal_code' => $cepDigits,
        ]);

        PersonHasPlace::query()->updateOrCreate(
            [
                'person_id' => $personId,
                'type' => 1,
            ],
            [
                'place_id' => $place->id,
            ]
        );
    }

    private function cnpjDerivadoDoInep(int $inep): string
    {
        return str_pad((string) $inep, 14, '0', STR_PAD_LEFT);
    }

    private function siglaEscola(string $nome, int $inep): string
    {
        $base = preg_replace('/[^A-Z0-9]/i', '', Str::upper(Str::ascii($nome))) ?? '';

        return Str::limit($base !== '' ? $base : 'ESC'.$inep, 20, '');
    }

    private function normalizarTexto(string $s): string
    {
        $t = preg_replace('/\s+/', ' ', trim($s)) ?? '';

        return $t;
    }

    private function normalizarEmail(string $s): ?string
    {
        $t = strtolower(trim(str_replace(' ', '', $s)));
        if ($t === '' || str_starts_with($t, 'não') || $t === 'não' || $t === 'nao') {
            return null;
        }

        return filter_var($t, FILTER_VALIDATE_EMAIL) ? $t : null;
    }

    private function somenteDigitos(string $s): string
    {
        return preg_replace('/\D+/', '', $s) ?? '';
    }

    private function parseSimNao(string $s): ?bool
    {
        $u = Str::upper(trim($s));

        return match (true) {
            str_contains($u, 'SIM') => true,
            str_contains($u, 'NÃO') || str_contains($u, 'NAO') => false,
            default => null,
        };
    }

    private function truncar(string $s, int $max): string
    {
        return mb_substr($s, 0, $max);
    }
}
