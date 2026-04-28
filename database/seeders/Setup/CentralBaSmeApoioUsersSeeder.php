<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\Database\Seeders\Setup;

use App\Models\LegacyCity;
use App\Models\LegacyEmployee;
use App\Models\LegacyIndividual;
use App\Models\LegacyInstitution;
use App\Models\LegacyMaritalStatus;
use App\Models\LegacyPerson;
use App\Models\LegacyPhone;
use App\Models\LegacyUser;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Cria usuários reais do tipo "SME — Apoio (operacional)" para Central/BA.
 *
 * Regra:
 * - login (matrícula) = CPF (somente dígitos)
 * - senha inicial = CPF (somente dígitos)
 * - força criação de senha pessoal no primeiro acesso (force_reset_password = true)
 */
final class CentralBaSmeApoioUsersSeeder extends Seeder
{
    private const PERFIL_NOME = 'SME — Apoio (operacional)';

    private const USUARIO_CAD = 1;

    public function run(): void
    {
        $tipoUsuarioId = $this->resolveTipoSmeApoioId();
        if ($tipoUsuarioId === null) {
            $this->command?->error('[CentralBaSmeApoioUsersSeeder] Perfil SME — Apoio (operacional) não encontrado.');

            return;
        }

        $envId = env('IEDUCAR_SETUP_INSTITUICAO_ID');
        $instituicoes = ($envId !== null && $envId !== '') ?
            collect([(int) $envId]) :
            LegacyInstitution::query()->pluck('cod_instituicao');

        if ($instituicoes->isEmpty()) {
            $this->command?->warn('[CentralBaSmeApoioUsersSeeder] Nenhuma instituição encontrada. Cadastre a instituição antes.');

            return;
        }

        $usuarios = [
            [
                'nome' => 'Geovane Mendes de Souza',
                'nascimento' => '19/11/1985',
                'sexo' => 'M',
                'cpf' => '033.153.035-09',
                'mae' => 'Elizabete Mendes de Souza',
                'pai' => 'Eloiso Alves de Souza',
                'estado_civil' => 'Solteiro',
                'naturalidade' => 'Irecê-BA',
                'email' => 'geojosouza@gmail.com',
                'celular' => '(74) 999710510',
            ],
            [
                'nome' => 'RAIMARA MACIEL OLIVEIRA',
                'nascimento' => '02/12/1977',
                'sexo' => 'F',
                'cpf' => '95808817587',
                'mae' => 'MARIA DAS GRAÇAS OLIVEIRA',
                'pai' => 'RIONALDO OLIVEIRA',
                'estado_civil' => 'UNIÃO ESTÁVEL',
                'naturalidade' => 'SOUSA/PB',
                'email' => 'mara.maciel@hotmail.com',
                'celular' => '(74) 999806538',
            ],
            [
                'nome' => 'Ries Kessel Silva Martins de Araújo',
                'nascimento' => '22/12/1991',
                'sexo' => 'M',
                'cpf' => '057.973.665-25',
                'mae' => 'Maria Aparecida da Silva Araújo',
                'pai' => 'Sandoval Martins de Araújo',
                'estado_civil' => 'Casado',
                'naturalidade' => 'Brasileiro',
                'email' => 'rieskessel02@gmail.com',
                'celular' => '(74) 9 9950-4066',
            ],
            [
                'nome' => 'Relmy Almeida Gama Santos',
                'nascimento' => '29/05/1977',
                'sexo' => 'M',
                'cpf' => '92702970559',
                'mae' => 'Ivanete Almeida Gama Santos',
                'pai' => 'João Francisco dos Santos',
                'estado_civil' => 'Divorciado',
                'naturalidade' => 'Irecê-BA',
                'email' => 'relmyalmeida@outlook.com',
                'celular' => '(74) 99995 8416',
            ],
        ];

        DB::transaction(function () use ($usuarios, $instituicoes, $tipoUsuarioId): void {
            foreach ($usuarios as $u) {
                $this->upsertSmeApoioUser($u, $instituicoes->map(fn ($v) => (int) $v)->all(), $tipoUsuarioId);
            }
        });

        $this->command?->info('[CentralBaSmeApoioUsersSeeder] Usuários SME-Apoio de Central/BA garantidos (login/senha=CPF, troca obrigatória).');
    }

    /**
     * @param array{
     *   nome: string,
     *   nascimento: string,
     *   sexo: string,
     *   cpf: string,
     *   mae?: string,
     *   pai?: string,
     *   estado_civil?: string,
     *   naturalidade?: string,
     *   email?: string,
     *   celular?: string
     * } $u
     * @param list<int> $instituicoes
     */
    private function upsertSmeApoioUser(array $u, array $instituicoes, int $tipoUsuarioId): void
    {
        $cpfDigits = preg_replace('/\D/', '', $u['cpf']);
        if ($cpfDigits === null || $cpfDigits === '') {
            return;
        }

        $matricula = $cpfDigits;
        $cpfInt = (int) $cpfDigits;
        $senhaPlana = $cpfDigits;

        $employee = LegacyEmployee::query()->where('matricula', $matricula)->first();
        if ($employee !== null) {
            $employee->update([
                'senha' => Hash::make($senhaPlana),
                'ativo' => 1,
                'force_reset_password' => true,
                'email' => $u['email'] ?? $employee->email,
            ]);

            $person = LegacyPerson::query()->find((int) $employee->getKey());
            if ($person !== null) {
                $person->update([
                    'nome' => $u['nome'],
                    'tipo' => 'F',
                    'situacao' => 'A',
                    'email' => $u['email'] ?? $person->email,
                ]);
            }
        } else {
            $person = LegacyPerson::create([
                'nome' => $u['nome'],
                'tipo' => 'F',
                'situacao' => 'A',
                'origem_gravacao' => 'M',
                'operacao' => 'I',
                'email' => $u['email'] ?? null,
            ]);

            // FK: portal.funcionario.ref_cod_pessoa_fj -> cadastro.fisica.idpes (garantir fisica antes do funcionario)
            $ideciv = $this->resolveEstadoCivilId($u['estado_civil'] ?? null);
            $idmunNascimento = $this->resolveNaturalidadeIdmun($u['naturalidade'] ?? null);

            LegacyIndividual::query()->updateOrCreate(
                ['idpes' => (int) $person->getKey()],
                array_filter([
                    'idpes' => (int) $person->getKey(),
                    'data_nasc' => $this->parseDate($u['nascimento']),
                    'sexo' => strtoupper(substr(trim($u['sexo'] ?? 'M'), 0, 1)) === 'F' ? 'F' : 'M',
                    'cpf' => $cpfInt,
                    'nome_mae' => $u['mae'] ?? null,
                    'nome_pai' => $u['pai'] ?? null,
                    'ideciv' => $ideciv,
                    'idmun_nascimento' => $idmunNascimento,
                    'ativo' => 1,
                    'zona_localizacao_censo' => 1,
                ], static fn ($v) => $v !== null)
            );

            $employee = LegacyEmployee::create([
                'ref_cod_pessoa_fj' => $person->getKey(),
                'matricula' => $matricula,
                'senha' => Hash::make($senhaPlana),
                'ativo' => 1,
                'force_reset_password' => true,
                'email' => $u['email'] ?? null,
            ]);
        }

        $personId = (int) $employee->getKey();

        $ideciv = $this->resolveEstadoCivilId($u['estado_civil'] ?? null);
        $idmunNascimento = $this->resolveNaturalidadeIdmun($u['naturalidade'] ?? null);

        LegacyIndividual::query()->updateOrCreate(
            ['idpes' => $personId],
            array_filter([
                'idpes' => $personId,
                'data_nasc' => $this->parseDate($u['nascimento']),
                'sexo' => strtoupper(substr(trim($u['sexo'] ?? 'M'), 0, 1)) === 'F' ? 'F' : 'M',
                'cpf' => $cpfInt,
                'nome_mae' => $u['mae'] ?? null,
                'nome_pai' => $u['pai'] ?? null,
                'ideciv' => $ideciv,
                'idmun_nascimento' => $idmunNascimento,
                'ativo' => 1,
                'zona_localizacao_censo' => 1,
            ], static fn ($v) => $v !== null)
        );

        $cel = $this->parseCelular($u['celular'] ?? null);
        if ($cel !== null) {
            LegacyPhone::query()->updateOrCreate(
                ['idpes' => $personId, 'tipo' => 3],
                [
                    'idpes' => $personId,
                    'tipo' => 3,
                    'ddd' => $cel['ddd'],
                    'fone' => $cel['fone'],
                    'idpes_cad' => self::USUARIO_CAD,
                ]
            );
        }

        foreach ($instituicoes as $instituicaoId) {
            LegacyUser::query()->updateOrCreate(
                ['cod_usuario' => $personId, 'ref_cod_instituicao' => $instituicaoId],
                [
                    'cod_usuario' => $personId,
                    'ref_cod_instituicao' => $instituicaoId,
                    'ref_funcionario_cad' => self::USUARIO_CAD,
                    'ref_cod_tipo_usuario' => $tipoUsuarioId,
                    'data_cadastro' => now(),
                    'ativo' => 1,
                ]
            );
        }
    }

    private function resolveTipoSmeApoioId(): ?int
    {
        $id = DB::table('pmieducar.tipo_usuario')
            ->where('nm_tipo', self::PERFIL_NOME)
            ->where('ativo', 1)
            ->value('cod_tipo_usuario');

        return $id !== null ? (int) $id : null;
    }

    private function parseDate(string $value): Carbon
    {
        return Carbon::createFromFormat('d/m/Y', trim($value))->startOfDay();
    }

    private function resolveEstadoCivilId(?string $descricao): ?int
    {
        $descricao = trim((string) $descricao);
        if ($descricao === '') {
            return null;
        }

        $needle = mb_strtoupper($descricao);
        $id = LegacyMaritalStatus::query()
            ->whereRaw('upper(descricao) like ?', ['%' . $needle . '%'])
            ->value('ideciv');

        if ($id !== null) {
            return (int) $id;
        }

        // Tentativas tolerantes (descrições variam por base).
        $map = [
            'SOLTEIR' => '%SOLTEIR%',
            'CASAD' => '%CASAD%',
            'DIVORCI' => '%DIVORCI%',
            'UNIÃO' => '%UNIAO%',
            'UNIAO' => '%UNIAO%',
            'ESTÁVEL' => '%ESTAVEL%',
            'ESTAVEL' => '%ESTAVEL%',
        ];
        foreach ($map as $key => $like) {
            if (str_contains($needle, $key)) {
                $id = LegacyMaritalStatus::query()->whereRaw('upper(descricao) like ?', [$like])->value('ideciv');
                if ($id !== null) {
                    return (int) $id;
                }
            }
        }

        return null;
    }

    private function resolveNaturalidadeIdmun(?string $naturalidade): ?int
    {
        $naturalidade = trim((string) $naturalidade);
        if ($naturalidade === '' || mb_strtoupper($naturalidade) === 'BRASILEIRO') {
            return null;
        }

        $uf = null;
        $nome = $naturalidade;

        if (preg_match('/(.+?)[\\-\\/]\\s*([A-Za-z]{2})\\s*$/u', $naturalidade, $m) === 1) {
            $nome = trim((string) $m[1]);
            $uf = strtoupper((string) $m[2]);
        }

        $q = LegacyCity::query();
        if ($uf) {
            $q->where('sigla_uf', $uf);
        }

        $id = $q->whereRaw(
            "translate(upper(nome),'ÅÁÀÃÂÄÉÈÊËÍÌÎÏÓÒÕÔÖÚÙÛÜÇÝÑ','AAAAAAEEEEIIIIOOOOOUUUUCYN') = translate(upper(?),'ÅÁÀÃÂÄÉÈÊËÍÌÎÏÓÒÕÔÖÚÙÛÜÇÝÑ','AAAAAAEEEEIIIIOOOOOUUUUCYN')",
            [$nome]
        )->value('idmun');

        return $id !== null ? (int) $id : null;
    }

    /**
     * @return array{ddd: int, fone: int}|null
     */
    private function parseCelular(?string $celular): ?array
    {
        $digits = preg_replace('/\D/', '', (string) $celular);
        if ($digits === null || strlen($digits) < 10) {
            return null;
        }

        // Esperado: 74 + 9xxxxxxxx / xxxxxxxx
        $ddd = (int) substr($digits, 0, 2);
        $fone = (int) substr($digits, 2);

        return ['ddd' => $ddd, 'fone' => $fone];
    }
}

