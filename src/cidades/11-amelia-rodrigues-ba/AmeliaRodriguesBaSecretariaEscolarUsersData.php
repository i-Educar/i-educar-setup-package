<?php

declare(strict_types=1);

namespace iEducar\Packages\BuritiSetup\AmeliaRodriguesBa;

/**
 * Secretários(as) escolares por unidade — Amélia Rodrigues/BA.
 *
 * O seeder {@see \iEducar\Packages\BuritiSetup\Database\Seeders\Setup\AmeliaRodriguesBaSecretariaEscolarUsersSeeder}
 * resolve escola por `cod_escola`, `inep` (Censo) ou `nome_escola` (fantasia).
 *
 * Pré-requisito: perfil criado pelo app — `php artisan db:seed --class=Database\\Seeders\\PerfisUsuariosMunicipioSeeder`
 * (ou `php artisan ieducar:acessos amelia-rodrigues-ba`, que já executa os perfis).
 */
final class AmeliaRodriguesBaSecretariaEscolarUsersData
{
    public const PERFIL_NOME = 'Secretaria Escolar — Operacional';

    /**
     * @var list<array{
     *   nome: string,
     *   nascimento: string,
     *   sexo: string,
     *   cpf: string,
     *   mae?: string,
     *   pai?: string,
     *   estado_civil?: string,
     *   naturalidade?: string,
     *   email?: string,
     *   celular?: string,
     *   escolas: list<array{cod_escola?: int, nome_escola?: string, inep?: string|int}>,
     *   escola_atual?: int
     * }>
     */
    public const USUARIOS = [
        // cod_escola 4
        [
            'nome' => 'Lindinalva Ribeiro Cerqueira dos Santos',
            'nascimento' => '28/03/1974',
            'sexo' => 'F',
            'cpf' => '89772130530',
            'mae' => 'Valdelice Xavier Ribeiro',
            'pai' => 'Raimundo Nonato Barros Cerqueira',
            'estado_civil' => 'Casada',
            'email' => 'lycerqueira@hotmail.com',
            'escolas' => [['cod_escola' => 4]],
            'escola_atual' => 4,
        ],
        [
            'nome' => 'Valdecir de Brito Araujo',
            'nascimento' => '06/12/1969',
            'sexo' => 'F',
            'cpf' => '59268433591',
            'mae' => 'Valdete Alves de Araujo',
            'pai' => 'Jaime Correia de Brito',
            'estado_civil' => 'Casada',
            'email' => 'cirbrito1@hotmail.com',
            'escolas' => [['cod_escola' => 4]],
            'escola_atual' => 4,
        ],
        // cod_escola 23
        [
            'nome' => 'Lucia Mariana Pinho de Assis',
            'nascimento' => '18/11/1972',
            'sexo' => 'F',
            'cpf' => '56324251500',
            'mae' => 'Marlene Pinho de Assis',
            'pai' => 'Pedro Lima de Assis',
            'estado_civil' => 'Divorciada',
            'email' => 'lmarianaassis@gmail.com',
            'escolas' => [['cod_escola' => 23]],
            'escola_atual' => 23,
        ],
        [
            'nome' => 'Josenice de Jesus Queiroz Grilo',
            'nascimento' => '22/02/1981',
            'sexo' => 'F',
            'cpf' => '01950946541',
            'mae' => 'Eunice Alves de Almeida',
            'pai' => 'José de Jesus Queiros',
            'estado_civil' => 'Casada',
            'email' => 'grilojosenice@gmail.com',
            'escolas' => [['cod_escola' => 23]],
            'escola_atual' => 23,
        ],
        // cod_escola 17
        [
            'nome' => 'Edna Maria dos Santos de Aquino',
            'nascimento' => '25/03/1961',
            'sexo' => 'F',
            'cpf' => '40893448591',
            'mae' => 'Maria Antonia de Brito Santos',
            'pai' => 'Praxedes José dos Santos',
            'estado_civil' => 'Casada',
            'escolas' => [['cod_escola' => 17]],
            'escola_atual' => 17,
        ],
        [
            'nome' => 'Larissa França dos Santos',
            'nascimento' => '28/05/1994',
            'sexo' => 'F',
            'cpf' => '06029859510',
            'mae' => 'Eliana das Dores França dos Santos',
            'pai' => 'Candido Domingo Ferreira dos Santos',
            'estado_civil' => 'Solteira',
            'escolas' => [['cod_escola' => 17]],
            'escola_atual' => 17,
        ],
        // cod_escola 10
        [
            'nome' => 'João Pedro Santos Mota',
            'nascimento' => '30/10/1995',
            'sexo' => 'M',
            'cpf' => '00717926543',
            'mae' => 'Guidamara Silva Rodrigues Santos Mota',
            'pai' => 'Nilton Ramos Mota',
            'estado_civil' => 'Solteiro',
            'email' => 'jpmota.sec@gmail.com',
            'escolas' => [['cod_escola' => 10]],
            'escola_atual' => 10,
        ],
        [
            'nome' => 'Joacy Souza Crescencio',
            'nascimento' => '22/06/1975',
            'sexo' => 'M',
            'cpf' => '88516849520',
            'mae' => 'Maria das Graças de Souza Crescencio',
            'pai' => 'Jonas de Souza Crescencio',
            'estado_civil' => 'Solteiro',
            'email' => 'joacycrescencio20@gmail.com',
            'escolas' => [['cod_escola' => 10]],
            'escola_atual' => 10,
        ],
        [
            'nome' => 'Luciana Rocha dos Santos',
            'nascimento' => '16/07/1972',
            'sexo' => 'F',
            'cpf' => '63190885591',
            'mae' => 'Maria Lúcia Rocha dos Santos',
            'pai' => 'José Zefirino dos Santos',
            'estado_civil' => 'Divorciada',
            'email' => 'tinanunna@hotmail.com',
            'escolas' => [['cod_escola' => 10]],
            'escola_atual' => 10,
        ],
        // cod_escola 20
        [
            'nome' => 'Lucileide Ferreira Silva',
            'nascimento' => '30/06/1976',
            'sexo' => 'F',
            'cpf' => '01476260567',
            'mae' => 'Estelita Silva',
            'pai' => 'Geraldo Silva',
            'estado_civil' => 'Casada',
            'escolas' => [['cod_escola' => 20]],
            'escola_atual' => 20,
        ],
        [
            'nome' => 'Adilina Silva Araújo Pedreira',
            'nascimento' => '27/04/1964',
            'sexo' => 'F',
            'cpf' => '06360598804',
            'mae' => 'Maria Alaide da Silva Araújo',
            'pai' => 'Lourival Félix de Araújo',
            'estado_civil' => 'Casada',
            'escolas' => [['cod_escola' => 20]],
            'escola_atual' => 20,
        ],
    ];
}
