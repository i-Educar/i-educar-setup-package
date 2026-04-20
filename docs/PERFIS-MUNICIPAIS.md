# Perfis municipais (`ieducar:setup`)

Cada perfil é identificado por um **slug** (argumento CLI). A definição central está na classe `iEducar\Packages\BuritiSetup\IeducarSetupProfiles`.

## Tabela de slugs

| Slug | Label | Seeders extras (após `SeederMaster`) |
|------|--------|--------------------------------------|
| `default-br` | Padrão Brasil (genérico) | Nenhum |
| `belem-pa` | Belém (PA) | `BelemPaSetupSeeder` |
| `fortaleza-ce` | Fortaleza (CE) | `FortalezaCeSetupSeeder` |
| `porto-alegre-rs` | Porto Alegre (RS) | `PortoAlegreRsSetupSeeder` |
| `itamari-ba` | Itamari (BA) | `ItamariBaSetupSeeder` |
| `itaparica-ba` | Itaparica (BA) | `ItaparicaBaSetupSeeder` |
| `formosa-do-rio-preto-ba` | Formosa do Rio Preto (BA) | `FormosaDoRioPretoBaSetupSeeder` |

Classes dos seeders: namespace `iEducar\Packages\BuritiSetup\Database\Seeders\Setup\`.

## Conteúdo típico dos seeders municipais

Depende do município, em geral:

- Ajustes de **instituição**, **configurações gerais**, **regras de avaliação**, **calendário** ou **cursos/turmas**.
- **Itaparica/BA**: importação de escolas via CSV em `database/seeders/Setup/data/itaparica-ba-escolas.csv` e rotinas AEE/turmas quando aplicável.
- Chamadas a seeders do app, por exemplo `Database\Seeders\PerfisUsuariosMunicipioSeeder` (perfis de usuário e menus).

## Adicionar um novo perfil

1. Crie um seeder em `database/seeders/Setup/SeuMunicipioSetupSeeder.php` (namespace `iEducar\Packages\BuritiSetup\Database\Seeders\Setup`).
2. Registre em `IeducarSetupProfiles::all()` com chave `slug-do-municipio-uf` e `extra_seeders` contendo a classe.
3. Opcional: adicione classe de dados estáticos em `src/SeuMunicipio/SeuMunicipalData.php` (padrão já usado em Itamari, Itaparica e Formosa).
4. Rode testes manuais com `php artisan ieducar:setup seu-slug`.

## Dependências no projeto hospedeiro

Os seeders utilizam modelos e seeders do i-Educar (`App\Models\*`, `Database\Seeders\*`). O pacote não duplica o núcleo; mantenha o repositório do i-Educar atualizado e compatível com a versão indicada em `composer.json` → `extra.ieducar.compatible`.
