# Perfis municipais (`ieducar:setup`)

Cada perfil é identificado por um **slug** (argumento CLI). A definição central está na classe `iEducar\Packages\BuritiSetup\IeducarSetupProfiles`.

Documentação completa dos comandos: [`COMANDOS-ARTISAN.md`](COMANDOS-ARTISAN.md).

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
| `saubara-ba` | Saubara (BA) | `SaubaraBaSetupSeeder` |
| `central-ba` | Central (BA) | `CentralBaSetupSeeder` |
| `tanquinho-ba` | Tanquinho (BA) | `TanquinhoBaSetupSeeder` |
| `taperoa-ba` | Taperoá (BA) | `TaperoaBaSetupSeeder` |
| `jaguaripe-ba` | Jaguaripe (BA) | `JaguaripeBaSetupSeeder` |
| `amelia-rodrigues-ba` | Amélia Rodrigues (BA) | `AmeliaRodriguesBaSetupSeeder` (ver fluxo abaixo) |
| `milagres-ba` | Milagres (BA) | `MilagresBaSetupSeeder` |
| `muniz-ferreira-ba` | Muniz Ferreira (BA) | `MunizFerreiraBaSetupSeeder` |

Classes dos seeders: namespace `iEducar\Packages\BuritiSetup\Database\Seeders\Setup\`.

## `ieducar:acessos` por slug

O comando `ieducar:acessos {cidade-uf}` sempre executa `PerfisUsuariosMunicipioSeeder` e, quando configurado, o seeder de contas:

| Slug | Seeder de usuários |
|------|-------------------|
| `itamari-ba` | `ItamariBaSmeApoioUsersSeeder` |
| `itaparica-ba` | `ItaparicaBaSmeApoioUsersSeeder` |
| `formosa-do-rio-preto-ba` | `FormosaDoRioPretoBaSmeApoioUsersSeeder` |
| `saubara-ba` | `SaubaraBaSmeApoioUsersSeeder` |
| `central-ba` | `CentralBaSmeApoioUsersSeeder` |
| `tanquinho-ba` | `TanquinhoBaSmeApoioUsersSeeder` |
| `jaguaripe-ba` | `JaguaripeBaSmeApoioUsersSeeder` |
| `muniz-ferreira-ba` | `MunizFerreiraBaSmeApoioUsersSeeder` |
| `amelia-rodrigues-ba` | `AmeliaRodriguesBaSmeApoioUsersSeeder` |

Demais slugs: apenas tipos de usuário municipal (sem contas automáticas).

## Conteúdo típico dos seeders municipais

Depende do município, em geral:

- Ajustes de **instituição**, **configurações gerais**, **regras de avaliação**, **calendário** ou **cursos/turmas**.
- **Itaparica/BA**: importação de escolas via CSV em `database/seeders/Setup/data/itaparica-ba-escolas.csv` e rotinas AEE/turmas quando aplicável.
- **Saubara/BA**: infantil 5 grupos, trimestres S/A/T/I, CSV, AEE (ver `SaubaraBaSetupSeeder`).
- Chamadas a seeders do app, por exemplo `Database\Seeders\PerfisUsuariosMunicipioSeeder` (perfis de usuário e menus).

## Fluxo `amelia-rodrigues-ba` (resumo)

Ordem no `AmeliaRodriguesBaSetupSeeder`:

1. Identidade institucional, regra quantitativa (média 5,0), trimestres 2026.
2. CSV de escolas + pipeline municipal (`ConfiguracaoEscolarSeeder`, infantil, metadados, calendário).
3. **AC EF — preparação** (curso/vínculos/regra INEP, **sem turmas**).
4. Continuidade letiva (anos 2024–2026, sequência, turmas).
5. Deficiências/transtornos INEP.
6. **AC EF — turmas** (códigos 31016/31001 + flexíveis por escola).
7. Usuários SME Apoio e Secretaria Escolar.

Comandos em produção: [`COMANDOS-ARTISAN.md`](COMANDOS-ARTISAN.md) (`ieducar:continuidade-letiva`, `ieducar:idades-referencia`, `ieducar:atividades-complementares-ef`).

## Educação Infantil no setup

Slugs de padrão: `grupos-5-creche-pre` (padrão) | `bncc-4-etapas`.  
CLI: `--infantil=` · `.env`: `IEDUCAR_SETUP_INFANTIL_PADRAO`.

## Adicionar um novo perfil

1. Crie um seeder em `database/seeders/Setup/SeuMunicipioSetupSeeder.php` (namespace `iEducar\Packages\BuritiSetup\Database\Seeders\Setup`).
2. Registre em `IeducarSetupProfiles::all()` com chave `slug-do-municipio-uf` e `extra_seeders` contendo a classe.
3. Opcional: adicione classe de dados estáticos em `src/SeuMunicipio/SeuMunicipalData.php` (padrão já usado em Itamari, Itaparica e Formosa).
4. Opcional: seeder de acessos em `IeducarAcessos::accessSeedersForSlug()`.
5. Rode testes manuais com `php artisan ieducar:setup seu-slug`.

## Dependências no projeto hospedeiro

Os seeders utilizam modelos e seeders do i-Educar (`App\Models\*`, `Database\Seeders\*`). O pacote não duplica o núcleo; mantenha o repositório do i-Educar atualizado e compatível com a versão indicada em `composer.json` → `extra.ieducar.compatible`.
